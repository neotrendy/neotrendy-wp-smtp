<?php
/**
 * Plugin Name: Neotrendy WP SMTP loader
 * Plugin URI:  https://github.com/neotrendy/neotrendy-wp-smtp
 * Description: Loads Neotrendy WP SMTP installed by Composer into wp-content/mu-plugins/neotrendy-wp-smtp/.
 * Author:      Neotrendy s. r. o.
 * Author URI:  https://www.neotrendy.com/
 *
 * WordPress loads only PHP files directly in wp-content/mu-plugins/, not in subfolders, so a plugin
 * installed by Composer needs this loader. Copy it once to wp-content/mu-plugins/ of the project and
 * commit it there; updates of the plugin do not change it. In Plugins > Must-Use and in Site Health
 * the plugin shows its own name, version and author in place of this loader.
 *
 * When the plugin is missing (for example "composer install" did not run), the error is logged and,
 * if NEOTRENDY_SMTP_REDIRECT_TO is set, all email is blocked, so a staging site never emails real
 * recipients through PHP mail().
 *
 * @package NeotrendyWpSmtp
 */

defined( 'ABSPATH' ) || exit;

if ( is_file( __DIR__ . '/neotrendy-wp-smtp/neotrendy-wp-smtp.php' ) ) {
	require_once __DIR__ . '/neotrendy-wp-smtp/neotrendy-wp-smtp.php';
} else {
	error_log( 'Neotrendy WP SMTP: plugin not found in ' . __DIR__ . '/neotrendy-wp-smtp/, run "composer install".' ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log

	if ( defined( 'NEOTRENDY_SMTP_REDIRECT_TO' ) ) {
		add_filter( 'pre_wp_mail', '__return_false' );
	}
}
