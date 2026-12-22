# Exponential Platform Drupal bridge

Drupal inside Exponential Platform: Drupal 11 and 12, in-process on DXP 5.x or proxied with its own PHP-FPM pool on every line from 2.5 to 6.x. Signed sign-in module, drush through exponential:kernel:run, cache tags and invalidation shared with the platform, backup-first kernel:remove.

<!-- mkb-paths:start -->
## Which path are you on?

| You have today | You want | Your path |
|---|---|---|
| A running site (WordPress, Drupal, Joomla, Laravel, CodeIgniter, a Symfony app, Plone, a Python or Ruby app, any HTTP app, or an older Exponential site) | Exponential Platform in front of it now, its content in Exponential step by step, and in the end (optionally) pure Exponential without the MKB | **[Path A: migrate an existing site](#path-a-migrate-an-existing-site)** |
| Nothing yet (a new project) | A new Exponential Platform site with the MKB and one or more foreign kernels from day one | **[Path B: new site installation](#path-b-new-site-installation-into-the-mkb)** |
| An existing Exponential Platform project | Add a foreign kernel to it | Path B, from step 2 |

Path A has three stages; you may stop at any of them and stay there as long as you like:

```
Stage A1  run the existing site unchanged behind Exponential Platform (MKB bridge + profile)
   |          rollback: exponential:kernel:remove <name> --yes  (keeps every file and table)
Stage A2  import its content into Exponential in repeatable stages (SQLi Import: dry run, run, report, retry, undo)
   |          rollback per stage: ext:sqliimport:undo <run> ; route back with exponential:kernel:route:add
Stage A3  pure Exponential: remove the instance, the bridge and (optionally) the bundle; MKB no longer required
```

Full guides: [migrating an existing site](https://github.com/se7enxweb/exponential/blob/main/doc/eng-us/guides/platform-multi-kernel/migrating-an-existing-site.md) and [new site installation](https://github.com/se7enxweb/exponential/blob/main/doc/eng-us/guides/platform-multi-kernel/new-site-installation.md) (all pages: [kernel guide folder](https://github.com/se7enxweb/exponential/tree/main/doc/eng-us/guides/platform-multi-kernel), [doc.exponential.earth](https://doc.exponential.earth/platform/multi-kernel-bridge)).

This branch is for **DXP 2.5**: require `~1.0.0.0`.

## Path A: migrate an existing site

Mode for Drupal: Drupal 11 in-process on 5.x inside the session switch, otherwise proxied; Drupal 12 needs PHP 8.5 and is proxied.

### Stage A1: run the existing Drupal site unchanged behind Exponential Platform

Before you start (manual): back up the site's files and database; note its address (PHP-FPM socket or HTTP address) and its document root.

```bash
composer require se7enxweb/exponential-platform-multi-kernel-bundle:~1.0.0.0
bin/mkb-install register --dry-run
bin/mkb-install register
bin/mkb-install config
composer require se7enxweb/exponential-platform-drupal-bridge:~1.0.0.0   # also pulls its profile
bin/mkb-install register 'Exponential\MultiKernel\Drupal\ExponentialDrupalBridgeBundle'
bin/console exponential:kernel:doctor
bin/console exponential:kernel:add drupal --kernel-version=11 --name=portal --path=/portal \
    --mode=proxy --dry-run
```

Point the proxy at the running site with `--upstream-url` and `--script-filename` when it keeps its own PHP-FPM pool. The plan lists packages, tables, routes, the pool and the environment variables to set; nothing changes. Then run the same command without `--dry-run`, with `--yes` (and `--apply-system` to install a generated PHP-FPM pool). Set the environment variables it prints, point the public host at the platform (manual), and check:

```bash
bin/console exponential:kernel:list
bin/console exponential:kernel:status
bin/console exponential:kernel:conformance portal
bin/console exponential:kernel:doctor
```

Rollback: `bin/console exponential:kernel:remove portal --yes` (registration only; files, tables and pool stay), then point DNS back (manual). Stage A1 is a supported end state.

### Stage A2: import the content into Exponential

**Precondition for Stage A2: an Exponential 6.0.15 installation with a siteaccess for the target site.** The MKB moves no content itself; content is imported by 7x SQLI Import (`se7enxweb/sqliimport` 2.0.8), whose commands run inside that installation's root against a siteaccess (`-s <siteaccess>`). In a platform project that is the bundled Exponential 6 kernel (`ezpublish_legacy/`, `se7enxweb/exponential:dev-main`, the 6.0.15 line) sharing the platform's database, with `expqueue` and `expui` active. Exponential Platform DXP ships no Exponential 6 kernel: use Exponential Platform Legacy (2.5, 3.3, 4.6, 5.0) or Nexus 1.2.0.x or earlier, or a plain Exponential 6.0.15 install on the same database. Expose the siteaccess first, then install the import tables (`./console ext:expqueue:install-schema`, `./console ext:sqliimport:install-schema`) and the `expqueue` cron line; the nine set-up steps are in the [migration guide](https://github.com/se7enxweb/exponential/blob/main/doc/eng-us/guides/platform-multi-kernel/migrating-an-existing-site.md).

Per section (news, blog, products ...), from the Exponential 6 root:

1. Create the import in the administration (Imports, Catalogue, New import) with the source `drupal`: the Drupal site over JSON:API (`/jsonapi/node/<type>`), with includes, filters and paging. Map it to a content class and parent node, with a key / remote ID pattern such as `drupal-{id}` so re-runs update instead of duplicating. *(Manual: imports are defined in the admin editor.)*
2. Dry run, then run, then check:
   ```bash
   ./console ext:sqliimport:run <import> --dry-run --wait -s admin
   ./console ext:sqliimport:run <import> --wait -s admin
   ./console ext:sqliimport:status <run> -s admin
   ./console ext:sqliimport:report <run> --outcome=failed --output=var/import/run-<run>-failed.csv -s admin
   ./console ext:sqliimport:retry <run> --wait -s admin
   ```
3. Re-run (or schedule) the import while the old site is still edited; records are matched by key.
4. Switch that section to Exponential: `bin/console exponential:kernel:route:list`, `bin/console exponential:kernel:route:remove <route>`, then `bin/console exponential:kernel:route:match <url>`; purge with `bin/console exponential:kernel:cache:purge portal --tag=<tag>` and `php bin/php/ezcache.php --clear-id=content`. Changed URLs need redirects (manual).

Rollback of a stage: `./console ext:sqliimport:undo <run> --wait -s admin` (created objects go to the trash, updated ones get their previous version back) and `bin/console exponential:kernel:route:add <route> --upstream=portal --path=/blog`.

### Stage A3: pure Exponential, MKB no longer required

1. Last sync and freeze (manual): stop editing in the old site, run every import once more, check the reports.
2. Nothing may still route there: `bin/console exponential:kernel:route:list`; `bin/console exponential:kernel:remove portal --refuse-if-data` exits `2` while its directories or tables exist.
3. Remove the instance: `bin/console exponential:kernel:remove portal --dry-run`, then `--yes` (registration only, keeps the data) or `--purge --yes --confirm-name=portal --apply-system` (backed up first into `var/multi-kernel/backup/<time>-portal/`).
4. Remove the packages: `composer remove se7enxweb/exponential-platform-drupal-bridge`, then `composer remove se7enxweb/exponential-platform-multi-kernel-bundle` when no instance is left (`bin/mkb-install unregister` first); move the MKB configuration file aside (manual).
5. Retire the old site's virtual host, pool and database server after your own backup (manual). The imported content stays: it is ordinary Exponential content.

## Path B: new site installation into the MKB

1. Create the project: Exponential Platform Legacy (`se7enxweb/exponential-platform-legacy`, with Exponential 6 and SQLi Import) or Exponential Platform DXP (`composer create-project se7enxweb/exponential-platform-dxp-skeleton exponential_website`, no Exponential 6 kernel); install it by its README.
2. Require the bundle and this bridge and check:
   ```bash
   composer require se7enxweb/exponential-platform-multi-kernel-bundle:~1.0.0.0
   bin/mkb-install register --dry-run
   bin/mkb-install register
   bin/mkb-install config
   composer require se7enxweb/exponential-platform-drupal-bridge:~1.0.0.0   # also pulls its profile
   bin/mkb-install register 'Exponential\MultiKernel\Drupal\ExponentialDrupalBridgeBundle'
   bin/console exponential:kernel:doctor
   ```
3. Plan, then add the instance (the compatibility checker picks in-process or proxy; `--mode=proxy` forces proxy):
   ```bash
   bin/console exponential:kernel:add drupal --kernel-version=11 --path=/portal --dry-run
   bin/console exponential:kernel:add drupal --kernel-version=11 --path=/portal --yes
   ```
   Set the environment variables it prints; secrets stay references in `app/config/exponential_multi_kernel.yml`.
4. Check: `exponential:kernel:list`, `exponential:kernel:status`, `exponential:kernel:route:match <url>`, `exponential:kernel:conformance portal`, `exponential:kernel:doctor`.
5. Run the kernel's own tools and cron through the platform: `bin/console exponential:kernel:run portal -- <args>`.

Rollback: `bin/console exponential:kernel:remove portal --yes` (keeps data) or `--purge ...` (backed up first), then `composer remove se7enxweb/exponential-platform-drupal-bridge`.

Platform guide: [drupal.md](https://github.com/se7enxweb/exponential/blob/main/doc/eng-us/guides/platform-multi-kernel/drupal.md).
<!-- mkb-paths:end -->

`se7enxweb/exponential-platform-drupal-bridge` adds Drupal 10, 11 and 12 to the Exponential Platform
Multi-Kernel Bridge (MKB, `se7enxweb/exponential-platform-multi-kernel-bundle`).

> **Status:** released as `1.0.0.0` (2026-12-21; later fixes count the last position, `1.0.0.1`); the
> branch head is on Packagist as `2.x-dev`. Branch `2.x`: DXP 2.5 (Synergy 3.4, PHP 7.4+, no Flex), where Drupal is proxy-only.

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
