# Neotrendy WP SMTP

Sends WordPress email through an SMTP server configured **only with constants in
`wp-config.php`**, in a single short PHP file. Built primarily as a must-use plugin, works as a
regular plugin too. No settings screen, no password in the database, no database writes.

- Requires WordPress 6.5+ and PHP 8.1+. Uses PHPMailer bundled with WordPress.
- License: GPL-2.0-or-later.
- Author: [Neotrendy s. r. o.](https://www.neotrendy.com/)

## What it does

- Sends all `wp_mail()` email through SMTP (`phpmailer_init`). Authentication is used when
  `NEOTRENDY_SMTP_USER` is set. TLS certificates are verified (PHPMailer default).
- Sets the From address and name for **all** email, including email from other plugins, and
  the envelope sender (`Return-Path`) to the From address.
- `NEOTRENDY_SMTP_REDIRECT_TO` (staging, development): all email goes to this one address only,
  the original To, Cc and Bcc are listed in the `X-Original-To` header and the subject gets the
  prefix `[<environment type>]`.
- Failed emails are written to the PHP error log with recipients, subject and error only (no
  body, no password).
- Site Health shows the configuration and warns about missing or wrong redirection (see
  [Site Health](#site-health)).

Without `NEOTRENDY_SMTP_HOST` the plugin sends nothing through SMTP and WordPress keeps using PHP
`mail()`; Site Health still reports it.

It is not a queue (email is sent during the request, failures are not retried) and it does not
log sent email.

## Installation

Built as a must-use plugin (recommended): it is always active and cannot be deactivated in the
admin, so the staging redirection cannot be turned off by mistake. WordPress does not update
must-use plugins; update it with Composer or by downloading a newer version.

### With Composer

In the project root (where `wp-content/` is):

1. If the project has no `composer.json`, create an empty one:

   ```bash
   echo '{}' > composer.json
   ```

2. Install must-use plugins into `wp-content/mu-plugins/` with
   [composer/installers](https://github.com/composer/installers):

   ```bash
   composer config allow-plugins.composer/installers true
   composer config extra.installer-paths --json '{"wp-content/mu-plugins/{$name}/": ["type:wordpress-muplugin"]}'
   ```

3. Install the plugin:

   ```bash
   composer require neotrendy/neotrendy-wp-smtp:^0.4
   ```

4. Copy the loader (WordPress loads only files directly in `wp-content/mu-plugins/`) and ignore
   the installed plugin folder in git:

   ```bash
   cp wp-content/mu-plugins/neotrendy-wp-smtp/examples/neotrendy-wp-smtp-loader.php wp-content/mu-plugins/
   echo '/wp-content/mu-plugins/neotrendy-wp-smtp/' >> .gitignore
   ```

5. Commit `composer.json`, `composer.lock`, the loader and `.gitignore`. On deployment run
   `composer install --no-dev`.

When the plugin folder is missing, the loader logs the error and, if `NEOTRENDY_SMTP_REDIRECT_TO`
is set, blocks all email.

#### Update:

```bash
composer update neotrendy/neotrendy-wp-smtp
```

Commit `composer.lock` and deploy. `^0.4` allows `0.4.x` only; before 1.0 a new minor version may
contain breaking changes, so change the constraint after reading the changelog.

### Without Composer

Download the single file from a release tag into `wp-content/mu-plugins/`:

```bash
curl -fsSL --create-dirs -o wp-content/mu-plugins/neotrendy-wp-smtp.php https://raw.githubusercontent.com/neotrendy/neotrendy-wp-smtp/v0.4.0/neotrendy-wp-smtp.php
```

Update: run it again with the new tag. Check the installed version with
`wp eval 'echo NEOTRENDY_SMTP_VERSION;'`.

### As a regular plugin

Copy the repository folder into `wp-content/plugins/neotrendy-wp-smtp/` and activate it. If
installed both as a must-use plugin and as a regular plugin, it is loaded only once.

## Configuration

Add to `wp-config.php`, above the line "That's all, stop editing!":

```php
/**
 * Neotrendy WP SMTP email settings.
 */
define( 'NEOTRENDY_SMTP_HOST', 'smtp.example.com' );
define( 'NEOTRENDY_SMTP_PORT', 587 );
define( 'NEOTRENDY_SMTP_SECURE', 'tls' );
define( 'NEOTRENDY_SMTP_USER', 'website@example.com' );
define( 'NEOTRENDY_SMTP_PASS', 'secret' );
define( 'NEOTRENDY_SMTP_FROM_EMAIL', 'website@example.com' );
define( 'NEOTRENDY_SMTP_FROM_NAME', 'Example' );
```

| Constant                     | Default | Meaning                                                                   |
|------------------------------|---------|---------------------------------------------------------------------------|
| `NEOTRENDY_SMTP_HOST`        | –       | SMTP server. **Required**, otherwise the plugin does nothing.             |
| `NEOTRENDY_SMTP_PORT`        | `587`   | `587` with `'tls'` (STARTTLS), `465` with `'ssl'` (implicit TLS).         |
| `NEOTRENDY_SMTP_SECURE`      | `'tls'` | `'tls'`, `'ssl'` or `''` (no encryption, local servers only).             |
| `NEOTRENDY_SMTP_USER`        | `''`    | Username. Empty = no authentication.                                      |
| `NEOTRENDY_SMTP_PASS`        | `''`    | Password.                                                                 |
| `NEOTRENDY_SMTP_FROM_EMAIL`  | `''`    | From address and envelope sender. Empty = WordPress or plugin default.    |
| `NEOTRENDY_SMTP_FROM_NAME`   | `''`    | From name. Empty = WordPress or plugin default.                           |
| `NEOTRENDY_SMTP_REDIRECT_TO` | `''`    | Send all email to this address only. An invalid address blocks all email. |

**SPF, DKIM, DMARC:** the From domain must allow the SMTP server (SPF), the provider should sign
with DKIM for that domain, and DMARC requires one of them to align with the From domain. Sending
`From: website@example.com` through an account for another domain usually fails DMARC.

**Security:** keep `wp-config.php` out of git (or read the password with `getenv()`), and
restrict its permissions (`chmod 640` or `600`). The password is readable by all PHP code on the
site, like any other `wp-config.php` constant.

## Staging

```php
define( 'WP_ENVIRONMENT_TYPE', 'staging' );
define( 'NEOTRENDY_SMTP_REDIRECT_TO', 'staging-inbox@example.com' );
```

Keep this in the staging `wp-config.php` only, so a copy of the production database cannot email
real customers. Redirection runs in `phpmailer_init`, after WordPress has parsed the To, Cc and
Bcc headers, so no header parsing is repeated in the plugin. Plugins that replace `wp_mail()` or
send email through their own API are not redirected.

## Site Health

*Tools → Site Health* gets two tests (status tab) and a "Neotrendy WP SMTP" section (info tab).
They are registered only in the admin and in cron (the weekly scheduled check), read constants only
and make no network requests, so they do not slow down the site.

| Test          | Result                                                                                                                                                                                                                 |
|---------------|------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------|
| Configuration | Good: email goes through SMTP. Recommended: `NEOTRENDY_SMTP_HOST` is not set, or `NEOTRENDY_SMTP_SECURE` is `''` with a server that is not local.                                                                      |
| Redirection   | Critical: invalid `NEOTRENDY_SMTP_REDIRECT_TO` (all email blocked), redirection on a production site, or no redirection on a staging site. Recommended: no redirection on a development or local site. Good otherwise. |

The environment type comes from `WP_ENVIRONMENT_TYPE` (default `production`). The info section shows
the version, how the plugin is loaded (must-use plugin or plugin), server, port, encryption,
authentication, From, redirection and environment type. The password is never shown; the server and
username are private, so "Copy site info to clipboard" leaves them out.

## Testing

Send a test email:

```bash
wp eval 'var_dump( wp_mail( "you@example.com", "SMTP test", "It works." ) );'
```

When it prints `bool(false)`, the reason is in the PHP error log. WP-CLI runs PHP CLI with its own
`php.ini`, where `error_log` is usually not set, so the message is printed in the terminal (stderr)
above `bool(false)`, not in the web server log. Email sent from a web request (a form, lost
password) is logged in the web server's PHP error log, or in `wp-content/debug.log` with
`WP_DEBUG` and `WP_DEBUG_LOG`.

`tests/smoke.sh` runs end-to-end checks against a local installation with WP-CLI, `curl` and
[Mailpit](https://mailpit.axllent.org/) in Docker (image `axllent/mailpit` must be present
locally, it is never pulled; Mailpit listens on `127.0.0.1` only and requires SMTP AUTH):

```bash
SITE_URL=http://wordpress.localhost WP_PATH=/srv/wordpress.localhost tests/smoke.sh
```

It removes the `NEOTRENDY_SMTP_*` and `WP_ENVIRONMENT_TYPE` constants already in `wp-config.php`,
sets them temporarily with `wp config set`, restores `wp-config.php` on exit (verified with SHA-256)
and stops Mailpit. It checks delivery, From and envelope sender, redirection, the failure log, the
Site Health tests and info and the lost password form over HTTP. Exit code `0` when all checks
pass, `1` otherwise. Use it on local or disposable installations only.

The site must be reachable from the shell where the test runs. A `*.localhost` `SITE_URL` is
resolved to `127.0.0.1` by the script, because older curl versions do not resolve it without a
hosts entry (for example in WSL, where browsers in Windows resolve it but Linux tools do not). For
other host names, add a hosts entry; in WSL add it to the Windows hosts file (`C:\Windows\System32\drivers\etc\hosts`),
which WSL copies to `/etc/hosts` on start.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
