<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Drupal\Add;

use Exponential\MultiKernel\Add\AddContext;
use Exponential\MultiKernel\Add\AddStep;
use Exponential\MultiKernel\Add\AddStepProviderInterface;
use Exponential\MultiKernel\System\ComposerRunnerInterface;
use Exponential\MultiKernel\System\ComposerSnapshot;
use Exponential\MultiKernel\System\FpmPoolGenerator;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Drupal's part of `exponential:kernel:add drupal`.
 *
 * In-process (Drupal 11 on 5.x only): drupal/core and its scaffold plugin are required into the
 * platform project, with Drupal's web root scaffolded to drupal/<name>/web (never the platform's
 * public/), and a settings include without secrets.
 * Proxy (Drupal 10 everywhere, Drupal 11 on every other line): Drupal gets its own Composer project
 * (`composer create-project drupal/recommended-project`), the companion module, the PHP-FPM pool
 * and the signing key file.
 * Either way the site is installed afterwards with `exponential:kernel:run <name> -- site:install`.
 */
final class DrupalAddSteps implements AddStepProviderInterface
{
    /**
     * @readonly
     */
    private ComposerRunnerInterface $composer;
    /**
     * @readonly
     */
    private Filesystem $fs;

    public function __construct(ComposerRunnerInterface $composer, ?Filesystem $fs = null)
    {
        $fs ??= new Filesystem();
        $this->composer = $composer;
        $this->fs = $fs;
    }

    public function supports(string $kernel): bool
    {
        return 'drupal' === $kernel;
    }

