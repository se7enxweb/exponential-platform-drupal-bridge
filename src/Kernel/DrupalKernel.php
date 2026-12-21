<?php

declare(strict_types=1);

namespace Exponential\MultiKernel\Drupal\Kernel;

use Exponential\MultiKernel\Kernel\ForeignKernelInterface;
use Exponential\MultiKernel\Kernel\KernelMode;
use Exponential\MultiKernel\Proxy\RoutePath;
use Exponential\MultiKernel\Runtime\NativeSessionSwitch;
use Exponential\MultiKernel\Runtime\StateGuard;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Drupal 11 running inside the platform's process. Only where the line's Synergy fits Drupal's
 * Symfony (5.x: Synergy 7.4); every other line proxies Drupal, and Drupal 10 is always proxied.
 *
 * Drupal starts its own native PHP session. WP0 showed that without isolation Drupal writes into
 * the platform's session and closes it; so every call runs inside the bundle's
 * {@see NativeSessionSwitch} as well as its {@see StateGuard}: the platform session is closed
 * before Drupal runs and reopened, with the same id, handler and data, afterwards.
 */
final class DrupalKernel implements ForeignKernelInterface
{
    public const array PLATFORM_COOKIES = ['PHPSESSID', 'eZSESSID*', 'IBX_SESSION_ID*', 'REMEMBERME', 'is_logged_in'];

    /** @var \Drupal\Core\DrupalKernelInterface|null */
    private ?object $kernel = null;
    private readonly StateGuard $guard;

    /**
     * @param string $appRoot    the Drupal web root (holds index.php and core/)
     * @param object $autoloader the Composer class loader of the project Drupal lives in
     */
    public function __construct(
        private readonly string $name,
        private readonly string $appRoot,
        private readonly object $autoloader,
        private readonly NativeSessionSwitch $sessions,
        private readonly ?string $mount = null,
        private readonly string $environment = 'prod',
    ) {
        $this->guard = new StateGuard($appRoot);
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getKernelType(): string
    {
        return 'drupal';
    }

    public function getMode(): KernelMode
    {
        return KernelMode::InProcess;
    }

    public function runInside(callable $callback): mixed
    {
        return $this->guard->run(fn (): mixed => $this->sessions->around(function () use ($callback): mixed {
            $this->boot(Request::create('http://localhost/'));

            return $callback();
        }));
    }

    public function matches(Request $request): bool
    {
        return null === $this->mount || RoutePath::under($this->mount, $request->getPathInfo());
    }

    public function reset(): void
    {
        if (null === $this->kernel) {
            return;
        }
        $kernel = $this->kernel;
        $this->guard->run(fn () => $this->sessions->around(static fn () => $kernel->shutdown()));
        $this->kernel = null;
    }

    public function handle(Request $request): Response
    {
        $foreign = self::forDrupal($request);

        return $this->guard->run(fn (): Response => $this->sessions->around(function () use ($foreign): Response {
            $kernel = $this->boot($foreign);
            $response = $kernel->handle($foreign);
            $kernel->terminate($foreign, $response);

            return $response;
        }));
    }

    /** @return \Drupal\Core\DrupalKernelInterface the booted kernel */
    private function boot(Request $request): object
    {
        if (null !== $this->kernel) {
            return $this->kernel;
        }
        if (!is_file($this->appRoot . '/core/lib/Drupal/Core/DrupalKernel.php')) {
            throw new \RuntimeException(sprintf('"%s" is not a Drupal web root (no core/).', $this->appRoot));
        }
        $class = '\\Drupal\\Core\\DrupalKernel';
        $kernel = $class::createFromRequest($request, $this->autoloader, $this->environment, true, $this->appRoot);
        $this->kernel = $kernel;

        return $kernel;
    }

    /** A copy without the platform's session and login cookies (decision 51). */
    public static function forDrupal(Request $request): Request
    {
        $copy = $request->duplicate();
        foreach (array_keys($copy->cookies->all()) as $cookie) {
            foreach (self::PLATFORM_COOKIES as $pattern) {
                if (str_ends_with($pattern, '*') ? str_starts_with((string) $cookie, substr($pattern, 0, -1)) : $cookie === $pattern) {
                    $copy->cookies->remove((string) $cookie);
                }
            }
        }
        $copy->headers->remove('cookie');

        return $copy;
    }
}
