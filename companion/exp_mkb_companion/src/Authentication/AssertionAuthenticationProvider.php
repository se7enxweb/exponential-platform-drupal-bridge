<?php

declare(strict_types=1);

namespace Drupal\exp_mkb_companion\Authentication;

use Drupal\Core\Authentication\AuthenticationProviderInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\KeyValueStore\KeyValueExpirableFactoryInterface;
use Drupal\Core\KeyValueStore\KeyValueFactoryInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\HttpFoundation\Request;

/**
 * Authenticates a proxied request from the platform's signed identity assertion.
 *
 * Settings (environment of the PHP-FPM pool): EXP_MKB_INSTANCE, EXP_MKB_KEYS_FILE or EXP_MKB_KEYS,
 * EXP_MKB_USERS (platform-master, two-way, separate), EXP_MKB_LINK_BY_LOGIN.
 *
 * The link from a platform user to a Drupal account is kept in the key/value collection
 * `exp_mkb_companion.links`; with EXP_MKB_LINK_BY_LOGIN a first visit links by e-mail or name.
 * Nonces are kept in the expirable collection `exp_mkb_companion.nonces`, so a replay is refused by
 * every worker of the pool. An invalid assertion authenticates nobody and is logged.
 */
final class AssertionAuthenticationProvider implements AuthenticationProviderInterface
{
    public const HEADER = 'X-Exp-Kernel-Identity';

    public function __construct(
        private readonly EntityTypeManagerInterface $entities,
        private readonly KeyValueFactoryInterface $keyValue,
        private readonly KeyValueExpirableFactoryInterface $expirable,
        private readonly LoggerChannelFactoryInterface $loggers,
    ) {
    }

    public function applies(Request $request): bool
    {
        return $request->headers->has(self::HEADER) && 'separate' !== (getenv('EXP_MKB_USERS') ?: 'platform-master');
    }

    public function authenticate(Request $request): ?AccountInterface
    {
        $token = (string) $request->headers->get(self::HEADER);
        $request->headers->remove(self::HEADER);
        $nonces = $this->expirable->get('exp_mkb_companion.nonces');
        $remember = static function (string $nonce, int $until) use ($nonces): bool {
            $key = hash('sha256', $nonce);
            if ($nonces->has($key)) {
                return false;
            }
            $nonces->setWithExpire($key, 1, max(1, $until - time()));

            return true;
        };
        try {
            $claims = AssertionCheck::verify($token, $request->getMethod(), $request->getPathInfo(), (string) $request->getContent(), AssertionCheck::keysFromEnvironment(), (string) getenv('EXP_MKB_INSTANCE'), null, $remember);
        } catch (\RuntimeException $e) {
            $this->loggers->get('exp_mkb_companion')->warning('Identity refused: @reason', ['@reason' => $e->getMessage()]);

            return null;
        }
        if (null === ($claims['sub'] ?? null)) {
            return null;
        }

        $account = $this->linkedAccount((string) $claims['sub'], isset($claims['login']) ? (string) $claims['login'] : null);
        if ($account instanceof \Drupal\user\UserInterface) {
            self::applyRoles($account, (array) ($claims['roles'] ?? []));
        }

        return $account;
    }

    /**
     * MKB-R14, R17: the roles the platform asserted (the instance's role map) that are Drupal role
     * ids become the user's roles; unknown roles are ignored, and with none known the user is left
     * as it is. EXP_MKB_APPLY_ROLES=0 turns this off.
     *
     * @param list<mixed> $roles
     */
    public static function applyRoles(\Drupal\user\UserInterface $account, array $roles): void
    {
        if ('0' === (string) getenv('EXP_MKB_APPLY_ROLES') || [] === $roles) {
            return;
        }
        $known = array_keys(\Drupal\user\Entity\Role::loadMultiple());
        $want = array_values(array_diff(array_intersect(array_map('strval', $roles), $known), ['anonymous', 'authenticated']));
        if ([] === $want) {
            return;
        }
        sort($want);
        $have = $account->getRoles(true);
        sort($have);
        if ($have === $want) {
            return;
        }
        foreach ($have as $role) {
            $account->removeRole($role);
        }
        foreach ($want as $role) {
            $account->addRole($role);
        }
        $account->save();
    }

    private function linkedAccount(string $sub, ?string $login): ?AccountInterface
    {
        $links = $this->keyValue->get('exp_mkb_companion.links');
        $storage = $this->entities->getStorage('user');
        $uid = $links->get($sub);
        if (null !== $uid) {
            $user = $storage->load($uid);

            return $user instanceof AccountInterface && $user->isActive() ? $user : null;
        }
        if (!getenv('EXP_MKB_LINK_BY_LOGIN') || null === $login || '' === $login) {
            return null;
        }
        foreach (['mail', 'name'] as $field) {
            $found = $storage->loadByProperties([$field => $login]);
            $user = reset($found);
            if ($user instanceof AccountInterface && $user->isActive()) {
                $links->set($sub, (int) $user->id());

                return $user;
            }
        }

        return null;
    }
}
