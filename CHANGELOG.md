# Changelog

All notable changes to this project are documented in this file. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [0.5.0] - 2026-12-08

### Fixed

- Installed both as a must-use plugin and as a regular plugin, the second copy caused the fatal
  error "Cannot redeclare function neotrendy_smtp()". The plugin's code is now inside the load-once
  check, so its functions are declared only by the first copy.

### Removed

- The example loader `examples/neotrendy-wp-smtp-loader.php` and the plugin's own code that
  showed its header in place of the loader. Both are now in
  [Neotrendy WP MU Loader](https://github.com/neotrendy/neotrendy-wp-mu-loader), shared by all
  Neotrendy must-use plugins. When updating a Composer installation, install
  `neotrendy/neotrendy-wp-mu-loader`, copy its `neotrendy-wp-mu-loader.php` to
  `wp-content/mu-plugins/` and delete `wp-content/mu-plugins/neotrendy-wp-smtp-loader.php`. Unlike
  the example loader, Neotrendy WP MU Loader does not block email when this plugin is missing.

## [0.4.1] - 2026-12-07

### Changed

- When loaded by the must-use loader (Composer installation), Plugins > Must-Use and Site Health >
  Info > Must Use Plugins show the plugin's name, version, author and description in place of the
  loader.
- The example loader has Plugin URI, Author and Author URI in its header (shown when the plugin is
  missing).

## [0.4.0] - 2026-12-07

### Added

- `composer.json`: Composer package `neotrendy/neotrendy-wp-smtp` of type `wordpress-muplugin`
  (installed by `composer/installers`).
- Example loader `examples/neotrendy-wp-smtp-loader.php` for a must-use plugin installed by
  Composer into a subfolder. When the plugin is missing, it logs the error and blocks all email if
  `NEOTRENDY_SMTP_REDIRECT_TO` is set.
- README: installation with Composer, without Composer and as a regular plugin.

## [0.3.0] - 2026-12-07

### Added

- Site Health tests: SMTP configuration (host set, encryption) and redirection by environment type
  (invalid address, redirection on production, no redirection on staging or development).
- Site Health info section with the configuration; no password, server and username are private.
- Smoke tests for the Site Health tests and info; they also remove `WP_ENVIRONMENT_TYPE` from
  `wp-config.php` for the run.

## [0.2.0] - 2026-12-07

### Changed

- **Breaking:** constants renamed from `NWPS_*` to `NEOTRENDY_SMTP_*`. Rename them in
  `wp-config.php` before updating, otherwise the plugin does nothing, email goes through PHP
  `mail()` and the staging redirection is not applied:

  | 0.1.0 | 0.2.0 |
  | --- | --- |
  | `NWPS_SMTP_HOST` | `NEOTRENDY_SMTP_HOST` |
  | `NWPS_SMTP_PORT` | `NEOTRENDY_SMTP_PORT` |
  | `NWPS_SMTP_SECURE` | `NEOTRENDY_SMTP_SECURE` |
  | `NWPS_SMTP_USER` | `NEOTRENDY_SMTP_USER` |
  | `NWPS_SMTP_PASS` | `NEOTRENDY_SMTP_PASS` |
  | `NWPS_FROM_EMAIL` | `NEOTRENDY_SMTP_FROM_EMAIL` |
  | `NWPS_FROM_NAME` | `NEOTRENDY_SMTP_FROM_NAME` |
  | `NWPS_REDIRECT_TO` | `NEOTRENDY_SMTP_REDIRECT_TO` |
  | `NWPS_VERSION` | `NEOTRENDY_SMTP_VERSION` |

- Functions renamed from `nwps*` to `neotrendy_smtp*`.
- Smoke tests remove the `NEOTRENDY_SMTP_*` constants already in `wp-config.php` (including
  commented-out ones) for the run, resolve a `*.localhost` site to `127.0.0.1` and stop with a clear
  error when the site is not reachable.

## [0.1.0] - 2026-11-13

### Added

- SMTP for `wp_mail()` configured with `NWPS_SMTP_*` constants in `wp-config.php`.
- From address and name for all email (`NWPS_FROM_EMAIL`, `NWPS_FROM_NAME`); envelope sender =
  From.
- Redirection of all email for staging and development (`NWPS_REDIRECT_TO`) with the
  `X-Original-To` header and the `[<environment type>]` subject prefix.
- Failure log without body and password.
- Smoke tests with Mailpit (`tests/smoke.sh`).

[0.5.0]: https://github.com/neotrendy/neotrendy-wp-smtp/releases/tag/v0.5.0
[0.4.1]: https://github.com/neotrendy/neotrendy-wp-smtp/releases/tag/v0.4.1
[0.4.0]: https://github.com/neotrendy/neotrendy-wp-smtp/releases/tag/v0.4.0
[0.3.0]: https://github.com/neotrendy/neotrendy-wp-smtp/releases/tag/v0.3.0
[0.2.0]: https://github.com/neotrendy/neotrendy-wp-smtp/releases/tag/v0.2.0
[0.1.0]: https://github.com/neotrendy/neotrendy-wp-smtp/releases/tag/v0.1.0
