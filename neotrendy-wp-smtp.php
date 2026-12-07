<?php
/**
 * Plugin Name:       Neotrendy WP SMTP
 * Plugin URI:        https://github.com/neotrendy/neotrendy-wp-smtp
 * Description:       Sends WordPress email through SMTP configured with constants in wp-config.php. No settings screen, no password in the database.
 * Version:           0.4.1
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

/** @noinspection PhpDefineCanBeReplacedWithConstInspection */
define( 'NEOTRENDY_SMTP_VERSION', '0.4.1' );

/**
 * Returns the constant NEOTRENDY_SMTP_<name>, or the default when it is not defined.
 *
 * @param string $name Name without the NEOTRENDY_SMTP_ prefix.
 * @param mixed $fallback Default value.
 *
 * @return mixed
 */
function neotrendy_smtp( string $name, mixed $fallback = '' ): mixed {
	return defined( 'NEOTRENDY_SMTP_' . $name ) ? constant( 'NEOTRENDY_SMTP_' . $name ) : $fallback;
}

/**
 * Whether the plugin was loaded as a must-use plugin (before muplugins_loaded), remembered from
 * the first call, which is made while the plugin file loads.
 *
 * @return bool
 */
function neotrendy_smtp_is_mu_plugin(): bool {
	static $is_mu = null;
	$is_mu ??= ! did_action( 'muplugins_loaded' );

	return $is_mu;
}

neotrendy_smtp_is_mu_plugin();

/**
 * File name of the must-use loader that loaded the plugin from a subfolder (for example
 * neotrendy-wp-smtp-loader.php after a Composer installation), or '' when WordPress loaded the
 * plugin file itself. Remembered from the first call, which is made while the plugin file loads.
 *
 * @return string
 */
function neotrendy_smtp_loader(): string {
	static $loader = null;

	if ( null === $loader ) {
		// Frame 1 is the requirement of this file; its "file" is the file that required it.
		$caller = neotrendy_smtp_is_mu_plugin() ? debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 2 )[1]['file'] ?? '' : ''; // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace
		$loader = '' !== $caller && realpath( dirname( $caller ) ) === realpath( WPMU_PLUGIN_DIR ) ? basename( $caller ) : '';
	}

	return $loader;
}

neotrendy_smtp_loader();

// --- Admin: Site Health (also in cron, the weekly scheduled check) and the plugin list --------

if ( is_admin() || wp_doing_cron() ) {
	add_filter( 'site_status_tests', 'neotrendy_smtp_site_status_tests' );
	add_filter( 'debug_information', 'neotrendy_smtp_debug_information' );

	// WordPress lists only the loader; show this plugin's header instead.
	if ( '' !== neotrendy_smtp_loader() ) {
		add_filter( 'plugins_list', 'neotrendy_smtp_plugins_list' );
		add_filter( 'debug_information', 'neotrendy_smtp_debug_mu_plugin' );
	}
}

/**
 * Header data of this plugin file (name, version, author, plugin URI, description).
 *
 * @return array
 */
