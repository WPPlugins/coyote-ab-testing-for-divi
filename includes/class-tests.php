<?php
/**
 * Storing and changing tests.
 *
 * Tests live in one option, because the front end needs the list of live tests
 * on every page. A site runs a handful of tests, not thousands.
 *
 * @package CoyoteABTestingForDivi
 */

defined( 'ABSPATH' ) || exit;

class CABT_Tests {

	const STATUSES = array( 'draft', 'running', 'paused', 'ended' );

	/**
	 * The kinds of goal a test can have. Each needs a CSS selector, a page
	 * address, or nothing else. An add-on can add more.
	 *
	 * @return array Type => array( 'label' => string, 'value' => selector|path|none ).
	 */
	public static function goal_types() {
		return (array) apply_filters(
			'cabt_goal_types',
			array(
				'click' => array(
					'label' => __( 'A visitor clicks something, such as a button or link', 'coyote-ab-testing-for-divi' ),
					'value' => 'selector',
				),
				'form'  => array(
					'label' => __( 'A visitor sends a Divi contact form', 'coyote-ab-testing-for-divi' ),
					'value' => 'selector',
				),
				'url'   => array(
					'label' => __( 'A visitor reaches a page, such as a thank-you page', 'coyote-ab-testing-for-divi' ),
					'value' => 'path',
				),
			)
		);
	}

	/**
	 * Every test, keyed by its ID, newest first.
	 *
	 * @return array[]
	 */
	public static function all() {
		$tests = get_option( CABT_TESTS, array() );
		if ( ! is_array( $tests ) ) {
			return array();
		}
		uasort(
			$tests,
			function ( $a, $b ) {
				return (int) $b['created'] - (int) $a['created'];
			}
		);
		return $tests;
	}

	public static function get( $id ) {
		$tests = self::all();
		return isset( $tests[ $id ] ) ? $tests[ $id ] : null;
	}

	/**
	 * The class a version carries, added in Divi 5 as a custom attribute named class.
	 */
	public static function variant_class( $id, $letter ) {
		return 'abt-' . $id . '-' . $letter;
	}

	/**
	 * The class that marks the goal, such as the button visitors should click.
	 */
	public static function goal_class( $id ) {
		return 'abt-goal-' . $id;
	}

	/**
	 * A test ID becomes part of CSS class names, so it is kept short and plain.
	 */
	public static function valid_id( $id ) {
		return is_string( $id ) && (bool) preg_match( '/^[a-z][a-z0-9]*(?:-[a-z0-9]+)*$/', $id ) && strlen( $id ) <= 20;
	}

	/**
	 * Cleans form input into a test. Returns a WP_Error when something can't be
	 * saved.
	 *
	 * @param array      $input    Raw form values.
	 * @param array|null $existing The test being edited, or null for a new one.
	 * @return array|WP_Error
	 */
	public static function from_input( $input, $existing = null ) {
		$input = is_array( $input ) ? $input : array();

		if ( $existing ) {
			$id = $existing['id']; // Class names depend on it, so it never changes.
		} else {
			$id = strtolower( trim( (string) ( $input['id'] ?? '' ) ) );
			if ( ! self::valid_id( $id ) ) {
				return new WP_Error( 'cabt_id', __( 'The test ID must be up to 20 lower-case letters, numbers or single hyphens, starting with a letter. For example: hero or pricing-cta.', 'coyote-ab-testing-for-divi' ) );
			}
			if ( self::get( $id ) ) {
				return new WP_Error( 'cabt_id_taken', __( 'There is already a test with that ID.', 'coyote-ab-testing-for-divi' ) );
			}
		}

		$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			$name = $id;
		}

		$count = (int) ( $input['variants'] ?? 2 );
		$count = max( 2, min( cabt_max_variants(), $count ) );
		if ( $existing && 'draft' !== $existing['status'] ) {
			$count = (int) $existing['variants']; // Can't add versions once results exist.
		}

