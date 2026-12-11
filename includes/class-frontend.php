<?php
/**
 * What goes into each page: a few lines of CSS and a small script in the
 * <head>. Both versions are in the page; the script picks one before anything
 * is drawn, so it works with any page cache and nothing flickers.
 *
 * @package CoyoteABTestingForDivi
 */

defined( 'ABSPATH' ) || exit;

class CABT_Frontend {

	public static function init() {
		if ( is_admin() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'styles' ) );
		add_action( 'wp_head', array( __CLASS__, 'script' ), 1 );
	}

	/**
	 * Whether this page needs anything at all.
	 */
	private static function config() {
		if ( cabt_is_builder() || is_feed() || is_robots() ) {
			return array(); // In the builder, both versions stay visible so you can edit them.
		}
		return CABT_Tests::front_config();
	}

	public static function styles() {
		$css = CABT_Tests::css( self::config() );
		if ( '' === $css ) {
			return;
		}
		wp_register_style( 'cabt', false, array(), CABT_VERSION );
		wp_enqueue_style( 'cabt' );
		wp_add_inline_style( 'cabt', $css );
	}

	/**
	 * Attributes that ask common optimisers to leave the script alone: deferring
	 * or delaying it would make the original flash before the chosen version.
	 */
	public static function script_attributes() {
		return (array) apply_filters(
			'cabt_script_attributes',
			array(
				'id'                      => 'cabt-js',
				'data-cabt'               => '1',
				'data-no-optimize'        => '1',
				'data-no-defer'           => '1',
				'data-no-minify'          => '1',
				'data-cfasync'            => 'false',
				'data-pagespeed-no-defer' => '',
				'nowprocket'              => '',
			)
		);
	}

	public static function script() {
		$tests = self::config();
		if ( ! $tests ) {
			return;
		}
		$config = array(
			't' => $tests,
			'r' => esc_url_raw( CABT_Tracker::endpoint() ),
			'c' => 'consent_api' === cabt_get( 'consent' ) ? 'api' : '',
			'd' => max( 1, min( 365, (int) cabt_get( 'cookie_days' ) ) ),
			'e' => cabt_is_editor() ? 1 : 0,
		);
		// Goals this page itself reaches, such as a completed order on a
		// thank-you page: array( 't' => type, 'v' => value ). Added by add-ons.
		$page_goals = (array) apply_filters( 'cabt_page_goals', array() );
		if ( $page_goals ) {
			$config['g'] = array_values( $page_goals );
		}
		// Add-ons can add JavaScript that runs first, such as window.cabtHooks
		// (see assets/cabt.js). It is printed in the same tag, so it is never
		// delayed separately from the main script.
		$before = trim( (string) apply_filters( 'cabt_script_before', '', $tests ) );
		$js     = 'window.cabtConfig=' . wp_json_encode( $config ) . ";\n" . ( '' !== $before ? $before . "\n" : '' ) . self::script_source();
		wp_print_inline_script_tag( $js, self::script_attributes() );
	}

	/**
	 * The script, read from assets/cabt.js with its comments removed.
	 */
	public static function script_source() {
		static $source = null;
		if ( null === $source ) {
			$raw    = (string) file_get_contents( CABT_DIR . 'assets/cabt.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- the plugin's own file.
			$source = trim( preg_replace( array( '#^\s*//.*$#m', '#/\*.*?\*/#s', '#\n\s*\n#' ), array( '', '', "\n" ), $raw ) );
		}
		return $source;
	}
}
