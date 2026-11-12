# Changelog

All notable changes to this project are documented in this file. The format is based on
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project uses
[Semantic Versioning](https://semver.org/).

## [0.1.0] - 2026-11-13

### Added

- SMTP for `wp_mail()` configured with `NWPS_SMTP_*` constants in `wp-config.php`.
- From address and name for all email (`NWPS_FROM_EMAIL`, `NWPS_FROM_NAME`); envelope sender =
  From.
- Redirection of all email for staging and development (`NWPS_REDIRECT_TO`) with the
  `X-Original-To` header and the `[<environment type>]` subject prefix.
- Failure log without body and password.
- Smoke tests with Mailpit (`tests/smoke.sh`).

[0.1.0]: https://github.com/neotrendy/neotrendy-wp-smtp/releases/tag/v0.1.0
