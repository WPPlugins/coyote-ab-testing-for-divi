<?php
/**
 * Shared helpers: settings, Divi detection, activation.
 *
 * @package CoyoteABTestingForDivi
 */

defined( 'ABSPATH' ) || exit;

/**
 * Default settings.
 */
function cabt_defaults() {
	return array(
		// "none": count everyone (relies on the UK statistics exception, for example).
		// "consent_api": only visitors who allowed statistics through the WP Consent API.
		'consent'     => 'none',
		'cookie_days' => 90,
		'min_views'   => 200,  // Per version, before any winner is named.
		'min_goals'   => 10,   // Per version, before any winner is named.
		'confidence'  => 95,   // Chance to beat the original needed to call a winner, in %.
	);
}

function cabt_settings() {
	$saved = get_option( CABT_OPTION, array() );
	return wp_parse_args( is_array( $saved ) ? $saved : array(), cabt_defaults() );
}

function cabt_get( $key ) {
	$settings = cabt_settings();
	return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
}

/**
 * Most versions a test may have, the original included. Two in the free
 * plugin; an add-on can raise it.
 */
function cabt_max_variants() {
	return max( 2, min( 5, (int) apply_filters( 'cabt_max_variants', 2 ) ) );
}

/**
 * The letters used for versions: a is always the original.
 *
 * @param int $count How many versions.
 * @return string[]
 */
function cabt_letters( $count ) {
	return array_slice( array( 'a', 'b', 'c', 'd', 'e' ), 0, max( 2, min( 5, (int) $count ) ) );
}

/**
 * True when the Divi Visual Builder, Theme Builder or a preview is loading.
 */
function cabt_is_builder() {
	foreach ( array( 'et_fb', 'et_pb_preview', 'et_tb', 'et_bfb' ) as $param ) {
		if ( isset( $_GET[ $param ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only checks whether the Divi builder is loading.
			return true;
		}
	}
	return function_exists( 'is_customize_preview' ) && is_customize_preview();
}

/**
 * Logged-in editors always see the original and are never counted, so your own
 * visits don't skew results. Use a preview link to see other versions.
 */
function cabt_is_editor() {
	return is_user_logged_in() && current_user_can( 'edit_posts' );
}

function cabt_is_divi() {
	return 'Divi' === wp_get_theme()->get_template() || defined( 'ET_BUILDER_VERSION' );
}

function cabt_table() {
	global $wpdb;
	return $wpdb->prefix . 'cabt_stats';
}

/**
 * Creates or updates the results table.
 */
function cabt_install_table() {
	global $wpdb;
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	$table   = cabt_table();
	$charset = $wpdb->get_charset_collate();
	dbDelta(
		"CREATE TABLE {$table} (
			test_id varchar(32) NOT NULL,
			variant char(1) NOT NULL,
			day date NOT NULL,
			views int(10) unsigned NOT NULL DEFAULT 0,
			goals int(10) unsigned NOT NULL DEFAULT 0,
			revenue decimal(14,2) NOT NULL DEFAULT 0,
			PRIMARY KEY  (test_id,variant,day)
		) {$charset};"
	);
	update_option( 'cabt_db_version', CABT_DB_VERSION, false );
}

/**
 * Runs once, on the first admin page load after an update.
 */
function cabt_maybe_upgrade() {
	if ( CABT_DB_VERSION !== get_option( 'cabt_db_version' ) ) {
		cabt_install_table();
	}
	if ( CABT_VERSION !== get_option( 'cabt_version' ) ) {
		update_option( 'cabt_version', CABT_VERSION, false );
	}
}

function cabt_activate() {
	cabt_install_table();
	update_option( 'cabt_version', CABT_VERSION, false );
}
