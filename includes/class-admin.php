<?php
/**
 * Settings > A/B Testing: the list of tests, adding and editing a test, its
 * results, and the plugin's few settings.
 *
 * @package CoyoteABTestingForDivi
 */

defined( 'ABSPATH' ) || exit;

class CABT_Admin {

	const PAGE = 'coyote-ab-testing-for-divi';

	private static $hook = '';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notices' ) );
		foreach ( array( 'save_test', 'status', 'delete', 'reset', 'clean', 'restore', 'settings' ) as $action ) {
			add_action( 'admin_post_cabt_' . $action, array( __CLASS__, 'handle_' . $action ) );
		}
		add_filter( 'plugin_action_links_' . plugin_basename( CABT_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		self::$hook = (string) add_options_page(
			__( 'Coyote A/B Testing for Divi', 'coyote-ab-testing-for-divi' ),
			__( 'A/B Testing', 'coyote-ab-testing-for-divi' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	public static function assets( $hook ) {
		if ( $hook === self::$hook ) {
			wp_enqueue_style( 'cabt-admin', CABT_URL . 'assets/admin.css', array(), CABT_VERSION );
		}
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Tests', 'coyote-ab-testing-for-divi' ) . '</a>' );
		return $links;
	}

	public static function url( $args = array() ) {
		return add_query_arg( array_merge( array( 'page' => self::PAGE ), $args ), admin_url( 'options-general.php' ) );
	}

	// ---------------------------------------------------------------------
	// Actions
	// ---------------------------------------------------------------------

	private static function check( $action ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'coyote-ab-testing-for-divi' ) );
		}
		check_admin_referer( 'cabt_' . $action );
	}

	private static function posted( $key ) {
		return isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in check().
	}

	private static function back( $args ) {
		wp_safe_redirect( self::url( $args ) );
		exit;
	}

	/**
	 * The goal field that belongs to the chosen goal type.
	 */
	private static function posted_goal_value() {
		$types = CABT_Tests::goal_types();
		$type  = self::posted( 'goal_type' );
		$kind  = isset( $types[ $type ]['value'] ) ? $types[ $type ]['value'] : 'selector';
		if ( 'none' === $kind ) {
			return '';
		}
		return 'path' === $kind ? self::posted( 'goal_url' ) : self::posted( 'goal_selector' );
	}

	/**
	 * Names of the extra test form fields that add-ons read, declared with the
	 * cabt_form_fields filter. Values arrive as text (or lists of text).
	 *
	 * @return string[]
	 */
	public static function extra_fields() {
		$own    = array( 'id', 'name', 'variants', 'goal_type', 'goal_value', 'weights', 'existing', 'action', '_wpnonce', '_wp_http_referer' );
		$fields = array();
		foreach ( (array) apply_filters( 'cabt_form_fields', array() ) as $key ) {
			if ( is_string( $key ) && preg_match( '/^[a-z][a-z0-9_]{0,40}$/', $key ) && ! in_array( $key, $own, true ) ) {
				$fields[] = $key;
			}
		}
		return array_unique( $fields );
	}

	public static function handle_save_test() {
		self::check( 'save_test' );
		$existing = self::posted( 'existing' );
		$existing = '' !== $existing ? CABT_Tests::get( $existing ) : null;
		$input    = array(
			'id'         => self::posted( 'id' ),
			'name'       => self::posted( 'name' ),
			'variants'   => self::posted( 'variants' ),
			'goal_type'  => self::posted( 'goal_type' ),
			'goal_value' => self::posted_goal_value(),
			'weights'    => isset( $_POST['weights'] ) ? array_map( 'absint', (array) wp_unslash( $_POST['weights'] ) ) : null, // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in check().
		);
		// Fields that add-ons put on the form. Each is cleaned here as it is
		// read, then checked again by the add-on that uses it. Anything else
		// in the request is ignored.
		foreach ( self::extra_fields() as $key ) {
			if ( isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in check().
				$input[ $key ] = map_deep( wp_unslash( $_POST[ $key ] ), 'sanitize_text_field' ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in check().
			}
		}
		$test = CABT_Tests::from_input( $input, $existing );
		if ( is_wp_error( $test ) ) {
			set_transient(
				'cabt_form_' . get_current_user_id(),
				array(
					'error' => $test->get_error_message(),
					'input' => $input,
				),
				300
			);
			self::back(
				array(
					'view' => 'edit',
					'id'   => $existing ? $existing['id'] : '',
				)
			);
		}
		CABT_Tests::save( $test );
		self::back(
			array(
				'view' => 'test',
				'id'   => $test['id'],
				'msg'  => 'saved',
			)
		);
	}

	public static function handle_status() {
		self::check( 'status' );
		$id     = self::posted( 'id' );
		$status = self::posted( 'status' );
		$result = CABT_Tests::set_status( $id, $status, self::posted( 'winner' ) );
		self::back(
			array(
				'view' => 'test',
				'id'   => $id,
				'msg'  => is_wp_error( $result ) ? 'error' : $status,
			)
		);
	}

	public static function handle_delete() {
		self::check( 'delete' );
		CABT_Tests::delete( self::posted( 'id' ) );
		self::back( array( 'msg' => 'deleted' ) );
	}

	public static function handle_reset() {
		self::check( 'reset' );
		$id = self::posted( 'id' );
		CABT_Tracker::reset( $id );
		self::back(
			array(
				'view' => 'test',
				'id'   => $id,
				'msg'  => 'reset',
			)
		);
	}

	/**
	 * Where Divi keeps an item that isn't an ordinary page or post, or ''.
	 *
	 * @param WP_Post $post The item.
	 */
	public static function item_place( $post ) {
		$places = array(
			'et_header_layout' => __( 'Theme Builder header', 'coyote-ab-testing-for-divi' ),
			'et_body_layout'   => __( 'Theme Builder body', 'coyote-ab-testing-for-divi' ),
			'et_footer_layout' => __( 'Theme Builder footer', 'coyote-ab-testing-for-divi' ),
			'et_pb_layout'     => __( 'Divi Library', 'coyote-ab-testing-for-divi' ),
		);
		return isset( $places[ $post->post_type ] ) ? $places[ $post->post_type ] : '';
	}

	/**
	 * Where to open an item: its editor, or for Theme Builder layouts (which
	 * have no editor of their own) the Theme Builder.
	 *
	 * @param WP_Post $post The item.
	 */
	public static function item_link( $post ) {
		if ( in_array( $post->post_type, array( 'et_header_layout', 'et_body_layout', 'et_footer_layout' ), true ) ) {
			return admin_url( 'admin.php?page=et_theme_builder' );
		}
		return (string) get_edit_post_link( $post->ID, 'raw' );
	}

	public static function handle_clean() {
		self::check( 'clean' );
		$id     = self::posted( 'id' );
		$report = CABT_Winner::apply( $id );
		$rows   = array();
		foreach ( $report as $row ) {
			$rows[] = array(
				'title'    => get_the_title( $row['post'] ),
				'link'     => self::item_link( $row['post'] ),
				'where'    => self::item_place( $row['post'] ),
				'removed'  => $row['removed'],
				'saved'    => $row['saved'],
				'leftover' => $row['leftover'],
			);
		}
		set_transient( 'cabt_clean_' . get_current_user_id(), $rows, 300 );
		self::back(
			array(
				'view' => 'test',
				'id'   => $id,
				'msg'  => 'cleaned',
			)
		);
	}

	public static function handle_restore() {
		self::check( 'restore' );
		$id    = self::posted( 'id' );
		$count = CABT_Winner::restore( $id );
		self::back(
			array(
				'view' => 'test',
				'id'   => $id,
				'msg'  => 'restored',
				'n'    => $count,
			)
		);
	}

	public static function handle_settings() {
		self::check( 'settings' );
		$input = array();
		foreach ( array( 'consent', 'cookie_days', 'min_views', 'min_goals', 'confidence' ) as $key ) {
			$value = self::posted( $key );
			if ( '' !== $value ) {
				$input[ $key ] = $value;
			}
		}
		update_option( CABT_OPTION, self::sanitize_settings( $input ), false );
		self::back( array( 'msg' => 'settings' ) );
	}

	public static function sanitize_settings( $input ) {
		$input = is_array( $input ) ? $input : array();
		return array(
			'consent'     => ( isset( $input['consent'] ) && 'consent_api' === $input['consent'] ) ? 'consent_api' : 'none',
			'cookie_days' => max( 1, min( 365, absint( $input['cookie_days'] ?? 90 ) ) ),
			'min_views'   => max( 0, min( 100000, absint( $input['min_views'] ?? 200 ) ) ),
			'min_goals'   => max( 0, min( 10000, absint( $input['min_goals'] ?? 10 ) ) ),
			'confidence'  => max( 80, min( 99, absint( $input['confidence'] ?? 95 ) ) ),
		);
	}

	// ---------------------------------------------------------------------
	// Notices
	// ---------------------------------------------------------------------

	public static function notices() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || $screen->id !== self::$hook ) {
			return;
		}
		$messages = array(
			'saved'    => __( 'Test saved.', 'coyote-ab-testing-for-divi' ),
			'running'  => __( 'Test started. Stored copies of your pages have been cleared so visitors get the new version straight away.', 'coyote-ab-testing-for-divi' ),
			'paused'   => __( 'Test paused. Everyone sees the original until you resume it. Results so far are kept.', 'coyote-ab-testing-for-divi' ),
			'ended'    => __( 'Test ended. Everyone now sees the version you kept. You can tidy your pages below.', 'coyote-ab-testing-for-divi' ),
			'draft'    => __( 'Test moved back to draft.', 'coyote-ab-testing-for-divi' ),
			'deleted'  => __( 'Test and its results deleted.', 'coyote-ab-testing-for-divi' ),
			'reset'    => __( 'Results cleared. Counting starts again from zero.', 'coyote-ab-testing-for-divi' ),
			'cleaned'  => __( 'Pages tidied. Details are below.', 'coyote-ab-testing-for-divi' ),
			'restored' => __( 'Pages restored to how they were before tidying.', 'coyote-ab-testing-for-divi' ),
			'settings' => __( 'Settings saved.', 'coyote-ab-testing-for-divi' ),
			'error'    => __( 'That didn\'t work. Please try again.', 'coyote-ab-testing-for-divi' ),
		);
		$msg      = isset( $_GET['msg'] ) ? sanitize_key( wp_unslash( $_GET['msg'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $messages[ $msg ] ) ) {
			$type = 'error' === $msg ? 'error' : 'success';
			printf( '<div class="notice notice-%s is-dismissible"><p>%s</p></div>', esc_attr( $type ), esc_html( $messages[ $msg ] ) );
		}
	}

	// ---------------------------------------------------------------------
	// Screens
	// ---------------------------------------------------------------------

	public static function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$view = isset( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$id   = isset( $_GET['id'] ) ? sanitize_key( wp_unslash( $_GET['id'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<div class="wrap cabt">';
		if ( 'edit' === $view ) {
			self::render_edit( $id ? CABT_Tests::get( $id ) : null );
		} elseif ( 'test' === $view && CABT_Tests::get( $id ) ) {
			self::render_test( CABT_Tests::get( $id ) );
		} else {
			self::render_list();
		}
		echo '</div>';
	}

	private static function status_label( $status ) {
		$labels = array(
			'draft'   => __( 'Draft', 'coyote-ab-testing-for-divi' ),
			'running' => __( 'Running', 'coyote-ab-testing-for-divi' ),
			'paused'  => __( 'Paused', 'coyote-ab-testing-for-divi' ),
			'ended'   => __( 'Ended', 'coyote-ab-testing-for-divi' ),
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : $status;
	}

	public static function letter_label( $letter ) {
		/* translators: %s: version letter, such as B. */
		return 'a' === $letter ? __( 'A (original)', 'coyote-ab-testing-for-divi' ) : sprintf( __( 'Version %s', 'coyote-ab-testing-for-divi' ), strtoupper( $letter ) );
	}

	public static function goal_label( $test ) {
		$label = self::base_goal_label( $test );
		return (string) apply_filters( 'cabt_goal_label', $label, $test );
	}

	private static function base_goal_label( $test ) {
		$types = CABT_Tests::goal_types();
		if ( ! in_array( $test['goal_type'], array( 'click', 'url', 'form' ), true ) ) {
			return isset( $types[ $test['goal_type'] ]['label'] ) ? $types[ $test['goal_type'] ]['label'] : $test['goal_type'];
		}
		switch ( $test['goal_type'] ) {
			case 'url':
				/* translators: %s: page address. */
				return sprintf( __( 'Visits %s', 'coyote-ab-testing-for-divi' ), $test['goal_value'] );
			case 'form':
				/* translators: %s: CSS selector. */
				return sprintf( __( 'Sends the form in %s', 'coyote-ab-testing-for-divi' ), $test['goal_value'] );
			default:
				/* translators: %s: CSS selector. */
				return sprintf( __( 'Clicks %s', 'coyote-ab-testing-for-divi' ), $test['goal_value'] );
		}
	}

	/**
	 * The results for a test. An add-on can judge them differently, for
	 * example on revenue per visitor, by setting 'basis' to 'revenue'.
	 */
	public static function summary( $test ) {
		$summary = CABT_Stats::summary( CABT_Tracker::counts( $test['id'] ), cabt_letters( $test['variants'] ), cabt_settings() );
		return (array) apply_filters( 'cabt_summary', $summary + array( 'basis' => 'goals' ), $test );
	}

	private static function verdict_text( $summary, $test ) {
		switch ( $summary['verdict'] ) {
			case 'winner':
				/* translators: 1: version, 2: chance in percent. */
				return sprintf( __( '%1$s is winning, with a %2$s%% chance of beating the original.', 'coyote-ab-testing-for-divi' ), self::letter_label( $summary['winner'] ), number_format_i18n( $summary['rows'][ $summary['winner'] ]['chance'] * 100, 1 ) );
			case 'original':
				return __( 'The original is winning: no other version is likely to beat it.', 'coyote-ab-testing-for-divi' );
			case 'close':
				return __( 'No clear winner yet. The versions are performing too similarly to call. Keep the test running, or end it if a small difference doesn\'t matter to you.', 'coyote-ab-testing-for-divi' );
			default:
				$parts = array();
				if ( $summary['need_views'] > 0 ) {
					/* translators: %s: number of views. */
					$parts[] = sprintf( _n( '%s more view', '%s more views', $summary['need_views'], 'coyote-ab-testing-for-divi' ), number_format_i18n( $summary['need_views'] ) );
				}
				if ( $summary['need_goals'] > 0 ) {
					/* translators: %s: number of goals. */
					$parts[] = sprintf( _n( '%s more goal', '%s more goals', $summary['need_goals'], 'coyote-ab-testing-for-divi' ), number_format_i18n( $summary['need_goals'] ) );
				}
				if ( 'running' !== $test['status'] && ! array_sum( wp_list_pluck( $summary['rows'], 'views' ) ) ) {
					return __( 'No results yet.', 'coyote-ab-testing-for-divi' );
				}
				/* translators: %s: what is still needed, such as "40 more views and 3 more goals". */
				return sprintf( __( 'Collecting results. Each version needs at least %s before a winner can be named.', 'coyote-ab-testing-for-divi' ), implode( __( ' and ', 'coyote-ab-testing-for-divi' ), $parts ) );
		}
	}

	public static function button( $action, $label, $fields, $class = 'button', $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="cabt-inline-form"' . ( $confirm ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ');"' : '' ) . '>';
		echo '<input type="hidden" name="action" value="' . esc_attr( 'cabt_' . $action ) . '">';
		wp_nonce_field( 'cabt_' . $action );
		foreach ( $fields as $name => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '">';
		}
		echo '<button type="submit" class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	private static function render_list() {
		$tests = CABT_Tests::all();
		?>
		<h1 class="wp-heading-inline"><?php esc_html_e( 'A/B Testing', 'coyote-ab-testing-for-divi' ); ?></h1>
		<a href="<?php echo esc_url( self::url( array( 'view' => 'edit' ) ) ); ?>" class="page-title-action"><?php esc_html_e( 'Add a test', 'coyote-ab-testing-for-divi' ); ?></a>
		<hr class="wp-header-end">

		<?php if ( ! cabt_is_divi() ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'Divi doesn\'t seem to be active. This plugin is built for Divi 5, but tests work with any theme that lets you add CSS classes to sections or blocks.', 'coyote-ab-testing-for-divi' ); ?></p></div>
		<?php endif; ?>

		<?php if ( ! $tests ) : ?>
			<div class="cabt-box">
				<h2><?php esc_html_e( 'How it works', 'coyote-ab-testing-for-divi' ); ?></h2>
				<ol class="cabt-steps">
					<li><?php esc_html_e( 'Add a test here and give it a short ID, such as hero. You\'ll get a CSS class for each version.', 'coyote-ab-testing-for-divi' ); ?></li>
					<li><?php esc_html_e( 'In Divi, duplicate the section, row or module you want to test and change the copy. On each one, go to Advanced > Attributes > Add Attribute and add an attribute named class, with that version\'s class as its value.', 'coyote-ab-testing-for-divi' ); ?></li>
					<li><?php esc_html_e( 'Mark your goal, such as the button you want clicked, then start the test. Each visitor sees one version, and you see which one gets more goals.', 'coyote-ab-testing-for-divi' ); ?></li>
				</ol>
				<p><a class="button button-primary" href="<?php echo esc_url( self::url( array( 'view' => 'edit' ) ) ); ?>"><?php esc_html_e( 'Add your first test', 'coyote-ab-testing-for-divi' ); ?></a></p>
			</div>
		<?php else : ?>
			<table class="widefat striped cabt-tests">
				<thead><tr>
					<th><?php esc_html_e( 'Test', 'coyote-ab-testing-for-divi' ); ?></th>
					<th><?php esc_html_e( 'Status', 'coyote-ab-testing-for-divi' ); ?></th>
					<th><?php esc_html_e( 'Goal', 'coyote-ab-testing-for-divi' ); ?></th>
					<th class="num"><?php esc_html_e( 'Views', 'coyote-ab-testing-for-divi' ); ?></th>
					<th class="num"><?php esc_html_e( 'Goals', 'coyote-ab-testing-for-divi' ); ?></th>
					<th><?php esc_html_e( 'Result so far', 'coyote-ab-testing-for-divi' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $tests as $test ) : ?>
					<?php $summary = self::summary( $test ); ?>
					<tr>
						<td><a class="row-title" href="
						<?php
						echo esc_url(
							self::url(
								array(
									'view' => 'test',
									'id'   => $test['id'],
								)
							)
						);
						?>
														"><?php echo esc_html( $test['name'] ); ?></a><br><code><?php echo esc_html( $test['id'] ); ?></code></td>
						<td><span class="cabt-status cabt-status-<?php echo esc_attr( $test['status'] ); ?>"><?php echo esc_html( self::status_label( $test['status'] ) ); ?></span></td>
						<td><?php echo esc_html( self::goal_label( $test ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( array_sum( wp_list_pluck( $summary['rows'], 'views' ) ) ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( array_sum( wp_list_pluck( $summary['rows'], 'goals' ) ) ) ); ?></td>
						<td><?php echo 'ended' === $test['status'] ? esc_html( sprintf( /* translators: %s: version. */ __( 'Kept %s', 'coyote-ab-testing-for-divi' ), self::letter_label( $test['winner'] ) ) ) : esc_html( self::verdict_text( $summary, $test ) ); ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>

		<?php self::render_settings(); ?>
		<?php do_action( 'cabt_settings_after' ); ?>
		<?php
	}

	private static function render_settings() {
		$s     = cabt_settings();
		$found = CABT_Caches::detected();
		?>
		<div class="cabt-box">
			<h2><?php esc_html_e( 'Settings', 'coyote-ab-testing-for-divi' ); ?></h2>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="cabt_settings">
				<?php wp_nonce_field( 'cabt_settings' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Cookie consent', 'coyote-ab-testing-for-divi' ); ?></th>
						<td>
							<label class="cabt-radio"><input type="radio" name="consent" value="none" <?php checked( 'none', $s['consent'] ); ?>> <?php esc_html_e( 'Include all visitors', 'coyote-ab-testing-for-divi' ); ?></label>
							<label class="cabt-radio"><input type="radio" name="consent" value="consent_api" <?php checked( 'consent_api', $s['consent'] ); ?>> <?php esc_html_e( 'Only visitors who allow statistics cookies (WP Consent API)', 'coyote-ab-testing-for-divi' ); ?></label>
							<p class="description"><?php esc_html_e( 'Tests use one first-party cookie that remembers which version a visitor sees. No data leaves your site and nothing is used for advertising. In the UK, simple A/B testing like this can fall under the statistics exception from February 2026, provided you mention it in your cookie notice and offer a way to opt out. In the EU, and if you\'re unsure, choose the second option; it works with consent plugins that support the WP Consent API, such as Complianz and CookieYes. Visitors without consent see the original and aren\'t counted. This isn\'t legal advice.', 'coyote-ab-testing-for-divi' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="cabt-days"><?php esc_html_e( 'Remember a visitor\'s version for', 'coyote-ab-testing-for-divi' ); ?></label></th>
						<td><input id="cabt-days" type="number" min="1" max="365" name="cookie_days" value="<?php echo esc_attr( $s['cookie_days'] ); ?>" class="small-text"> <?php esc_html_e( 'days', 'coyote-ab-testing-for-divi' ); ?></td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Before naming a winner', 'coyote-ab-testing-for-divi' ); ?></th>
						<td>
							<p><?php esc_html_e( 'Each version needs at least', 'coyote-ab-testing-for-divi' ); ?>
								<input type="number" min="0" name="min_views" value="<?php echo esc_attr( $s['min_views'] ); ?>" class="small-text"> <?php esc_html_e( 'views and', 'coyote-ab-testing-for-divi' ); ?>
								<input type="number" min="0" name="min_goals" value="<?php echo esc_attr( $s['min_goals'] ); ?>" class="small-text"> <?php esc_html_e( 'goals.', 'coyote-ab-testing-for-divi' ); ?></p>
							<p><?php esc_html_e( 'A winner needs at least a', 'coyote-ab-testing-for-divi' ); ?>
								<input type="number" min="80" max="99" name="confidence" value="<?php echo esc_attr( $s['confidence'] ); ?>" class="small-text">% <?php esc_html_e( 'chance of beating the original.', 'coyote-ab-testing-for-divi' ); ?></p>
							<p class="description"><?php esc_html_e( 'Stopping a test as soon as one version pulls ahead is the most common mistake in A/B testing: early leads often vanish. These limits stop that.', 'coyote-ab-testing-for-divi' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save settings', 'coyote-ab-testing-for-divi' ) ); ?>
			</form>

			<h3><?php esc_html_e( 'Speed and caching plugins', 'coyote-ab-testing-for-divi' ); ?></h3>
			<?php if ( $found ) : ?>
				<ul class="cabt-list">
					<?php foreach ( $found as $name => $advice ) : ?>
						<li><strong><?php echo esc_html( $name ); ?>:</strong> <?php echo esc_html( $advice ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<p><?php esc_html_e( 'None detected. Tests work with any page cache. If you use an optimisation plugin not listed here, make sure it doesn\'t delay or combine the small inline script whose ID is cabt-js.', 'coyote-ab-testing-for-divi' ); ?></p>
			<?php endif; ?>
		</div>
		<?php
	}

	private static function render_edit( $test ) {
		$form = get_transient( 'cabt_form_' . get_current_user_id() );
		delete_transient( 'cabt_form_' . get_current_user_id() );
		$input      = is_array( $form ) ? $form['input'] : array();
		$val        = function ( $key, $default = '' ) use ( $input, $test ) {
			if ( isset( $input[ $key ] ) ) {
				return $input[ $key ];
			}
			return $test && isset( $test[ $key ] ) ? $test[ $key ] : $default;
		};
		$goal_type  = $val( 'goal_type', 'click' );
		$goal_types = CABT_Tests::goal_types();
		$goal_kind  = isset( $goal_types[ $goal_type ]['value'] ) ? $goal_types[ $goal_type ]['value'] : 'selector';
		$goal_value = $val( 'goal_value', '' );
		$max        = cabt_max_variants();
		$locked     = $test && 'draft' !== $test['status'];
		?>
		<h1><?php echo $test ? esc_html__( 'Edit test', 'coyote-ab-testing-for-divi' ) : esc_html__( 'Add a test', 'coyote-ab-testing-for-divi' ); ?></h1>
		<p><a href="
		<?php
		echo esc_url(
			$test ? self::url(
				array(
					'view' => 'test',
					'id'   => $test['id'],
				)
			) : self::url()
		);
		?>
					">&larr; <?php esc_html_e( 'Back', 'coyote-ab-testing-for-divi' ); ?></a></p>
		<?php if ( is_array( $form ) && ! empty( $form['error'] ) ) : ?>
			<div class="notice notice-error inline"><p><?php echo esc_html( $form['error'] ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="cabt-box">
			<input type="hidden" name="action" value="cabt_save_test">
			<input type="hidden" name="existing" value="<?php echo esc_attr( $test ? $test['id'] : '' ); ?>">
			<?php wp_nonce_field( 'cabt_save_test' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="cabt-name"><?php esc_html_e( 'Name', 'coyote-ab-testing-for-divi' ); ?></label></th>
					<td><input id="cabt-name" type="text" name="name" class="regular-text" value="<?php echo esc_attr( $val( 'name' ) ); ?>" placeholder="<?php esc_attr_e( 'Homepage headline', 'coyote-ab-testing-for-divi' ); ?>"></td>
				</tr>
				<tr>
					<th scope="row"><label for="cabt-id"><?php esc_html_e( 'Test ID', 'coyote-ab-testing-for-divi' ); ?></label></th>
					<td>
						<?php if ( $test ) : ?>
							<code><?php echo esc_html( $test['id'] ); ?></code>
							<p class="description"><?php esc_html_e( 'The ID is part of the class names, so it can\'t be changed.', 'coyote-ab-testing-for-divi' ); ?></p>
						<?php else : ?>
							<input id="cabt-id" type="text" name="id" required maxlength="20" pattern="[a-z][a-z0-9]*(-[a-z0-9]+)*" value="<?php echo esc_attr( $val( 'id' ) ); ?>" placeholder="hero">
							<p class="description"><?php esc_html_e( 'Short, lower-case, no spaces, such as hero or pricing-cta. It becomes part of the class names you add in Divi.', 'coyote-ab-testing-for-divi' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>
				<?php if ( $max > 2 ) : ?>
				<tr>
					<th scope="row"><label for="cabt-variants"><?php esc_html_e( 'Versions', 'coyote-ab-testing-for-divi' ); ?></label></th>
					<td>
						<select id="cabt-variants" name="variants" <?php disabled( $locked ); ?>>
							<?php for ( $n = 2; $n <= $max; $n++ ) : ?>
								<option value="<?php echo esc_attr( $n ); ?>" <?php selected( (int) $val( 'variants', 2 ), $n ); ?>><?php echo esc_html( $n ); ?></option>
							<?php endfor; ?>
						</select>
						<p class="description"><?php esc_html_e( 'Including the original. Fixed once the test has started.', 'coyote-ab-testing-for-divi' ); ?></p>
					</td>
				</tr>
				<?php else : ?>
					<input type="hidden" name="variants" value="2">
				<?php endif; ?>
				<?php do_action( 'cabt_edit_fields', $test ); ?>
				<tr>
					<th scope="row"><?php esc_html_e( 'Goal', 'coyote-ab-testing-for-divi' ); ?></th>
					<td>
						<?php foreach ( CABT_Tests::goal_types() as $type => $info ) : ?>
							<label class="cabt-radio"><input type="radio" name="goal_type" value="<?php echo esc_attr( $type ); ?>" <?php checked( $type, $goal_type ); ?>> <?php echo esc_html( $info['label'] ); ?></label>
						<?php endforeach; ?>

						<p class="cabt-subfield"><label for="cabt-selector"><?php esc_html_e( 'For clicks and forms: what to watch', 'coyote-ab-testing-for-divi' ); ?></label><br>
							<input id="cabt-selector" type="text" name="goal_selector" class="regular-text code" value="<?php echo esc_attr( 'selector' === $goal_kind ? $goal_value : '' ); ?>" placeholder="<?php echo esc_attr( $test ? '.' . CABT_Tests::goal_class( $test['id'] ) : '.abt-goal-hero' ); ?>"></p>
						<p class="description"><?php esc_html_e( 'Leave empty to use the goal class shown after saving. Add it to the button, link or contact form module in Divi the same way as the version classes: Advanced > Attributes, an attribute named class. Advanced: any CSS selector works.', 'coyote-ab-testing-for-divi' ); ?></p>

						<p class="cabt-subfield"><label for="cabt-goal-url"><?php esc_html_e( 'For pages: the page address', 'coyote-ab-testing-for-divi' ); ?></label><br>
							<input id="cabt-goal-url" type="text" name="goal_url" class="regular-text code" value="<?php echo esc_attr( 'path' === $goal_kind ? $goal_value : '' ); ?>" placeholder="/thank-you/"></p>
					</td>
				</tr>
			</table>
			<?php submit_button( $test ? __( 'Save test', 'coyote-ab-testing-for-divi' ) : __( 'Create test', 'coyote-ab-testing-for-divi' ) ); ?>
		</form>
		<?php
	}

	private static function render_test( $test ) {
		$letters     = cabt_letters( $test['variants'] );
		$summary     = self::summary( $test );
		$posts       = CABT_Winner::find_posts( $test['id'] );
		$fields      = array( 'id' => $test['id'] );
		$has_revenue = array_sum( wp_list_pluck( $summary['rows'], 'revenue' ) ) > 0;
		?>
		<h1><?php echo esc_html( $test['name'] ); ?> <span class="cabt-status cabt-status-<?php echo esc_attr( $test['status'] ); ?>"><?php echo esc_html( self::status_label( $test['status'] ) ); ?></span></h1>
		<p><a href="<?php echo esc_url( self::url() ); ?>">&larr; <?php esc_html_e( 'All tests', 'coyote-ab-testing-for-divi' ); ?></a>
			&nbsp;|&nbsp; <a href="
			<?php
			echo esc_url(
				self::url(
					array(
						'view' => 'edit',
						'id'   => $test['id'],
					)
				)
			);
			?>
									"><?php esc_html_e( 'Edit', 'coyote-ab-testing-for-divi' ); ?></a></p>

		<?php self::render_clean_report(); ?>

		<div class="cabt-box">
			<h2><?php esc_html_e( 'Results', 'coyote-ab-testing-for-divi' ); ?></h2>
			<p class="cabt-verdict cabt-verdict-<?php echo esc_attr( $summary['verdict'] ); ?>">
				<?php echo 'ended' === $test['status'] ? esc_html( sprintf( /* translators: %s: version. */ __( 'Ended. Everyone now sees %s.', 'coyote-ab-testing-for-divi' ), self::letter_label( $test['winner'] ) ) ) . ' ' : ''; ?>
				<?php echo esc_html( self::verdict_text( $summary, $test ) ); ?>
			</p>
			<table class="widefat striped cabt-results">
				<thead><tr>
					<th><?php esc_html_e( 'Version', 'coyote-ab-testing-for-divi' ); ?></th>
					<th class="num"><?php esc_html_e( 'Views', 'coyote-ab-testing-for-divi' ); ?></th>
					<th class="num"><?php esc_html_e( 'Goals', 'coyote-ab-testing-for-divi' ); ?></th>
					<th class="num"><?php esc_html_e( 'Conversion rate', 'coyote-ab-testing-for-divi' ); ?></th>
					<?php if ( 'revenue' === ( $summary['basis'] ?? 'goals' ) ) : ?>
						<th class="num"><?php esc_html_e( 'Revenue per visitor vs original', 'coyote-ab-testing-for-divi' ); ?></th>
						<th class="num"><?php esc_html_e( 'Chance to beat original on revenue', 'coyote-ab-testing-for-divi' ); ?></th>
					<?php else : ?>
						<th class="num"><?php esc_html_e( 'Change vs original', 'coyote-ab-testing-for-divi' ); ?></th>
						<th class="num"><?php esc_html_e( 'Chance to beat original', 'coyote-ab-testing-for-divi' ); ?></th>
					<?php endif; ?>
					<?php if ( $has_revenue ) : ?>
						<th class="num"><?php esc_html_e( 'Revenue', 'coyote-ab-testing-for-divi' ); ?></th>
						<th class="num"><?php esc_html_e( 'Revenue per visitor', 'coyote-ab-testing-for-divi' ); ?></th>
					<?php endif; ?>
				</tr></thead>
				<tbody>
				<?php foreach ( $summary['rows'] as $letter => $row ) : ?>
					<tr<?php echo $letter === $summary['winner'] && 'winner' === $summary['verdict'] ? ' class="cabt-winner"' : ''; ?>>
						<td><strong><?php echo esc_html( self::letter_label( $letter ) ); ?></strong></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $row['views'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $row['goals'] ) ); ?></td>
						<td class="num"><?php echo esc_html( number_format_i18n( $row['rate'] * 100, 2 ) . '%' ); ?></td>
						<td class="num"><?php echo null === $row['uplift'] ? '&ndash;' : esc_html( ( $row['uplift'] >= 0 ? '+' : '' ) . number_format_i18n( $row['uplift'] * 100, 1 ) . '%' ); ?></td>
						<td class="num"><?php echo null === $row['chance'] ? '&ndash;' : esc_html( number_format_i18n( $row['chance'] * 100, 1 ) . '%' ); ?></td>
						<?php if ( $has_revenue ) : ?>
							<td class="num"><?php echo esc_html( number_format_i18n( $row['revenue'], 2 ) ); ?></td>
							<td class="num"><?php echo esc_html( number_format_i18n( $row['per_visitor'], 2 ) ); ?></td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description"><?php esc_html_e( 'A view counts once per visitor, when they first see a page containing their version. A goal counts once per visitor, after a view.', 'coyote-ab-testing-for-divi' ); ?></p>

			<?php do_action( 'cabt_results_after', $test, $summary ); ?>

			<div class="cabt-actions">
				<?php
				if ( 'draft' === $test['status'] ) {
					self::button( 'status', __( 'Start test', 'coyote-ab-testing-for-divi' ), $fields + array( 'status' => 'running' ), 'button button-primary' );
				} elseif ( 'running' === $test['status'] ) {
					self::button( 'status', __( 'Pause', 'coyote-ab-testing-for-divi' ), $fields + array( 'status' => 'paused' ) );
				} elseif ( 'paused' === $test['status'] ) {
					self::button( 'status', __( 'Resume', 'coyote-ab-testing-for-divi' ), $fields + array( 'status' => 'running' ), 'button button-primary' );
				}
				if ( 'ended' !== $test['status'] && 'draft' !== $test['status'] ) {
					foreach ( $letters as $letter ) {
						self::button(
							'status',
							/* translators: %s: version. */
							sprintf( __( 'End and keep %s', 'coyote-ab-testing-for-divi' ), self::letter_label( $letter ) ),
							$fields + array(
								'status' => 'ended',
								'winner' => $letter,
							),
							'button',
							__( 'End this test? Everyone will see the version you keep from now on.', 'coyote-ab-testing-for-divi' )
						);
					}
				}
				if ( 'ended' === $test['status'] ) {
					self::button( 'status', __( 'Run it again', 'coyote-ab-testing-for-divi' ), $fields + array( 'status' => 'running' ) );
				}
				if ( 'draft' !== $test['status'] ) {
					self::button( 'reset', __( 'Clear results', 'coyote-ab-testing-for-divi' ), $fields, 'button-link cabt-danger', __( 'Delete all results for this test and start counting from zero?', 'coyote-ab-testing-for-divi' ) );
				}
				?>
			</div>
		</div>

		<?php if ( apply_filters( 'cabt_replace_setup', false, $test ) ) : ?>
			<?php do_action( 'cabt_render_setup', $test ); ?>
		<?php else : ?>
		<div class="cabt-box">
			<h2><?php esc_html_e( 'Set up in Divi', 'coyote-ab-testing-for-divi' ); ?></h2>
			<p><?php esc_html_e( 'Put each version in its own section, row or module, side by side on the page. In each one\'s settings, go to Advanced > Attributes > Add Attribute, leave Target Element as Module, set Attribute Name to class and paste the version\'s class below as the Attribute Value. In the Visual Builder you\'ll see all versions; visitors see one.', 'coyote-ab-testing-for-divi' ); ?></p>
			<table class="cabt-classes">
				<?php foreach ( $letters as $letter ) : ?>
					<tr><td><?php echo esc_html( self::letter_label( $letter ) ); ?></td><td><code><?php echo esc_html( CABT_Tests::variant_class( $test['id'], $letter ) ); ?></code></td></tr>
				<?php endforeach; ?>
				<tr><td><?php esc_html_e( 'Goal', 'coyote-ab-testing-for-divi' ); ?></td><td><?php echo esc_html( self::goal_label( $test ) ); ?>
					<?php if ( 'url' !== $test['goal_type'] && '.' . CABT_Tests::goal_class( $test['id'] ) === $test['goal_value'] ) : ?>
						<br><span class="description"><?php esc_html_e( 'Add this class to the goal in every version, as a class attribute (Advanced > Attributes):', 'coyote-ab-testing-for-divi' ); ?></span> <code><?php echo esc_html( CABT_Tests::goal_class( $test['id'] ) ); ?></code>
					<?php endif; ?>
				</td></tr>
			</table>

			<h3><?php esc_html_e( 'Pages using this test', 'coyote-ab-testing-for-divi' ); ?></h3>
			<?php if ( $posts ) : ?>
				<ul class="cabt-list">
				<?php foreach ( $posts as $post ) : ?>
					<li>
						<strong><?php echo esc_html( get_the_title( $post ) ? get_the_title( $post ) : __( '(no title)', 'coyote-ab-testing-for-divi' ) ); ?></strong>
						<?php
						$type = get_post_type_object( $post->post_type );
						echo $type ? ' <span class="description">(' . esc_html( $type->labels->singular_name ) . ')</span>' : '';
						$link = is_post_type_viewable( $post->post_type ) ? get_permalink( $post ) : '';
						if ( $link ) {
							echo ' &nbsp;' . esc_html__( 'Preview:', 'coyote-ab-testing-for-divi' );
							foreach ( $letters as $letter ) {
								echo ' <a target="_blank" rel="noopener" href="' . esc_url( add_query_arg( 'abt', $test['id'] . ':' . $letter, $link ) ) . '">' . esc_html( strtoupper( $letter ) ) . '</a>';
							}
						}
						?>
					</li>
				<?php endforeach; ?>
				</ul>
				<p class="description"><?php esc_html_e( 'Preview links show that version without counting anything. Global sections, Theme Builder templates and library layouts are listed too.', 'coyote-ab-testing-for-divi' ); ?></p>
			<?php else : ?>
				<p><?php esc_html_e( 'No pages use these classes yet. Add them in Divi and save the page.', 'coyote-ab-testing-for-divi' ); ?></p>
			<?php endif; ?>

			<?php if ( 'ended' === $test['status'] && $posts && empty( $test['cleaned'] ) ) : ?>
				<h3><?php esc_html_e( 'Tidy up', 'coyote-ab-testing-for-divi' ); ?></h3>
				<p>
				<?php
				/* translators: %s: version. */
				echo esc_html( sprintf( __( 'Visitors only see %s, but your pages still hold every version. Tidying removes the other versions and the test classes, so the pages no longer need this plugin. The current content is saved first, so you can undo it.', 'coyote-ab-testing-for-divi' ), self::letter_label( $test['winner'] ) ) );
				?>
				</p>
				<?php self::button( 'clean', __( 'Remove the other versions from these pages', 'coyote-ab-testing-for-divi' ), $fields, 'button button-primary', __( 'Remove the other versions from the pages listed? You can undo this from this screen.', 'coyote-ab-testing-for-divi' ) ); ?>
			<?php endif; ?>
			<?php if ( self::has_backups( $test['id'] ) ) : ?>
				<p><?php self::button( 'restore', __( 'Undo tidying (restore pages)', 'coyote-ab-testing-for-divi' ), $fields, 'button-link' ); ?></p>
			<?php endif; ?>
		</div>
		<?php endif; ?>

		<p><?php self::button( 'delete', __( 'Delete this test', 'coyote-ab-testing-for-divi' ), $fields, 'button-link cabt-danger', __( 'Delete this test and all its results? Pages keep their content; any version classes left on them stop doing anything, so every version would show. End the test and tidy pages first.', 'coyote-ab-testing-for-divi' ) ); ?></p>
		<?php
	}

	private static function has_backups( $id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$values = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", CABT_Winner::BACKUP ) );
		foreach ( $values as $value ) {
			$value = maybe_unserialize( $value );
			if ( is_array( $value ) && isset( $value[ $id ] ) ) {
				return true;
			}
		}
		return false;
	}

	private static function render_clean_report() {
		$rows = get_transient( 'cabt_clean_' . get_current_user_id() );
		if ( ! is_array( $rows ) ) {
			return;
		}
		delete_transient( 'cabt_clean_' . get_current_user_id() );
		echo '<div class="cabt-box"><h2>' . esc_html__( 'Tidy-up report', 'coyote-ab-testing-for-divi' ) . '</h2><ul class="cabt-list">';
		foreach ( $rows as $row ) {
			$title = '' !== (string) $row['title'] ? $row['title'] : __( '(no title)', 'coyote-ab-testing-for-divi' );
			echo '<li>' . ( empty( $row['link'] ) ? esc_html( $title ) : '<a href="' . esc_url( $row['link'] ) . '">' . esc_html( $title ) . '</a>' );
			echo empty( $row['where'] ) ? ': ' : ' <span class="description">(' . esc_html( $row['where'] ) . ')</span>: ';
			if ( $row['leftover'] ) {
				esc_html_e( 'some test classes couldn\'t be removed automatically (older Divi 4 content, perhaps). Open the page in Divi and remove them by hand.', 'coyote-ab-testing-for-divi' );
			} elseif ( $row['saved'] ) {
				/* translators: %d: number of blocks removed. */
				echo esc_html( sprintf( _n( '%d part removed and saved.', '%d parts removed and saved.', $row['removed'], 'coyote-ab-testing-for-divi' ), $row['removed'] ) );
			} else {
				esc_html_e( 'nothing needed changing.', 'coyote-ab-testing-for-divi' );
			}
			echo '</li>';
		}
		echo '</ul></div>';
	}
}