function neotrendy_smtp_plugin_data(): array {
	if ( ! function_exists( 'get_plugin_data' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}

	return get_plugin_data( __FILE__, false, false );
}

/**
 * Plugins > Must-Use: replaces the loader's header with this plugin's header.
 *
 * Parameter and return are not typed on purpose: a non-array from another filter must not
 * cause a fatal error in the plugin list.
 *
 * @param array $plugins Plugins by list table context.
 *
 * @return array
 * @noinspection PhpMissingReturnTypeInspection
 * @noinspection PhpMissingParamTypeInspection
 */
function neotrendy_smtp_plugins_list( $plugins ) {
	$loader = neotrendy_smtp_loader();

	if ( isset( $plugins['mustuse'][ $loader ] ) ) {
		$data                = neotrendy_smtp_plugin_data();
		$data['Description'] .= ' ' . sprintf(
			/* translators: %s: file name of the loader */
			__( 'Loaded by %s.', 'neotrendy-wp-smtp' ),
			$loader
		);

		$plugins['mustuse'][ $loader ] = $data;
	}

	return $plugins;
}

/**
 * Site Health > Info > Must Use Plugins: replaces the loader with this plugin's name, version and
 * author, keeping its position in the list.
 *
 * Parameter and return are not typed on purpose: a non-array from another filter must not
 * cause a fatal error in Site Health.
 *
 * @param array $info Site Health debug information.
 *
 * @return array
 * @noinspection PhpMissingReturnTypeInspection
 * @noinspection PhpMissingParamTypeInspection
 */
function neotrendy_smtp_debug_mu_plugin( $info ) {
	if ( ! isset( $info['wp-mu-plugins']['fields'] ) || ! is_array( $info['wp-mu-plugins']['fields'] ) ) {
		return $info;
	}

	$data   = neotrendy_smtp_plugin_data();
	$loader = sanitize_text_field( get_plugin_data( WPMU_PLUGIN_DIR . '/' . neotrendy_smtp_loader(), false, false )['Name'] );
	$fields = array();

	foreach ( $info['wp-mu-plugins']['fields'] as $key => $field ) {
		if ( $key === $loader ) {
			$key   = sanitize_text_field( $data['Name'] );
			$field = array(
				'label' => $data['Name'],
				/* translators: 1: Plugin version number. 2: Plugin author name. */
				'value' => sprintf( __( 'Version %1$s by %2$s' ), $data['Version'], $data['Author'] ), // phpcs:ignore WordPress.WP.I18n.MissingArgDomain -- Same text and translation as WordPress core.
				'debug' => sprintf( 'version: %s, author: %s', $data['Version'], $data['Author'] ),
			);
		}

		$fields[ $key ] = $field;
	}

	$info['wp-mu-plugins']['fields'] = $fields;

	return $info;
}

/**
 * Registers the Site Health tests. Both are direct tests without network requests.
 *
 * Parameter and return are not typed on purpose: a non-array from another filter must not
 * cause a fatal error in Site Health.
 *
 * @param array $tests Site Health tests.
 *
 * @return array
 * @noinspection PhpMissingReturnTypeInspection
 * @noinspection PhpMissingParamTypeInspection
 */
function neotrendy_smtp_site_status_tests( $tests ) {
	$tests['direct']['neotrendy_smtp_config']   = array(
		'label' => __( 'Neotrendy WP SMTP configuration', 'neotrendy-wp-smtp' ),
		'test'  => 'neotrendy_smtp_test_config',
	);
	$tests['direct']['neotrendy_smtp_redirect'] = array(
		'label' => __( 'Neotrendy WP SMTP redirection', 'neotrendy-wp-smtp' ),
		'test'  => 'neotrendy_smtp_test_redirect',
	);

	return $tests;
}

/**
 * Builds a Site Health test result.
 *
 * @param string $test Test name without the neotrendy_smtp_ prefix.
 * @param array $result Status ('good', 'recommended' or 'critical'), label, plain text description.
 *
 * @return array
 */
function neotrendy_smtp_result( string $test, array $result ): array {
	[ $status, $label, $description ] = $result;

	return array(
		'test'        => 'neotrendy_smtp_' . $test,
		'status'      => $status,
		'label'       => $label,
		'badge'       => array(
			'label' => __( 'Email', 'neotrendy-wp-smtp' ),
			'color' => 'blue',
		),
		'description' => '<p>' . esc_html( $description ) . '</p>',
		'actions'     => '',
	);
}

/**
 * Site Health test: SMTP is configured and the connection is encrypted.
 *
 * @return array
 * @noinspection PhpUnused
 */
function neotrendy_smtp_test_config(): array {
	$host  = strtolower( (string) neotrendy_smtp( 'HOST' ) );
	$local = in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) || str_ends_with( $host, '.localhost' );

	return neotrendy_smtp_result(
		'config',
		match ( true ) {
			'' === $host => array(
				'recommended',
				__( 'Email is not sent through SMTP', 'neotrendy-wp-smtp' ),
				__( 'Neotrendy WP SMTP is installed, but NEOTRENDY_SMTP_HOST is not set in wp-config.php, so WordPress sends email with PHP mail().', 'neotrendy-wp-smtp' ),
			),
			'' === (string) neotrendy_smtp( 'SECURE', 'tls' ) && ! $local => array(
				'recommended',
				__( 'The SMTP connection is not encrypted', 'neotrendy-wp-smtp' ),
				__( 'NEOTRENDY_SMTP_SECURE is empty, so the password and email are sent to the SMTP server unencrypted. Use \'tls\' with port 587 or \'ssl\' with port 465.', 'neotrendy-wp-smtp' ),
			),
			default => array(
				'good',
				__( 'Email is sent through SMTP', 'neotrendy-wp-smtp' ),
				__( 'Neotrendy WP SMTP sends all email from wp_mail() through the SMTP server set in wp-config.php.', 'neotrendy-wp-smtp' ),
			),
		}
	);
}

