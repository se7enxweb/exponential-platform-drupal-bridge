<?php

// Declarations of the Drupal interfaces the bridge calls, for static analysis only
// (phpstan.neon.dist scanFiles). Drupal core is not a dependency of the bridge. Never loaded at
// run time.

namespace Drupal\Core;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

interface DrupalKernelInterface
{
    public function handle(Request $request, int $type = 1, bool $catch = true): Response;

    public function terminate(Request $request, Response $response): void;

    public function shutdown(): void;
}
