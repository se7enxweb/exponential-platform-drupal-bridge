<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Drupal\Tests\Unit;

use Exponential\MultiKernel\Drupal\Remove\DrupalRemoveSteps;
use Exponential\MultiKernel\Remove\RemoveContext;
use Exponential\MultiKernel\System\TableStoreInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;

/** kernel:remove --purge, Drupal's part: back up first, move rather than delete, undo. */
final class DrupalRemoveStepsTest extends TestCase
{
    /** @var string */
    private $project;

    /** @var string */
    private $outside;

    /** @var array<string, array<string, string>> database URL => table => rows */
    private $db = [];

    private function store(): TableStoreInterface
    {
        $db = &$this->db;

        return new class ($db) implements TableStoreInterface {
            /** @var array<string, array<string, string>> */
            private $db;

            public function __construct(array &$db)
            {
                $this->db = &$db;
            }

            public function tablesWithPrefix(string $dsn, string $prefix): ?array
            {
                if (!isset($this->db[$dsn])) {
                    return null;
                }

                return array_values(array_filter(array_map('strval', array_keys($this->db[$dsn])), static function (string $t) use ($prefix): bool {
                    return '' === $prefix || 0 === strpos($t, $prefix);
                }));
            }

            public function dump(string $dsn, array $tables, string $file): void
            {
                file_put_contents($file, (string) json_encode(array_intersect_key($this->db[$dsn], array_flip($tables))));
            }

            public function drop(string $dsn, array $tables): void
            {
                $this->db[$dsn] = array_diff_key($this->db[$dsn], array_flip($tables));
            }

            public function restore(string $dsn, string $file): void
            {
                $this->db[$dsn] += (array) json_decode((string) file_get_contents($file), true);
            }
        };
    }

    /** @param list<\Exponential\MultiKernel\Add\AddStep> $steps */
    private static function runWithLaterFailure(array $steps): \Exponential\MultiKernel\Add\StepResult
    {
        $steps[] = new \Exponential\MultiKernel\Add\AddStep('later', 'fails', [], static function (): void {
            throw new \RuntimeException('later failure');
        });

        return (new \Exponential\MultiKernel\Add\StepRunner())->run($steps);
    }

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/mkb-rm-p-' . bin2hex(random_bytes(4));
        $this->outside = sys_get_temp_dir() . '/mkb-rm-o-' . bin2hex(random_bytes(4));
        (new Filesystem())->mkdir([$this->project, $this->outside]);
    }

    protected function tearDown(): void
    {
        (new Filesystem())->remove([$this->project, $this->outside]);
        foreach (['EXP_MKB_SITE_DB_URL', 'MKB_WP_SEP_NAME', 'MKB_WP_SEP_HOST', 'MKB_WP_SEP_USER', 'MKB_WP_SEP_PASS'] as $k) {
            unset($_SERVER[$k]);
        }
    }

    /** @param array<string, mixed> $instance */
    private function context(string $name, array $instance, ?string $platform = 'mysql://u:p@127.0.0.1:3306/platform'): RemoveContext
    {
        return new RemoveContext($name, 'drupal', $instance, $this->project, $this->project . '/var/multi-kernel/backup/t-' . $name, $platform, $this->store());
    }

    public function testOwnDatabaseAndOutsideCompanion(): void
    {
        $_SERVER['EXP_MKB_SITE_DB_URL'] = 'mysql://d:x@127.0.0.1:3306/drupal_site';
        $this->db['mysql://d:x@127.0.0.1:3306/drupal_site'] = ['users' => 'a', 'node' => 'b'];
        $fs = new Filesystem();
        $fs->dumpFile($this->outside . '/sites/default/settings.mkb.php', '<?php');
        $fs->dumpFile($this->outside . '/modules/custom/exp_mkb_companion/exp_mkb_companion.info.yml', 'name: x');
        $bridge = new DrupalRemoveSteps();
        $c = $this->context('site', ['root' => $this->outside]);
        self::assertCount(3, $bridge->describe($c));
        self::assertTrue($c->tablesHandled);
        $result = (new \Exponential\MultiKernel\Add\StepRunner())->run($bridge->removeSteps($c));
        self::assertTrue($result->ok);
        self::assertSame([], $this->db['mysql://d:x@127.0.0.1:3306/drupal_site']);
        self::assertDirectoryDoesNotExist($this->outside . '/modules/custom/exp_mkb_companion');
        self::assertFileExists($c->backupDir . '/companion/settings.mkb.php');
    }

    public function testThePlatformDatabaseIsNeverEmptiedAndTheModuleThenStays(): void
    {
        $_SERVER['EXP_MKB_SITE_DB_URL'] = 'mysql://other:y@localhost/platform';
        $this->db['mysql://other:y@localhost/platform'] = ['users' => 'a'];
        (new Filesystem())->dumpFile($this->outside . '/modules/custom/exp_mkb_companion/x.yml', 'x');
        $c = $this->context('site', ['root' => $this->outside]);
        self::assertSame([], (new DrupalRemoveSteps())->removeSteps($c));
        self::assertStringContainsString("the platform's own database", implode("\n", $c->notes));
        self::assertStringContainsString('companion module', implode("\n", $c->notes));
    }
}