/**
 * Site Health test: redirection matches the environment type. Staging and development sites
 * should redirect email, production sites should not.
 *
 * @return array
 * @noinspection PhpUnused
 */
function neotrendy_smtp_test_redirect(): array {
	$environment = wp_get_environment_type();
	$redirect    = (string) neotrendy_smtp( 'REDIRECT_TO' );
	$active      = '' !== (string) neotrendy_smtp( 'HOST' );
	$redirected  = $active && '' !== $redirect;
	$production  = 'production' === $environment;

	return neotrendy_smtp_result(
		'redirect',
		match ( true ) {
			$redirected && ! is_email( $redirect ) => array(
				'critical',
				__( 'All email is blocked', 'neotrendy-wp-smtp' ),
				/* translators: %s: the value of NEOTRENDY_SMTP_REDIRECT_TO */
				sprintf( __( 'NEOTRENDY_SMTP_REDIRECT_TO (%s) is not a valid email address, so no email is sent.', 'neotrendy-wp-smtp' ), $redirect ),
			),
			$redirected && $production => array(
				'critical',
				__( 'Email on the production site is redirected', 'neotrendy-wp-smtp' ),
				/* translators: %s: email address */
				sprintf( __( 'All email goes to %s only, so customers and users do not receive any email. Remove NEOTRENDY_SMTP_REDIRECT_TO from wp-config.php, or set WP_ENVIRONMENT_TYPE if this is not a production site.', 'neotrendy-wp-smtp' ), $redirect ),
			),
			$production => array(
				'good',
				__( 'Email is not redirected', 'neotrendy-wp-smtp' ),
				__( 'This is a production site and email goes to its real recipients.', 'neotrendy-wp-smtp' ),
			),
			$redirected => array(
				'good',
				__( 'Email is redirected', 'neotrendy-wp-smtp' ),
				/* translators: 1: environment type, 2: email address */
				sprintf( __( 'This is a %1$s site and all email goes to %2$s only.', 'neotrendy-wp-smtp' ), $environment, $redirect ),
			),
			default => array(
				'staging' === $environment ? 'critical' : 'recommended',
				/* translators: %s: environment type */
				sprintf( __( 'Email from this %s site is not redirected', 'neotrendy-wp-smtp' ), $environment ),
				( $active ? '' : __( 'Redirection requires NEOTRENDY_SMTP_HOST. ', 'neotrendy-wp-smtp' ) )
				. __( 'Email goes to its real recipients, so a copy of the production database can email real customers. Set NEOTRENDY_SMTP_REDIRECT_TO in wp-config.php of this site.', 'neotrendy-wp-smtp' ),
			),
		}
	);
}

/**
 * Adds the Neotrendy WP SMTP section to Site Health > Info. The password is never shown; the
 * host and username are marked private, so they are left out when the report is copied.
 *
 * Parameter and return are not typed on purpose: a non-array from another filter must not
 * cause a fatal error in Site Health.
 *
 * @param array $info Site Health debug information.
 *
 * @return array
 * @noinspection PhpMissingReturnTypeInspection
 * @noinspection PhpMissingParamTypeInspection
 */