		$goal_types = self::goal_types();
		$goal_type  = (string) ( $input['goal_type'] ?? 'click' );
		if ( ! isset( $goal_types[ $goal_type ] ) ) {
			$goal_type = 'click';
		}
		$goal_kind  = isset( $goal_types[ $goal_type ]['value'] ) ? $goal_types[ $goal_type ]['value'] : 'selector';
		$goal_value = trim( (string) ( $input['goal_value'] ?? '' ) );
		if ( 'none' === $goal_kind ) {
			$goal_value = '';
		} elseif ( 'path' === $goal_kind ) {
			$goal_value = self::clean_path( $goal_value );
			if ( '' === $goal_value ) {
				return new WP_Error( 'cabt_goal', __( 'Enter the address of the page that counts as a goal, such as /thank-you/.', 'coyote-ab-testing-for-divi' ) );
			}
		} else {
			$goal_value = self::clean_selector( $goal_value );
			if ( '' === $goal_value ) {
				$goal_value = '.' . self::goal_class( $id );
			}
		}

		$test = array(
			'id'         => $id,
			'name'       => $name,
			'status'     => $existing ? $existing['status'] : 'draft',
			'variants'   => $count,
			'weights'    => self::clean_weights( $input['weights'] ?? null, $count ),
			'goal_type'  => $goal_type,
			'goal_value' => $goal_value,
			'created'    => $existing ? (int) $existing['created'] : time(),
			'started'    => $existing ? (int) $existing['started'] : 0,
			'ended'      => $existing ? (int) $existing['ended'] : 0,
			'winner'     => $existing ? (string) $existing['winner'] : '',
			'cleaned'    => $existing ? ! empty( $existing['cleaned'] ) : false,
		);

