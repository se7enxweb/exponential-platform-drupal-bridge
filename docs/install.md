# Installing the Drupal bridge

> **Migrating an existing site or installing a new one?** Start with [Which path are you on?](../README.md#which-path-are-you-on) in the README: Path A (an existing site: behind the MKB, then its content imported into Exponential with SQLi Import, then optionally pure Exponential) and Path B (a new site installation).

> On Packagist: each line branch has its own release series (`1.4.0.0` here, released 2026-12-21;
> later fixes count the last position). The branch head stays available as `6.x-dev`.

```bash
composer require se7enxweb/exponential-platform-multi-kernel-bundle:~1.4.0.0
composer require se7enxweb/exponential-platform-drupal-bridge:~1.4.0.0   # also its profile
bin/console exponential:kernel:doctor
```

The bridge's major follows the bundle's (one per platform line). It requires its profile package,
`se7enxweb/exponential-platform-multi-kernel-profile-drupal`, whose version lifecycle
`kernel:add` follows, and never Drupal itself: `kernel:add` installs Drupal for the site that asks.

```bash
bin/console exponential:kernel:add drupal --kernel-version=11 --name=portal --host=portal.example.com --dry-run
bin/console exponential:kernel:add drupal --kernel-version=11 --name=portal --host=portal.example.com --yes
```

The plan names the environment variables to set (database credentials, signing key file); no
secret is written into the configuration. `bin/console exponential:kernel:add --help` lists the
options; bridge settings go through `--set key=value`.

## Removing an instance

```bash
bin/console exponential:kernel:remove <name> --yes                                  # registration only
bin/console exponential:kernel:remove <name> --purge --yes --confirm-name=<name>     # data too, backed up first
```

The tables of the database `EXP_MKB_<NAME>_DB_URL` names are dumped into the backup, then dropped, never the platform's own. A web root outside the project loses `settings.mkb.php`, and the companion module once its database is purged too.
