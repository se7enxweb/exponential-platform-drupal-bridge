<?php

declare(strict_types=1);

namespace Drupal\exp_mkb_companion\PageCache;

use Drupal\Core\PageCache\RequestPolicyInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * A request that carries the platform's identity assertion is never answered from Drupal's page
 * cache: the page cache serves anonymous pages before any authentication provider runs, so a
 * signed-in reader would get the anonymous copy (MKB-R14).
 */
final class DenyAssertedRequests implements RequestPolicyInterface
{
    public function check(Request $request): ?string
    {
        return $request->headers->has('X-Exp-Kernel-Identity') ? self::DENY : null;
    }
}
