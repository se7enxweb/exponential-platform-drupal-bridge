<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Drupal\Run;

use Exponential\MultiKernel\Run\RunContext;
use Exponential\MultiKernel\Run\RunProviderInterface;
use Exponential\MultiKernel\Run\RunSpec;

/**
 * drush for `exponential:kernel:run <name> -- <args>`: the platform project's drush for an
 * in-process instance, the Drupal project's own drush for a proxied one, always with --root set to
 * the instance's web root. Commands that fetch or update code outside Composer are refused.
 */
final class DrupalRunProvider implements RunProviderInterface
{
    /**
     * @var mixed[]
     */
    private const REFUSED = ['pm:download', 'dl', 'self-update', 'selfupdate', 'pm:security-php'];

    public function supports(string $kernel): bool
    {
        return 'drupal' === $kernel;
    }

    public function cronArguments(): array
    {
        return ['cron'];
    }

    public function refuse(array $args): ?string
    {
        foreach ($args as $a) {
            if (0 === strncmp($a, '-', strlen('-'))) {
                continue;
            }

            return \in_array($a, self::REFUSED, true) ? sprintf('"drush %s" changes code outside Composer and is refused; use composer require/update instead.', $a) : null;
        }

        return null;
    }

    public function spec(RunContext $context): RunSpec
    {
        $web = rtrim((string) ($context->instance['root'] ?? ''), '/');
        $project = $context->isProxy() ? \dirname($web) : rtrim($context->projectDir, '/');
        $drush = $context->instance['options']['drush'] ?? $project . '/vendor/drush/drush/drush.php';
        if (!is_file((string) $drush)) {
            throw new \RuntimeException(sprintf('drush is not installed in %s: composer require drush/drush there (or set options.drush).', $project));
        }

        return new RunSpec(array_merge([(string) $drush, '--root=' . $web], $context->args), $project);
    }
}
