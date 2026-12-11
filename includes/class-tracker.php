<?php
/**
 * Counting views and goals.
 *
 * The browser sends a tiny beacon for each first view and each first goal. The
 * plugin adds one to a daily counter for that test and version, so the results
 * table stays small however long a test runs. No visitor-level data is kept.
 *
 * @package CoyoteABTestingForDivi
 */

defined( 'ABSPATH' ) || exit;

class CABT_Tracker {

	const COOKIE = 'cabt';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	public static function endpoint() {
		return rest_url( 'cabt/v1/hit' );
	}

	public static function routes() {
		register_rest_route(
			'cabt/v1',
			'/hit',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'hit' ),
				'permission_callback' => '__return_true', // Public by design: visitors report their own views.
				'args'                => array(
					't' => array(
						'type'     => 'string',
						'required' => true,
					),
					'v' => array(
						'type'     => 'string',
						'required' => true,
					),
					'e' => array(
						'type'     => 'string',
						'required' => true,
					),
					// Optional value of a goal, such as an order total.
					'r' => array(
						'type'     => 'number',
						'required' => false,
					),
				),
			)
		);
	}

	/**
	 * Reads the visitor's test cookie: "hero:b:1|cta:a:3", where the number
	 * records what has been counted (1 = viewed, 2 = goal reached).
	 *
	 * @param string $raw Cookie value.
	 * @return array Test ID => array( 'v' => letter, 'f' => flags ).
	 */
	public static function parse_cookie( $raw ) {
		$out = array();
		foreach ( explode( '|', (string) $raw ) as $part ) {
			$bits = explode( ':', $part );
			if ( 3 === count( $bits ) && CABT_Tests::valid_id( $bits[0] ) && preg_match( '/^[a-e]$/', $bits[1] ) ) {
				$out[ $bits[0] ] = array(
					'v' => $bits[1],
					'f' => (int) $bits[2],
				);
			}
		}
		return $out;
	}

	/**
	 * Decides whether a beacon should be counted: the test must be running and
	 * the version and event real. Counting each visitor once is done in the
	 * browser, with flags in the cookie.
	 *
	 * The cookie isn't checked here. Browsers save a cookie written by a script
	 * slightly later than the script writes it, so a beacon sent straight away
	 * can carry the old value and real views would be lost. Checking it would
	 * stop nothing anyway, since anyone can send a made-up cookie.
	 *
	 * @param array  $test   The test, or null.
	 * @param string $letter Reported version.
	 * @param string $event  view or goal.
	 * @param string $agent  The visitor's user agent.
	 */
	public static function should_count( $test, $letter, $event, $agent ) {
		if ( ! $test || 'running' !== $test['status'] ) {
			return false;
		}
		if ( ! in_array( $letter, cabt_letters( $test['variants'] ), true ) || ! in_array( $event, array( 'view', 'goal' ), true ) ) {
			return false;
		}
		return ! self::is_bot( $agent );
	}

	public static function is_bot( $agent ) {
		return '' === trim( (string) $agent ) || (bool) preg_match( '/bot|crawl|spider|slurp|headless|lighthouse|pagespeed|preview|monitor|curl|wget|python|java\//i', (string) $agent );
	}

	/**
	 * @param WP_REST_Request $request The beacon.
	 */
	public static function hit( $request ) {
		$id     = (string) $request->get_param( 't' );
		$letter = (string) $request->get_param( 'v' );
		$event  = (string) $request->get_param( 'e' );
		$test   = CABT_Tests::valid_id( $id ) ? CABT_Tests::get( $id ) : null;
		$agent  = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';

		if ( self::should_count( $test, $letter, $event, $agent ) ) {
			$value = 'goal' === $event ? self::clean_value( $request->get_param( 'r' ) ) : 0.0;
			self::record( $id, $letter, $event, $value );
			/**
			 * A view or goal was counted. Add-ons can keep their own figures,
			 * using any extra fields the page script sent (see cabtHooks.beacon).
			 */
			do_action( 'cabt_recorded', $id, $letter, $event, $value, $request );
		}

		$response = new WP_REST_Response( null, 204 );
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * A goal's value, such as an order total: a positive amount, capped so a
	 * hand-made request can't wreck the totals.
	 *
	 * @param mixed $value Reported value.
	 */
	public static function clean_value( $value ) {
		$value = is_numeric( $value ) ? (float) $value : 0.0;
		return ( $value > 0 && is_finite( $value ) ) ? round( min( $value, (float) apply_filters( 'cabt_max_goal_value', 100000 ) ), 2 ) : 0.0;
	}

	/**
	 * Adds one to today's counter.
	 *
	 * @param string $id      Test ID.
	 * @param string $letter  Version.
	 * @param string $event   view or goal.
	 * @param float  $revenue Value of the goal, if it has one.
	 */
	public static function record( $id, $letter, $event, $revenue = 0.0 ) {
		global $wpdb;
		$views   = 'view' === $event ? 1 : 0;
		$goals   = 'goal' === $event ? 1 : 0;
		$revenue = $goals ? (float) $revenue : 0.0;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a counter; caching makes no sense here.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (test_id, variant, day, views, goals, revenue) VALUES (%s, %s, %s, %d, %d, %f) ON DUPLICATE KEY UPDATE views = views + %d, goals = goals + %d, revenue = revenue + %f',
				cabt_table(),
				$id,
				$letter,
				wp_date( 'Y-m-d' ),
				$views,
				$goals,
				$revenue,
				$views,
				$goals,
				$revenue
			)
		);
	}

	/**
	 * Views, goals and revenue for each version on each day, oldest first.
	 *
	 * @return array[] Rows: day, variant, views, goals, revenue.
	 */
	public static function daily( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT day, variant, views, goals, revenue FROM %i WHERE test_id = %s ORDER BY day, variant', cabt_table(), $id ),
			ARRAY_A
		);
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'day'     => (string) $row['day'],
				'variant' => (string) $row['variant'],
				'views'   => (int) $row['views'],
				'goals'   => (int) $row['goals'],
				'revenue' => (float) $row['revenue'],
			);
		}
		return $out;
	}

	/**
	 * Total views and goals per version.
	 *
	 * @return array Letter => array( 'views' => int, 'goals' => int, 'revenue' => float ).
	 */
	public static function counts( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT variant, SUM(views) AS views, SUM(goals) AS goals, SUM(revenue) AS revenue FROM %i WHERE test_id = %s GROUP BY variant', cabt_table(), $id ),
			ARRAY_A
		);
		$out  = array();
		foreach ( (array) $rows as $row ) {
			$out[ $row['variant'] ] = array(
				'views'   => (int) $row['views'],
				'goals'   => (int) $row['goals'],
				'revenue' => (float) $row['revenue'],
			);
		}
		return $out;
	}

	public static function reset( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->delete( cabt_table(), array( 'test_id' => $id ), array( '%s' ) );
		do_action( 'cabt_results_cleared', $id );
	}
}