function neotrendy_smtp_debug_information( $info ) {
	$or_not_set = fn( string $value ): string => '' !== $value ? $value : __( 'Not set', 'neotrendy-wp-smtp' );
	$host       = (string) neotrendy_smtp( 'HOST' );
	$user       = (string) neotrendy_smtp( 'USER' );
	$secure     = (string) neotrendy_smtp( 'SECURE', 'tls' );
	$is_mu      = neotrendy_smtp_is_mu_plugin();

	// Key => label, value, value for the copied report (null = the value), private.
	$fields = array(
		'version'     => array( __( 'Version', 'neotrendy-wp-smtp' ), NEOTRENDY_SMTP_VERSION ),
		'loaded_as'   => array(
			__( 'Loaded as', 'neotrendy-wp-smtp' ),
			$is_mu ? __( 'Must-use plugin', 'neotrendy-wp-smtp' ) : __( 'Plugin', 'neotrendy-wp-smtp' ),
			$is_mu ? 'mu-plugin' : 'plugin',
		),
		'active'      => array(
			__( 'Sends through SMTP', 'neotrendy-wp-smtp' ),
			'' !== $host ? __( 'Yes', 'neotrendy-wp-smtp' ) : __( 'No, NEOTRENDY_SMTP_HOST is not set (PHP mail() is used)', 'neotrendy-wp-smtp' ),
			'' !== $host ? 'yes' : 'no',
		),
		'host'        => array( __( 'SMTP server', 'neotrendy-wp-smtp' ), $or_not_set( $host ), null, true ),
		'port'        => array( __( 'Port', 'neotrendy-wp-smtp' ), (int) neotrendy_smtp( 'PORT', 587 ) ),
		'secure'      => array(
			__( 'Encryption', 'neotrendy-wp-smtp' ),
			'' !== $secure ? $secure : __( 'None', 'neotrendy-wp-smtp' )
		),
		'auth'        => array(
			__( 'Authentication', 'neotrendy-wp-smtp' ),
			'' !== $user ? __( 'Yes', 'neotrendy-wp-smtp' ) : __( 'No', 'neotrendy-wp-smtp' ),
			'' !== $user ? 'yes' : 'no',
		),
		'user'        => array( __( 'Username', 'neotrendy-wp-smtp' ), $or_not_set( $user ), null, true ),
		'from_email'  => array(
			__( 'From address', 'neotrendy-wp-smtp' ),
			$or_not_set( (string) neotrendy_smtp( 'FROM_EMAIL' ) )
		),
		'from_name'   => array(
			__( 'From name', 'neotrendy-wp-smtp' ),
			$or_not_set( (string) neotrendy_smtp( 'FROM_NAME' ) )
		),
		'redirect_to' => array(
			__( 'Redirect all email to', 'neotrendy-wp-smtp' ),
			$or_not_set( (string) neotrendy_smtp( 'REDIRECT_TO' ) )
		),
		'environment' => array( __( 'Environment type', 'neotrendy-wp-smtp' ), wp_get_environment_type() ),
	);

	foreach ( $fields as $key => $field ) {
		$fields[ $key ] = array_filter(
			array(
				'label'   => $field[0],
				'value'   => $field[1],
				'debug'   => $field[2] ?? null,
				'private' => $field[3] ?? null,
			),
			fn( $item ) => null !== $item
		);
	}

	$info['neotrendy-wp-smtp'] = array(
		'label'  => 'Neotrendy WP SMTP',
		'fields' => $fields,
	);

	return $info;
}

// --- Sending ------------------------------------------------------------------------------

// Without a host, WordPress keeps sending email with PHP mail().
if ( '' === (string) neotrendy_smtp( 'HOST' ) ) {
	return;
}

/**
 * Configures SMTP, the From address and the envelope sender, and applies
 * NEOTRENDY_SMTP_REDIRECT_TO.
 *
 * @param \PHPMailer\PHPMailer\PHPMailer $phpmailer PHPMailer instance used by wp_mail().
 *
 * @throws \PHPMailer\PHPMailer\Exception
 */
function neotrendy_smtp_phpmailer_init( \PHPMailer\PHPMailer\PHPMailer $phpmailer ): void {
	// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- PHPMailer properties.
	$phpmailer->isSMTP();
	$phpmailer->Host       = (string) neotrendy_smtp( 'HOST' );
	$phpmailer->Port       = (int) neotrendy_smtp( 'PORT', 587 );
	$phpmailer->SMTPSecure = (string) neotrendy_smtp( 'SECURE', 'tls' );
	$phpmailer->Username   = (string) neotrendy_smtp( 'USER' );
	$phpmailer->Password   = (string) neotrendy_smtp( 'PASS' );
	$phpmailer->SMTPAuth   = '' !== $phpmailer->Username;
	$phpmailer->Timeout    = 10;

	$from_email = (string) neotrendy_smtp( 'FROM_EMAIL' );
	$from_name  = (string) neotrendy_smtp( 'FROM_NAME' );

	if ( '' !== $from_email ) {
		$phpmailer->From = $from_email;
	}

	if ( '' !== $from_name ) {
		$phpmailer->FromName = $from_name;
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
function neotrendy_smtp_log_failure( WP_Error $error ): void {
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
