# Exponential Platform Drupal bridge

Drupal inside Exponential Platform: Drupal 11 and 12, in-process on DXP 5.x or proxied with its own PHP-FPM pool on every line from 2.5 to 6.x. Signed sign-in module, drush through exponential:kernel:run, cache tags and invalidation shared with the platform, backup-first kernel:remove.

`se7enxweb/exponential-platform-drupal-bridge` adds Drupal 10, 11 and 12 to the Exponential Platform
Multi-Kernel Bridge (MKB, `se7enxweb/exponential-platform-multi-kernel-bundle`).

> **Status:** released as `1.3.0.0` (2026-12-21; later fixes count the last position, `1.3.0.1`); the
> branch head is on Packagist as `5.x-dev`. This is branch `5.x`:
> Exponential Platform DXP 5.x (Synergy 7.4, PHP 8.3+); branch `6.x` targets DXP 6.x.

Install guide: [`docs/install.md`](docs/install.md). Upgrade notes: [`UPGRADE.md`](UPGRADE.md).

This package never requires Drupal.

## Modes

| Drupal | 2.5 | 3.3 | 4.6 | 5.x (Synergy 7.4) | 6.x (Synergy 8.2) |
|---|---|---|---|---|---|
| 10 | proxy | proxy | proxy | proxy | proxy |
| 11 | proxy | proxy | proxy | **in-process** (WP0 gate passed with the session switch) | proxy |

**In-process** (`Kernel\DrupalKernel`): Drupal starts its own native PHP session. Without isolation
it writes into the platform's session and closes it (WP0). Every call therefore runs inside the
bundle's `NativeSessionSwitch` as well as its `StateGuard`: the platform session is closed before
Drupal runs and reopened, with the same id, save handler and data, afterwards. Drupal's web root is
scaffolded to `drupal/<name>/web`, never the platform's `public/`. Platform session and login
cookies never reach Drupal.

**Proxy**: Drupal in its own Composer project (`drupal/recommended-project`) and PHP-FPM pool. The
companion module `exp_mkb_companion` (an authentication provider) verifies the platform's signed
identity, refuses replays across the pool (expirable key/value store) and links platform users to
Drupal accounts (key/value collection `exp_mkb_companion.links`, or by e-mail/name with
`EXP_MKB_LINK_BY_LOGIN`).

## kernel:add

`exponential:kernel:add drupal --kernel-version=11` plans and applies (`Add\DrupalAddSteps`):

- in-process: `composer config` for the scaffold web root, `composer require drupal/core
  drupal/core-composer-scaffold --no-scripts` (restored if it fails);
- proxy: `composer create-project drupal/recommended-project`, the companion module, the PHP-FPM
  pool and the signing key file; `--apply-system` installs the pool;
- both: `sites/default/settings.mkb.php`, included from `settings.php`, reading the database URL
  from `EXP_MKB_<NAME>_DB_URL` and the hash salt from a file under `var/multi-kernel/secrets/`.

The site itself is installed afterwards (`drush site:install`).

## Tests

```bash
vendor/bin/phpunit
# the bridge against a real Drupal 11 project on Synergy 7.4, under a web SAPI:
MKB_PROJECT=... MKB_BUNDLE=... MKB_BRIDGE=$PWD REDIRECT_STATUS=1 \
  SCRIPT_FILENAME=$PWD/tests/Integration/run-in-drupal-project.php php-cgi
```

CI checks out the bundle and the profile from their public GitHub repositories.

## Code quality

PHPStan level 8 (`phpstan.neon.dist`) and the Symfony coding standard
(`.php-cs-fixer.dist.php`), both in CI next to the tests.

## License

GPL-2.0-or-later. See `LICENSE`.
