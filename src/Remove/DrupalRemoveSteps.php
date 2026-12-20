<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Drupal\Remove;

use Exponential\MultiKernel\Remove\MoveIntoBackup;
use Exponential\MultiKernel\Remove\OwnDatabase;
use Exponential\MultiKernel\Remove\RemoveContext;
use Exponential\MultiKernel\Remove\RemoveStepProviderInterface;

/**
 * Drupal's part of `exponential:kernel:remove --purge`:
 *
 * - its database, from `EXP_MKB_<NAME>_DB_URL` (what settings.mkb.php reads): every table is
 *   dumped into the backup, then dropped; never the platform's own database.
 * - when the web root is outside the project: settings.mkb.php and, once the database is purged
 *   too, the companion module (an enabled module that is missing would break a site that keeps
 *   its database). Inside the project both move with the instance's directories.
 *
 * PHP 7.4 syntax: every branch.
 */
final class DrupalRemoveSteps implements RemoveStepProviderInterface
{
    public function supports(string $kernel): bool
    {
        return 'drupal' === $kernel;
    }

    public function describe(RemoveContext $context): array
    {
        $context->tablesHandled = true;
        $lines = OwnDatabase::describe($context, self::dsn($context), '', 'Drupal database');
        foreach (self::outsideFiles($context) as $path => $rel) {
            $lines[] = 'Drupal ' . basename($path) . ' in ' . \dirname($path) . ' (outside the project)';
        }

        return $lines;
    }

    public function removeSteps(RemoveContext $context): array
    {
        $steps = OwnDatabase::steps($context, self::dsn($context), '', 'Drupal database');
        $databasePurged = [] !== $steps;
        $moves = self::outsideFiles($context);
        $module = $context->root() . '/modules/custom/exp_mkb_companion';
        if (isset($moves[$module]) && !$databasePurged) {
            unset($moves[$module]);
            $context->notes[] = sprintf('Drupal companion module %s stays: the database is not purged, and an enabled module that is missing breaks the site. Uninstall it there first.', $module);
        }
        $step = MoveIntoBackup::step($context, 'companion', 'move settings.mkb.php and the companion module into the backup', $moves);
        if (null !== $step) {
            $steps[] = $step;
        }

        return $steps;
    }

    private static function dsn(RemoveContext $context): ?string
    {
        return RemoveContext::env('EXP_MKB_' . strtoupper((string) preg_replace('/[^a-z0-9]+/i', '_', $context->name)) . '_DB_URL');
    }

    /** @return array<string, string> */
    private static function outsideFiles(RemoveContext $context): array
    {
        $web = $context->root();
        $out = [];
        foreach (['/sites/default/settings.mkb.php' => 'companion/settings.mkb.php', '/modules/custom/exp_mkb_companion' => 'companion/exp_mkb_companion'] as $rel => $to) {
            $path = $web . $rel;
            if ('' !== $web && file_exists($path) && !$context->insideProject($path)) {
                $out[$path] = $to;
            }
        }

        return $out;
    }
}
