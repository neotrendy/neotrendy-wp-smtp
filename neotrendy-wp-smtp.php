<?php
/**
 * Plugin Name:       Neotrendy WP SMTP
 * Plugin URI:        https://github.com/neotrendy/neotrendy-wp-smtp
 * Description:       Sends WordPress email through SMTP configured with constants in wp-config.php. No settings screen, no password in the database.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      8.1
 * Author:            Neotrendy s. r. o.
 * Author URI:        https://www.neotrendy.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       neotrendy-wp-smtp
 * Update URI:        https://github.com/neotrendy/neotrendy-wp-smtp
 *
 * @package NeotrendyWpSmtp
 */

defined( 'ABSPATH' ) || exit;

// Load once, even if installed both as a must-use plugin and as a regular plugin.
if ( defined( 'NWPS_VERSION' ) ) {
	return;
}

define( 'NWPS_VERSION', '0.1.0' );

// Without a host, WordPress keeps sending email with PHP mail().
if ( ! defined( 'NWPS_SMTP_HOST' ) || '' === (string) NWPS_SMTP_HOST ) {
	return;
}

/**
 * Returns the constant NWPS_<name>, or the default when it is not defined.
 *
 * @param string $name     Name without the NWPS_ prefix.
 * @param mixed  $fallback Default value.
 * @return mixed
 */
function nwps( string $name, $fallback = '' ) {
	return defined( 'NWPS_' . $name ) ? constant( 'NWPS_' . $name ) : $fallback;
}

/**
 * Configures SMTP, the From address and the envelope sender, and applies NWPS_REDIRECT_TO.
 *
 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance used by wp_mail().
 * @throws \PHPMailer\PHPMailer\Exception
 */
function nwps_phpmailer_init( $phpmailer ): void {
	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer properties.
	$phpmailer->isSMTP();
	$phpmailer->Host       = (string) NWPS_SMTP_HOST;
	$phpmailer->Port       = (int) nwps( 'SMTP_PORT', 587 );
	$phpmailer->SMTPSecure = (string) nwps( 'SMTP_SECURE', 'tls' );
	$phpmailer->Username   = (string) nwps( 'SMTP_USER' );
	$phpmailer->Password   = (string) nwps( 'SMTP_PASS' );
	$phpmailer->SMTPAuth   = '' !== $phpmailer->Username;
	$phpmailer->Timeout    = 10;

	if ( '' !== nwps( 'FROM_EMAIL' ) ) {
		$phpmailer->From = (string) NWPS_FROM_EMAIL;
	}

	if ( '' !== nwps( 'FROM_NAME' ) ) {
		$phpmailer->FromName = (string) NWPS_FROM_NAME;
	}

	$phpmailer->Sender = $phpmailer->From;

	$redirect = (string) nwps( 'REDIRECT_TO' );

	if ( '' === $redirect ) {
		return;
	}

	$original = array_column( array_merge( $phpmailer->getToAddresses(), $phpmailer->getCcAddresses(), $phpmailer->getBccAddresses() ), 0 );

	// With an invalid address no recipient is left, so the email is not sent to the original recipients.
	$phpmailer->clearAllRecipients();

	if ( is_email( $redirect ) ) {
		$phpmailer->addAddress( $redirect );
		$phpmailer->addCustomHeader( 'X-Original-To', implode( ', ', $original ) );
		$phpmailer->Subject = '[' . wp_get_environment_type() . '] ' . $phpmailer->Subject;
	}
	// phpcs:enable
}
add_action( 'phpmailer_init', 'nwps_phpmailer_init', 999 );

/**
 * Logs failed emails to the PHP error log: recipients, subject and error only.
 *
 * @param WP_Error $error Error from wp_mail().
 */
function nwps_log_failure( $error ): void {
	$data = (array) $error->get_error_data();

	error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		sprintf(
			'Neotrendy WP SMTP: email not sent. To: %s; Subject: %s; Error: %s',
			implode( ', ', (array) ( $data['to'] ?? array() ) ),
			preg_replace( '/[\r\n]+/', ' ', (string) ( $data['subject'] ?? '' ) ),
			$error->get_error_message()
		)
	);
}
add_action( 'wp_mail_failed', 'nwps_log_failure' );