    public function steps(AddContext $context): array
    {
        $name = $context->name;
        $project = rtrim($context->projectDir, '/');
        $base = $project . '/drupal/' . $name;
        $web = $base . '/web';
        $env = 'EXP_MKB_' . strtoupper((string) preg_replace('/[^a-z0-9]+/i', '_', $name));
        $secrets = $project . '/var/multi-kernel/secrets';
        $saltFile = $secrets . '/' . $name . '-hash-salt';
        $constraint = preg_match('/^\d+$/', $context->version) ? '^' . $context->version . '.0' : $context->version;
        $composer = $this->composer;
        $fs = $this->fs;
        $steps = [];

        $context->instance['root'] = $web;
        $context->instance['options'] = ['environment' => 'prod'];

        if (!$context->isProxy()) {
            $relativeWeb = 'drupal/' . $name . '/web';
            /** @var ComposerSnapshot|null $snapshot set by the apply step, read by its rollback */
            $snapshot = null;
            $steps[] = new AddStep(
                'composer',
                sprintf('composer require drupal/core:%s drupal/core-composer-scaffold:%s --no-scripts, web root scaffolded to %s', $constraint, $constraint, $relativeWeb),
                ['packages' => ['drupal/core:' . $constraint, 'drupal/core-composer-scaffold:' . $constraint], 'web_root' => $relativeWeb],
                static function () use ($composer, $project, $constraint, $relativeWeb, &$snapshot): void {
                    $taken = ComposerSnapshot::take($project);
                    $snapshot = $taken;
                    try {
                        $composer->run($project, ['config', 'extra.drupal-scaffold.locations.web-root', $relativeWeb]);
                        $composer->run($project, ['config', 'allow-plugins.drupal/core-composer-scaffold', 'true']);
                        $composer->run($project, ['require', 'drupal/core:' . $constraint, 'drupal/core-composer-scaffold:' . $constraint, '--no-scripts']);
                    } catch (\Throwable $e) {
                        $taken->restore($composer);
                        throw $e;
                    }
                },
                static function () use ($composer, &$snapshot): void {
                    ($nullsafeVariable1 = $snapshot) ? $nullsafeVariable1->restore($composer) : null;
                },
            );
        } else {
            $existed = is_dir($base);
            $steps[] = new AddStep(
                'project',
                sprintf('composer create-project drupal/recommended-project:%s %s (its own vendor/)', $constraint, $base),
                ['dir' => $base, 'exists' => $existed],
                static function () use ($composer, $project, $base, $constraint, $existed): void {
                    if (!$existed) {
                        $composer->run($project, ['create-project', 'drupal/recommended-project:' . $constraint, $base]);
                    }
                },
                $existed ? null : static function () use ($fs, $base): void {
                    $fs->remove($base);
                },
            );
            $socket = FpmPoolGenerator::socketPath($context->site, $name);
            $user = (string) ($context->option('pool-user') ?? 'www-data');
            $keysFile = $secrets . '/' . $name . '-keys.json';
            $poolFile = $context->systemDir() . '/php-fpm-pool.conf';
            $pool = (new FpmPoolGenerator())->generate(
                FpmPoolGenerator::poolName($context->site, $name),
                $socket,
                $user,
                $user,
                (string) ($context->option('pool-listen-owner') ?? $user),
                [$base, $secrets, sys_get_temp_dir()],
                ['EXP_MKB_INSTANCE' => $name, 'EXP_MKB_KEYS_FILE' => $keysFile, 'EXP_MKB_USERS' => 'platform-master', $env . '_HASH_SALT_FILE' => $saltFile],
            );
            $context->instance['options'] += array_filter(['pool_user' => $user, 'pool_php' => $context->option('pool-php')]);
            $context->instance['transport'] = ['type' => 'fastcgi', 'address' => 'unix://' . $socket, 'script_filename' => $web . '/index.php', 'script_name' => '/index.php'];
            $context->instance['identity'] = ['mode' => 'assertion', 'keys' => '%env(json:file:' . $env . '_KEYS_FILE)%'];
            $module = \dirname(__DIR__, 2) . '/companion/exp_mkb_companion';
            $steps[] = new AddStep(
                'proxy',
                sprintf('write %s, the companion module into %s/modules/custom and the signing key file', $poolFile, $web),
                ['pool' => $poolFile, 'socket' => $socket, 'pool_user' => $user, 'keys_file' => $keysFile, 'env' => [$env . '_KEYS_FILE' => $keysFile], 'enable' => 'exponential:kernel:run ' . $name . ' -- pm:enable exp_mkb_companion'],
                static function () use ($fs, $poolFile, $pool, $web, $module, $keysFile): void {
                    $fs->dumpFile($poolFile, $pool);
                    $fs->mirror($module, $web . '/modules/custom/exp_mkb_companion', null, ['override' => true]);
                    if (!is_file($keysFile)) {
                        $fs->dumpFile($keysFile, (string) json_encode(['k' . date('Ymd') => base64_encode(random_bytes(32))]));
                        $fs->chmod($keysFile, 0640);
                    }
                },
                static function () use ($fs, $poolFile, $web): void {
                    $fs->remove([$poolFile, $web . '/modules/custom/exp_mkb_companion']);
                },
            );
        }

        $settings = $web . '/sites/default/settings.mkb.php';
        $steps[] = new AddStep(
            'settings',
            sprintf('write %s (database from the environment, hash salt from %s) and include it from settings.php', $settings, $saltFile),
            ['file' => $settings, 'salt' => $saltFile, 'env' => [$env . '_HASH_SALT_FILE' => $saltFile, $env . '_DB_URL' => 'mysql://user:password@host:3306/database (set it, never write it here)']],
            static function () use ($fs, $settings, $saltFile, $env, $web): void {
                if (!is_file($saltFile)) {
                    $fs->dumpFile($saltFile, bin2hex(random_bytes(32)));
                    $fs->chmod($saltFile, 0640);
                }
                $fs->dumpFile($settings, Settings::include($env));
                $main = $web . '/sites/default/settings.php';
                $line = "\nif (file_exists(__DIR__ . '/settings.mkb.php')) {\n    include __DIR__ . '/settings.mkb.php';\n}\n";
                $current = is_file($main) ? (string) file_get_contents($main) : "<?php\n";
                if (false === strpos($current, 'settings.mkb.php')) {
                    $fs->dumpFile($main, $current . $line);
                }
            },
            static function () use ($fs, $settings): void {
                $fs->remove($settings);
            },
        );

        return $steps;
    }
}
