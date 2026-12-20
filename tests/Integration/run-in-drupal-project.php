<?php

/**
 * The bridge's DrupalKernel against a real Drupal 11 project on Synergy 7.4 (the 5.x line), under a
 * web SAPI because Drupal starts no session on the command line:
 *
 *   MKB_PROJECT=<drupal project> MKB_BUNDLE=<bundle checkout> MKB_BRIDGE=<this checkout> \
 *   REDIRECT_STATUS=1 SCRIPT_FILENAME=$PWD/tests/Integration/run-in-drupal-project.php php-cgi
 *
 * Prints PASS/FAIL per check and a final verdict.
 */

declare(strict_types=1);

use Exponential\MultiKernel\Drupal\Kernel\DrupalKernelFactory;
use Exponential\MultiKernel\Runtime\GlobalState;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\Handler\NativeFileSessionHandler;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorage;

header('Content-Type: text/plain');
$project = (string) getenv('MKB_PROJECT');
$loader = require $project . '/vendor/autoload.php';
$loader->addPsr4('Exponential\\MultiKernel\\', rtrim((string) getenv('MKB_BUNDLE'), '/') . '/src/', true);
$loader->addPsr4('Exponential\\MultiKernel\\Drupal\\', rtrim((string) getenv('MKB_BRIDGE'), '/') . '/src/', true);

$results = [];
$check = static function (string $name, bool $ok, string $detail = '') use (&$results): void {
    $results[] = $ok;
    printf("%s %s%s\n", $ok ? 'PASS' : 'FAIL', $name, '' !== $detail ? ': ' . $detail : '');
};

$dir = sys_get_temp_dir() . '/mkb-platform-sessions';
@mkdir($dir);
$storage = new NativeSessionStorage(['name' => 'eZSESSID', 'use_cookies' => 0, 'cache_limiter' => ''], new NativeFileSessionHandler($dir));
$platform = new Session($storage);
$platform->setId('bridgesess' . bin2hex(random_bytes(6)));
$platform->start();
$platform->set('platform_user', 14);
$platformId = $platform->getId();
$before = GlobalState::capture();

$kernel = (new DrupalKernelFactory(static function () use ($storage): void {
    $storage->setSaveHandler($storage->getSaveHandler());
}))->create('portal', ['root' => $project . '/web', 'public_base_url' => 'http://wp0.local/']);

$request = Request::create('http://wp0.local/user/login', 'GET', [], ['eZSESSID' => $platformId, 'PHPSESSID' => 'x']);
$t = hrtime(true);
$response = $kernel->handle($request);
$check('Drupal /user/login through the bridge', 200 === $response->getStatusCode() && strpos((string) $response->getContent(), 'Log in') !== false, sprintf('%d, %.1f ms', $response->getStatusCode(), (hrtime(true) - $t) / 1e6));

$written = $kernel->runInside(static function (): array {
    $request = Request::create('http://wp0.local/');
    $session = \Drupal::service('session');
    $request->setSession($session);
    \Drupal::requestStack()->push($request);
    $session->set('mkb_bridge', 'drupal-data');
    $session->save();
    \Drupal::requestStack()->pop();
    $id = $session->getId();
    try {
        $stored = (int) \Drupal::database()->query('SELECT COUNT(*) FROM {sessions} WHERE sid = :sid', [':sid' => Drupal\Component\Utility\Crypt::hashBase64($id)])->fetchField();
    } catch (\Throwable $exception) {
        $stored = 0;
    }

    return [$id, $stored, \Drupal::VERSION];
});
$check('Drupal ' . $written[2] . ' stored its own session through the bridge', 1 === $written[1] && $written[0] !== $platformId, $written[0]);
$check('platform session open, same name and id', \PHP_SESSION_ACTIVE === session_status() && 'eZSESSID' === session_name() && $platformId === session_id());
$platform->save();
$raw = (string) @file_get_contents($dir . '/sess_' . $platformId);
$check('platform session data intact', strpos($raw, 'platform_user') !== false && strpos($raw, 'mkb_bridge') === false);
$check('platform state restored', [] === array_diff($before->diff(GlobalState::capture()), ['sessionSet', 'session']), implode(' ', $before->diff(GlobalState::capture())));

printf("%s: %d of %d checks passed\n", in_array(false, $results, true) ? 'FAILED' : 'PASSED', count(array_filter($results)), count($results));
