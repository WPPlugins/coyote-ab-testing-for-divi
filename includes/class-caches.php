<?php
/**
 * Working alongside page caches.
 *
 * Starting, pausing or ending a test changes the few lines this plugin adds to
 * every page, so stored copies of pages are cleared. Coyote Speed for Divi is
 * cleared directly when it is active, other popular caches through their own
 * functions, and anything else can listen for the cabt_purge_cache action.
 * Nothing here depends on any of them being installed.
 *
 * @package CoyoteABTestingForDivi
 */

defined( 'ABSPATH' ) || exit;

class CABT_Caches {

	public static function init() {
		add_action( 'cabt_tests_changed', array( __CLASS__, 'on_change' ) );
	}

	/**
	 * Only status changes alter what visitors see. Edits to a draft don't.
	 *
	 * @param string $id Test ID.
	 */
	public static function on_change( $id ) {
		$test = CABT_Tests::get( $id );
		$key  = $test ? $test['status'] . '|' . $test['winner'] . '|' . ( empty( $test['cleaned'] ) ? 0 : 1 ) . '|' . implode( ',', $test['weights'] ) : 'gone';
		// Add-ons that change what pages print for a test add their settings here.
		$key = $test ? (string) apply_filters( 'cabt_cache_key', $key, $test ) : $key;
		$seen = get_option( 'cabt_cache_state', array() );
		$seen = is_array( $seen ) ? $seen : array();
		if ( isset( $seen[ $id ] ) && $seen[ $id ] === $key ) {
			return;
		}
		$seen[ $id ] = $key;
		update_option( 'cabt_cache_state', $seen, false );
		self::purge_all();
	}

	public static function purge_all() {
		if ( class_exists( 'CSFD_Cache' ) && method_exists( 'CSFD_Cache', 'purge_all' ) ) {
			CSFD_Cache::purge_all( 'ab_test' );
		}
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( has_action( 'litespeed_purge_all' ) ) {
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own purge hook.
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		if ( class_exists( 'autoptimizeCache' ) && method_exists( 'autoptimizeCache', 'clearall' ) ) {
			autoptimizeCache::clearall();
		}
		do_action( 'cabt_purge_cache' );
	}

	/**
	 * Optimisation plugins that can delay, combine or strip what this plugin
	 * adds, with what to check for each. Shown on the settings page.
	 *
	 * @return array Name => advice.
	 */
	public static function detected() {
		$found = array();
		if ( defined( 'CSFD_VERSION' ) ) {
			$found['Coyote Speed for Divi'] = __( 'Fully integrated. Pages are cleared automatically and the test script is never delayed.', 'coyote-ab-testing-for-divi' );
		}
		if ( defined( 'WP_ROCKET_VERSION' ) ) {
			$found['WP Rocket'] = __( 'Pages are cleared automatically. If you use "Remove unused CSS", add abt- to its CSS safelist.', 'coyote-ab-testing-for-divi' );
		}
		if ( defined( 'LSCWP_V' ) ) {
			$found['LiteSpeed Cache'] = __( 'Pages are cleared automatically. If you use "Remove unused CSS" or "Load CSS asynchronously", add abt- to the CSS exclusions.', 'coyote-ab-testing-for-divi' );
		}
		if ( defined( 'W3TC' ) ) {
			$found['W3 Total Cache'] = __( 'Pages are cleared automatically. Don\'t combine inline scripts in the page head.', 'coyote-ab-testing-for-divi' );
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			$found['WP Super Cache'] = __( 'Pages are cleared automatically.', 'coyote-ab-testing-for-divi' );
		}
		if ( defined( 'AUTOPTIMIZE_PLUGIN_VERSION' ) ) {
			$found['Autoptimize'] = __( 'If "Also aggregate inline JS" is on, add cabt to the JavaScript exclusions.', 'coyote-ab-testing-for-divi' );
		}
		if ( defined( 'SiteGround_Optimizer\VERSION' ) || function_exists( 'sg_cachepress_purge_cache' ) ) {
			$found['SiteGround Optimizer'] = __( 'Pages are cleared automatically. If you combine JavaScript, exclude inline scripts containing cabtConfig.', 'coyote-ab-testing-for-divi' );
		}
		if ( defined( 'CLOUDFLARE_PLUGIN_DIR' ) ) {
			$found['Cloudflare'] = __( 'If Cloudflare caches whole pages, clear its cache after starting or ending a test.', 'coyote-ab-testing-for-divi' );
		}
		return (array) apply_filters( 'cabt_detected_optimisers', $found );
	}
}
