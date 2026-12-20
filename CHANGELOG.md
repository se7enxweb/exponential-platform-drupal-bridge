# Changelog

## Unreleased (5.x)

Nothing is released yet. The first release of this branch will be `5.0.0.0`; same code as `6.x`, on Synergy 7.4 and PHP 8.3+.

- Added: In-process Drupal kernel, always inside the session switch and the state guard.
- Added: Kernel factory and step provider registered with the Multi-Kernel Bridge.
- Added: kernel:add steps for in-process Drupal 11 on 5.x (scaffold outside public/) and for
  proxied Drupal 10 and 11 (own Composer project, companion module, PHP-FPM pool, signing key file),
  and a settings include without secrets.
- Added: Companion module `exp_mkb_companion` with an authentication provider for the signed identity.
