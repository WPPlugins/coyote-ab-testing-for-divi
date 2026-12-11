<?php
/**
 * Plugin Name:       Coyote A/B Testing for Divi
 * Plugin URI:        https://wiredcoyotedigital.com/coyote-ab-testing-for-divi/
 * Description:       A/B and split testing for Divi 5. Test sections, rows and modules, see which version wins, then keep it. No outside service, no visitor limits.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            Wiredcoyote Digital
 * Author URI:        https://wiredcoyotedigital.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       coyote-ab-testing-for-divi
 */

defined( 'ABSPATH' ) || exit;

define( 'CABT_VERSION', '1.0.0' );
define( 'CABT_FILE', __FILE__ );
define( 'CABT_DIR', plugin_dir_path( __FILE__ ) );
define( 'CABT_URL', plugin_dir_url( __FILE__ ) );
define( 'CABT_OPTION', 'cabt_settings' );
define( 'CABT_TESTS', 'cabt_tests' );
define( 'CABT_DB_VERSION', '2' );

require_once CABT_DIR . 'includes/functions.php';
require_once CABT_DIR . 'includes/class-tests.php';
require_once CABT_DIR . 'includes/class-stats.php';
require_once CABT_DIR . 'includes/class-tracker.php';
require_once CABT_DIR . 'includes/class-frontend.php';
require_once CABT_DIR . 'includes/class-winner.php';
require_once CABT_DIR . 'includes/class-caches.php';
require_once CABT_DIR . 'includes/class-admin.php';

register_activation_hook( __FILE__, 'cabt_activate' );

add_action( 'plugins_loaded', 'cabt_boot' );

/**
 * Start each part of the plugin.
 */
function cabt_boot() {
	// Cheap check of one saved value; adds new database columns straight after
	// an update, including automatic updates, before anything is counted.
	cabt_maybe_upgrade();

	CABT_Tracker::init();
	CABT_Caches::init();
	CABT_Frontend::init();
	if ( is_admin() ) {
		CABT_Admin::init();
	}

	// Lets a separate add-on plugin extend this one.
	do_action( 'cabt_loaded' );
}
