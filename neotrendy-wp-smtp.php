<?php
/**
 * Plugin Name:       Neotrendy WP SMTP
 * Plugin URI:        https://github.com/neotrendy/neotrendy-wp-smtp
 * Description:       Sends WordPress email through SMTP configured with constants in wp-config.php. No settings screen, no password in the database.
 * Version:           0.2.0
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
if ( defined( 'NEOTRENDY_SMTP_VERSION' ) ) {
	return;
}

define( 'NEOTRENDY_SMTP_VERSION', '0.2.0' );

// Without a host, WordPress keeps sending email with PHP mail().
if ( ! defined( 'NEOTRENDY_SMTP_HOST' ) || '' === (string) NEOTRENDY_SMTP_HOST ) {
	return;
}

/**
 * Returns the constant NEOTRENDY_SMTP_<name>, or the default when it is not defined.
 *
 * @param string $name     Name without the NEOTRENDY_SMTP_ prefix.
 * @param mixed  $fallback Default value.
 * @return mixed
 */
function neotrendy_smtp( string $name, $fallback = '' ) {
	return defined( 'NEOTRENDY_SMTP_' . $name ) ? constant( 'NEOTRENDY_SMTP_' . $name ) : $fallback;
}

/**
 * Configures SMTP, the From address and the envelope sender, and applies
 * NEOTRENDY_SMTP_REDIRECT_TO.
 *
 * @param PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance used by wp_mail().
 * @throws \PHPMailer\PHPMailer\Exception
 */
function neotrendy_smtp_phpmailer_init( $phpmailer ): void {
	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer properties.
	$phpmailer->isSMTP();
	$phpmailer->Host       = (string) NEOTRENDY_SMTP_HOST;
	$phpmailer->Port       = (int) neotrendy_smtp( 'PORT', 587 );
	$phpmailer->SMTPSecure = (string) neotrendy_smtp( 'SECURE', 'tls' );
	$phpmailer->Username   = (string) neotrendy_smtp( 'USER' );
	$phpmailer->Password   = (string) neotrendy_smtp( 'PASS' );
	$phpmailer->SMTPAuth   = '' !== $phpmailer->Username;
	$phpmailer->Timeout    = 10;

	if ( '' !== neotrendy_smtp( 'FROM_EMAIL' ) ) {
		$phpmailer->From = (string) NEOTRENDY_SMTP_FROM_EMAIL;
	}

	if ( '' !== neotrendy_smtp( 'FROM_NAME' ) ) {
		$phpmailer->FromName = (string) NEOTRENDY_SMTP_FROM_NAME;
	}

	$phpmailer->Sender = $phpmailer->From;

	$redirect = (string) neotrendy_smtp( 'REDIRECT_TO' );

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
add_action( 'phpmailer_init', 'neotrendy_smtp_phpmailer_init', 999 );

/**
 * Logs failed emails to the PHP error log: recipients, subject and error only.
 *
 * @param WP_Error $error Error from wp_mail().
 */
function neotrendy_smtp_log_failure( $error ): void {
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
add_action( 'wp_mail_failed', 'neotrendy_smtp_log_failure' );
