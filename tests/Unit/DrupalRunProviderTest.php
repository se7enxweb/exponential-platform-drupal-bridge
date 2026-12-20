<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Drupal\Tests\Unit;

use Exponential\MultiKernel\Drupal\Run\DrupalRunProvider;
use Exponential\MultiKernel\Run\RunContext;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class DrupalRunProviderTest extends TestCase
{
    public function testRefusalAndCron(): void
    {
        $p = new DrupalRunProvider();
        self::assertSame(['cron'], $p->cronArguments());
        self::assertNotNull($p->refuse(['-y', 'pm:download', 'views']));
        self::assertNull($p->refuse(['pm:enable', 'exp_mkb_companion']));
        self::assertNull($p->refuse(['--version']));
    }

    public function testSpecForInProcessAndProxy(): void
    {
        $root = sys_get_temp_dir() . '/mkb-drun-' . bin2hex(random_bytes(4));
        $fs = new Filesystem();
        $fs->dumpFile($root . '/vendor/drush/drush/drush.php', '');
        $fs->dumpFile($root . '/drupal/portal/vendor/drush/drush/drush.php', '');
        $p = new DrupalRunProvider();
        $in = $p->spec(new RunContext('portal', 'drupal', ['mode' => 'in-process', 'root' => $root . '/drupal/portal/web'], $root, ['status']));
        self::assertSame([$root . '/vendor/drush/drush/drush.php', '--root=' . $root . '/drupal/portal/web', 'status'], $in->script);
        $px = $p->spec(new RunContext('portal', 'drupal', ['mode' => 'proxy', 'root' => $root . '/drupal/portal/web'], $root, ['cron']));
        self::assertSame($root . '/drupal/portal/vendor/drush/drush/drush.php', $px->script[0], 'a proxied Drupal uses its own drush');
        $fs->remove($root);
    }

    public function testRealDrush(): void
    {
        $project = getenv('MKB_DRUPAL_PROJECT');
        // drush runs on Drupal's PHP (8.3+ for Drupal 11); kernel:run uses the pool's PHP.
        $php = getenv('MKB_DRUPAL_PHP') ?: PHP_BINARY;
        if (!$project || (PHP_BINARY === $php && \PHP_VERSION_ID < 80300)) {
            self::markTestSkipped('MKB_DRUPAL_PROJECT is not set, or this PHP is older than Drupal 11 needs (set MKB_DRUPAL_PHP).');
        }
        $spec = (new DrupalRunProvider())->spec(new RunContext('portal', 'drupal', ['mode' => 'proxy', 'root' => $project . '/web'], '/unused', ['status', '--field=drupal-version']));
        $process = new Process(array_merge([$php], $spec->script), $spec->cwd);
        $process->run();
        self::assertSame(0, $process->getExitCode(), $process->getErrorOutput());
        self::assertMatchesRegularExpression('/^11\./', trim($process->getOutput()));
    }
}
