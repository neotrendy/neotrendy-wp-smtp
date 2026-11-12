# Neotrendy WP SMTP

Sends WordPress email through an SMTP server configured **only with constants in
`wp-config.php`**, in a single short PHP file. Built primarily as a must-use plugin, works as a
regular plugin too. No settings screen, no password in the database, no database writes.

- Requires WordPress 6.5+ and PHP 8.1+. Uses PHPMailer bundled with WordPress.
- License: GPL-2.0-or-later.
- Author: [Neotrendy s. r. o.](https://www.neotrendy.com/)

## What it does

- Sends all `wp_mail()` email through SMTP (`phpmailer_init`). Authentication is used when
  `NWPS_SMTP_USER` is set. TLS certificates are verified (PHPMailer default).
- Sets the From address and name for **all** email, including email from other plugins, and
  the envelope sender (`Return-Path`) to the From address.
- `NWPS_REDIRECT_TO` (staging, development): all email goes to this one address only, the
  original To, Cc and Bcc are listed in the `X-Original-To` header and the subject gets the
  prefix `[<environment type>]`.
- Failed emails are written to the PHP error log with recipients, subject and error only (no
  body, no password).

Without `NWPS_SMTP_HOST` the plugin does nothing and WordPress keeps using PHP `mail()`.

It is not a queue (email is sent during the request, failures are not retried) and it does not
log sent email.

## Installation

As a must-use plugin (recommended):

```bash
mkdir -p wp-content/mu-plugins
cp neotrendy-wp-smtp.php wp-content/mu-plugins/
```

Or copy the repository folder into `wp-content/plugins/neotrendy-wp-smtp/` and activate it. If
installed both ways, it is loaded only once.

## Configuration

Add to `wp-config.php`, above the line "That's all, stop editing!":

```php
define( 'NWPS_SMTP_HOST', 'smtp.example.com' );
define( 'NWPS_SMTP_PORT', 587 );
define( 'NWPS_SMTP_SECURE', 'tls' );
define( 'NWPS_SMTP_USER', 'website@example.com' );
define( 'NWPS_SMTP_PASS', 'secret' );
define( 'NWPS_FROM_EMAIL', 'website@example.com' );
define( 'NWPS_FROM_NAME', 'Example' );
```

| Constant | Default | Meaning |
| --- | --- | --- |
| `NWPS_SMTP_HOST` | – | SMTP server. **Required**, otherwise the plugin does nothing. |
| `NWPS_SMTP_PORT` | `587` | `587` with `'tls'` (STARTTLS), `465` with `'ssl'` (implicit TLS). |
| `NWPS_SMTP_SECURE` | `'tls'` | `'tls'`, `'ssl'` or `''` (no encryption, local servers only). |
| `NWPS_SMTP_USER` | `''` | User name. Empty = no authentication. |
| `NWPS_SMTP_PASS` | `''` | Password. |
| `NWPS_FROM_EMAIL` | `''` | From address and envelope sender. Empty = WordPress or plugin default. |
| `NWPS_FROM_NAME` | `''` | From name. Empty = WordPress or plugin default. |
| `NWPS_REDIRECT_TO` | `''` | Send all email to this address only. An invalid address blocks all email. |

**SPF, DKIM, DMARC:** the From domain must allow the SMTP server (SPF), the provider should sign
with DKIM for that domain, and DMARC requires one of them to align with the From domain. Sending
`From: website@example.com` through an account for another domain usually fails DMARC.

**Security:** keep `wp-config.php` out of git (or read the password with `getenv()`), and
restrict its permissions (`chmod 640` or `600`). The password is readable by all PHP code on the
site, like any other `wp-config.php` constant.

## Staging

```php
define( 'WP_ENVIRONMENT_TYPE', 'staging' );
define( 'NWPS_REDIRECT_TO', 'staging-inbox@example.com' );
```

Keep this in the staging `wp-config.php` only, so a copy of the production database cannot email
real customers. Redirection runs in `phpmailer_init`, after WordPress has parsed the To, Cc and
Bcc headers, so no header parsing is repeated in the plugin. Plugins that replace `wp_mail()` or
send email through their own API are not redirected.

## Testing

Send a test email:

```bash
wp eval 'var_dump( wp_mail( "you@example.com", "SMTP test", "It works." ) );'
```

When it prints `bool(false)`, the reason is in the PHP error log.

`tests/smoke.sh` runs end-to-end checks against a local installation with WP-CLI, `curl` and
[Mailpit](https://mailpit.axllent.org/) in Docker (image `axllent/mailpit` must be present
locally, it is never pulled; Mailpit listens on `127.0.0.1` only and requires SMTP AUTH):

```bash
SITE_URL=http://wordpress.localhost WP_PATH=/srv/wordpress.localhost tests/smoke.sh
```

It sets `NWPS_*` constants temporarily with `wp config set`, restores `wp-config.php` on exit
(verified with SHA-256) and stops Mailpit. It checks delivery, From and envelope sender,
redirection, the failure log and the lost password form over HTTP. Exit code `0` when all checks
pass, `1` otherwise. Use it on local or disposable installations only.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
