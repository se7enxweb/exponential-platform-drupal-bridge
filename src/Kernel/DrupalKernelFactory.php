<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Drupal\Kernel;

use Exponential\MultiKernel\Kernel\ForeignKernelInterface;
use Exponential\MultiKernel\Kernel\KernelFactoryInterface;
use Exponential\MultiKernel\Kernel\KernelMode;
use Exponential\MultiKernel\Runtime\NativeSessionSwitch;

/**
 * In-process Drupal instances (lines whose Synergy fits Drupal 11: 5.x). The platform session is
 * restored with the save handler the platform's session storage registered, when one is given.
 */
final class DrupalKernelFactory implements KernelFactoryInterface
{
    /**
     * @var \Closure(): void|null
     *
     * @readonly
     */
    private ?\Closure $restorePlatformSessionHandler = null;

    /** @param (\Closure(): void)|null $restorePlatformSessionHandler */
    public function __construct(?\Closure $restorePlatformSessionHandler = null)
    {
        $this->restorePlatformSessionHandler = $restorePlatformSessionHandler;
    }

    /**
     * @param mixed $mode
     */
    public function supports(string $kernelType, $mode, array $config): bool
    {
        return 'drupal' === $kernelType && KernelMode::InProcess === $mode;
    }

    public function create(string $name, array $config): ForeignKernelInterface
    {
        $root = (string) ($config['root'] ?? '');
        if ('' === $root) {
            throw new \LogicException(sprintf('Drupal instance "%s" needs "root": the Drupal web root.', $name));
        }
        $autoloader = null;
        foreach (spl_autoload_functions() ?: [] as $f) {
            if (\is_array($f) && \is_object($f[0]) && 'Composer\\Autoload\\ClassLoader' === get_class($f[0])) {
                $autoloader = $f[0];
                break;
            }
        }
        if (null === $autoloader) {
            throw new \LogicException('No Composer class loader is registered.');
        }
        $mount = null;
        if (!empty($config['public_base_url'])) {
            $path = rtrim((string) parse_url((string) $config['public_base_url'], PHP_URL_PATH), '/');
            $mount = '' === $path ? null : $path;
        }

        return new DrupalKernel($name, rtrim($root, '/'), $autoloader, new NativeSessionSwitch($this->restorePlatformSessionHandler), $mount, (string) ($config['options']['environment'] ?? 'prod'));
    }
}
