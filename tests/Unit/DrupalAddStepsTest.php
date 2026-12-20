<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Drupal\Tests\Unit;

use Exponential\MultiKernel\Add\AddContext;
use Exponential\MultiKernel\Add\StepRunner;
use Exponential\MultiKernel\Compatibility\CompatibilityChecker;
use Exponential\MultiKernel\Drupal\Add\DrupalAddSteps;
use Exponential\MultiKernel\System\ComposerRunnerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

final class DrupalAddStepsTest extends TestCase
{
    private string $project;
    /** @var list<list<string>> */
    private array $calls = [];

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/mkb-dr-add-' . bin2hex(random_bytes(4));
        (new Filesystem())->dumpFile($this->project . '/composer.json', '{"require": {}}');
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove($this->project);
        putenv('EXP_MKB_PORTAL_DB_URL');
        putenv('EXP_MKB_PORTAL_HASH_SALT_FILE');
    }

    private function run_(string $line, string $version): array
    {
        $calls = &$this->calls;
        $composer = new class ($calls) implements ComposerRunnerInterface {
            private array $calls;
            public function __construct(array &$calls)
            {
                $this->calls = $calls;
            }

            public function run(string $projectDir, array $arguments): void
            {
                $this->calls[] = $arguments;
            }
        };
        $decision = (new CompatibilityChecker(['drupal-session' => true]))->decide($line, 'drupal', $version);
        $context = new AddContext('portal', 'drupal', $version, $line, $decision, $this->project, 'www.example.com', 'mysql', ['kernel' => 'drupal', 'mode' => $decision->mode->value, 'public_base_url' => '/portal'], ['pool-user' => 'example']);
        $steps = (new DrupalAddSteps($composer))->steps($context);
        self::assertTrue((new StepRunner())->run($steps)->ok);

        return [$steps, $context];
    }

    public function testDrupal11OnFiveIsInProcessInThePlatformProject(): void
    {
        [$steps, $context] = $this->run_('5.x', '11');
        self::assertSame('in-process', $context->decision->mode->value);
        self::assertSame(['composer', 'settings'], array_map(static fn ($s) => $s->name, $steps));
        self::assertSame(['config', 'extra.drupal-scaffold.locations.web-root', 'drupal/portal/web'], $this->calls[0], 'Drupal never scaffolds into the platform\'s public/');
        self::assertSame(['require', 'drupal/core:^11.0', 'drupal/core-composer-scaffold:^11.0', '--no-scripts'], $this->calls[2]);
        self::assertSame($this->project . '/drupal/portal/web', $context->instance['root']);
    }

    public function testDrupal10IsProxiedInItsOwnProject(): void
    {
        [$steps, $context] = $this->run_('5.x', '10');
        self::assertSame('proxy', $context->decision->mode->value);
        self::assertSame(['project', 'proxy', 'settings'], array_map(static fn ($s) => $s->name, $steps));
        self::assertSame('create-project', $this->calls[0][0]);
        self::assertFileExists($this->project . '/drupal/portal/web/modules/custom/exp_mkb_companion/exp_mkb_companion.services.yml');
        self::assertSame($this->project . '/drupal/portal/web/index.php', $context->instance['transport']['script_filename']);
    }

    public function testDrupal11OnSixIsProxied(): void
    {
        [, $context] = $this->run_('6.x', '11');
        self::assertSame('proxy', $context->decision->mode->value);
    }

    public function testSettingsIncludeHasNoSecretAndReadsTheEnvironment(): void
    {
        $this->run_('6.x', '11');
        $file = $this->project . '/drupal/portal/web/sites/default/settings.mkb.php';
        self::assertStringContainsString('settings.mkb.php', (string) file_get_contents($this->project . '/drupal/portal/web/sites/default/settings.php'));
        $salt = $this->project . '/var/multi-kernel/secrets/portal-hash-salt';
        self::assertSame(64, \strlen((string) file_get_contents($salt)));
        self::assertStringNotContainsString((string) file_get_contents($salt), (string) file_get_contents($file));
        putenv('EXP_MKB_PORTAL_DB_URL=mysql://drupal:s3cret@10.0.0.2:3307/portal');
        putenv('EXP_MKB_PORTAL_HASH_SALT_FILE=' . $salt);
        $databases = [];
        $settings = [];
        include $file;
        self::assertSame(['driver' => 'mysql', 'database' => 'portal', 'username' => 'drupal', 'password' => 's3cret', 'host' => '10.0.0.2', 'port' => 3307, 'prefix' => ''], $databases['default']['default']);
        self::assertSame(file_get_contents($salt), $settings['hash_salt']);
    }
}
