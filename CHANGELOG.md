# Changelog

## Unreleased (2.x)

Nothing is released yet. The first release of this branch will be `2.0.0.0`; for DXP 2.5 (Synergy 3.4, PHP 7.4+, no Flex), where Drupal is proxy-only; same code as `4.x`.

- Updated: Drupal 12 supported (decision 11 widened on 2026-12-21): the core conflict moves to 13.0.
- Added: In-process Drupal kernel, always inside the session switch and the state guard.
- Added: Kernel factory and step provider registered with the Multi-Kernel Bridge.
- Added: kernel:add steps for in-process Drupal 11 on 5.x (scaffold outside public/) and for
  proxied Drupal 10 and 11 (own Composer project, companion module, PHP-FPM pool, signing key file),
  and a settings include without secrets.
- Added: Companion module `exp_mkb_companion` with an authentication provider for the signed identity.
- Updated: Requires the drupal profile package
  (`se7enxweb/exponential-platform-multi-kernel-profile-drupal`), whose version lifecycle kernel:add
  follows; it conflicts with drupal/core 12.0 and later, so an update cannot move the core past the
  versions decision 11 covers.
- Added: kernel:remove steps for the instance's own database and a companion outside the project;
  PHPStan level 8 and the coding standard in CI; install guide (docs/install.md) and upgrade notes
  (UPGRADE.md).
