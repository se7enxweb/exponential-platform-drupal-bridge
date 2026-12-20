# Changelog

## Unreleased (2.x)

Nothing is released yet. The first release of this branch will be `2.0.0.0`; for DXP 2.5 (Synergy 3.4, PHP 7.4+, no Flex), where Drupal is proxy-only; same code as `4.x`.

- Added: In-process Drupal kernel, always inside the session switch and the state guard.
- Added: Kernel factory and step provider registered with the Multi-Kernel Bridge.
- Added: kernel:add steps for in-process Drupal 11 on 5.x (scaffold outside public/) and for
  proxied Drupal 10 and 11 (own Composer project, companion module, PHP-FPM pool, signing key file),
  and a settings include without secrets.
- Added: Companion module `exp_mkb_companion` with an authentication provider for the signed identity.