		return apply_filters( 'cabt_test_from_input', $test, $input, $existing );
	}

	/**
	 * Equal shares unless an add-on allows custom weights.
	 *
	 * @param mixed $weights Raw weights.
	 * @param int   $count   How many versions.
	 * @return int[]
	 */
	public static function clean_weights( $weights, $count ) {
		$even = array_fill( 0, $count, (int) floor( 100 / $count ) );
		$even[0] += 100 - array_sum( $even );
		if ( ! apply_filters( 'cabt_custom_weights', false ) || ! is_array( $weights ) ) {
			return $even;
		}
		$weights = array_map( 'absint', array_slice( array_values( $weights ), 0, $count ) );
		if ( count( $weights ) !== $count || 100 !== array_sum( $weights ) || in_array( 0, $weights, true ) ) {
			return $even;
		}
		return $weights;
	}

	/**
	 * A simple CSS selector, such as .abt-goal-hero or #signup .et_pb_button.
	 */
	public static function clean_selector( $selector ) {
		$selector = preg_replace( '/[^A-Za-z0-9 .#_\-\[\]=":>,*]/', '', (string) $selector );
		return substr( trim( preg_replace( '/\s+/', ' ', $selector ) ), 0, 200 );
	}

	/**
	 * A page address as a path from the site root, such as /thank-you/. Full
	 * addresses on this site are shortened to their path.
	 */
	public static function clean_path( $path ) {
		$path = trim( (string) $path );
		if ( '' === $path ) {
			return '';
		}
		$parsed = wp_parse_url( $path );
		if ( ! empty( $parsed['host'] ) ) {
			$home = wp_parse_url( home_url() );
			if ( strtolower( $parsed['host'] ) !== strtolower( (string) ( $home['host'] ?? '' ) ) ) {
				return '';
			}
		}
		$path = isset( $parsed['path'] ) ? $parsed['path'] : '/';
		$path = '/' . ltrim( preg_replace( '#[^A-Za-z0-9/_\-.~%]#', '', $path ), '/' );
		return substr( $path, 0, 200 );
	}

	public static function save( $test ) {
		$tests                = get_option( CABT_TESTS, array() );
		$tests                = is_array( $tests ) ? $tests : array();
		$tests[ $test['id'] ] = $test;
		update_option( CABT_TESTS, $tests, true );
		do_action( 'cabt_tests_changed', $test['id'] );
		return $test;
	}

	/**
	 * Moves a test to a new status.
	 *
	 * @param string $id     Test ID.
	 * @param string $status One of self::STATUSES.
	 * @param string $winner The version to keep, when ending a test.
	 * @return array|WP_Error
	 */
	public static function set_status( $id, $status, $winner = '' ) {
		$test = self::get( $id );
		if ( ! $test || ! in_array( $status, self::STATUSES, true ) ) {
			return new WP_Error( 'cabt_status', __( 'That test or status was not found.', 'coyote-ab-testing-for-divi' ) );
		}
		if ( 'ended' === $status ) {
			if ( ! in_array( $winner, cabt_letters( $test['variants'] ), true ) ) {
				return new WP_Error( 'cabt_winner', __( 'Choose which version to keep.', 'coyote-ab-testing-for-divi' ) );
			}
			$test['winner'] = $winner;
			$test['ended']  = time();
		} else {
			$test['winner'] = '';
			$test['ended']  = 0;
			$test['cleaned'] = false;
		}
		if ( 'running' === $status && ! $test['started'] ) {
			$test['started'] = time();
		}
		$test['status'] = $status;
		return self::save( $test );
	}

	public static function mark_cleaned( $id ) {
		$test = self::get( $id );
		if ( $test ) {
			$test['cleaned'] = true;
			self::save( $test );
		}
	}

	public static function delete( $id ) {
		$tests = get_option( CABT_TESTS, array() );
		if ( is_array( $tests ) && isset( $tests[ $id ] ) ) {
			unset( $tests[ $id ] );
			update_option( CABT_TESTS, $tests, true );
			CABT_Tracker::reset( $id );
			do_action( 'cabt_tests_changed', $id );
		}
	}

	/**
	 * The version visitors see when they aren't in a live test: the kept
	 * version once a test has ended, otherwise the original.
	 */
	public static function shown_letter( $test ) {
		return ( 'ended' === $test['status'] && $test['winner'] ) ? $test['winner'] : 'a';
	}

	/**
	 * What the front end needs to know, kept as small as possible because it is
	 * printed on every page. Ended tests whose pages have been cleaned up need
	 * nothing and are left out.
	 *
	 * @return array[]
	 */
	public static function front_config() {
		$out = array();
		foreach ( self::all() as $test ) {
			if ( 'ended' === $test['status'] && ! empty( $test['cleaned'] ) ) {
				continue;
			}
			$entry = array(
				'id' => $test['id'],
				'v'  => cabt_letters( $test['variants'] ),
				'w'  => array_map( 'intval', $test['weights'] ),
				'r'  => 'running' === $test['status'] ? 1 : 0,
				'd'  => self::shown_letter( $test ),
				'g'  => array( $test['goal_type'], $test['goal_value'] ),
			);
			// An add-on can change what the page script sees, for example to
			// turn a goal type into a selector, or add 'p' (letter => page
			// address) for a test that compares whole pages.
			$entry = apply_filters( 'cabt_front_test', $entry, $test );
			if ( $entry ) {
				$out[] = $entry;
			}
		}
		return $out;
	}

	/**
	 * CSS that shows exactly one version of each test. Without JavaScript, or
	 * before a visitor is placed in a test, the shown version (normally the
	 * original) is the only one visible. The script adds a class to the page to
	 * swap in another version before anything is drawn.
	 *
	 * @param array[] $config From front_config().
	 */
	public static function css( $config ) {
		$rules = array();
		foreach ( $config as $test ) {
			if ( ! empty( $test['p'] ) ) {
				continue; // Whole-page tests send visitors to another page; nothing to hide.
			}
			foreach ( $test['v'] as $letter ) {
				if ( $letter === $test['d'] ) {
					continue;
				}
				$show    = 'abt-show-' . $test['id'] . '-' . $letter;
				$rules[] = 'html:not(.' . $show . ') .' . self::variant_class( $test['id'], $letter );
				$rules[] = 'html.' . $show . ' .' . self::variant_class( $test['id'], $test['d'] );
			}
		}
		return $rules ? implode( ',', $rules ) . '{display:none!important}' : '';
	}
}
