<?php
/**
 * Plugin Name:       Amara Bookings
 * Plugin URI:        https://github.com/bazibaziaghan/amara-bookings
 * Description:       Appointment booking for Amara Beauty Lounge: services, live availability, bookings admin and an Elementor widget.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            bazibaziaghan
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       amara-bookings
 *
 * @package Amara_Bookings
 */

// Stop the file running if someone opens it directly in the browser.
defined( 'ABSPATH' ) || exit;

/*
 * Constants used everywhere else in the plugin, so no other file has to
 * work out paths or versions for itself.
 */
define( 'AMARA_BOOKINGS_VERSION', '1.0.0' );
define( 'AMARA_BOOKINGS_FILE', __FILE__ );
define( 'AMARA_BOOKINGS_PATH', plugin_dir_path( __FILE__ ) );
define( 'AMARA_BOOKINGS_URL', plugin_dir_url( __FILE__ ) );

require_once AMARA_BOOKINGS_PATH . 'includes/class-amara-plugin.php';

/**
 * Return the single plugin instance.
 *
 * A short global accessor, so other code (and you, in a debugger) can reach
 * the plugin with amara_bookings() instead of Amara_Plugin::instance().
 *
 * @return Amara_Plugin
 */
function amara_bookings() {
	return Amara_Plugin::instance();
}

// Boot the plugin once WordPress has loaded every active plugin.
add_action( 'plugins_loaded', 'amara_bookings' );

// Activation / deactivation must be registered from the main plugin file.
register_activation_hook( __FILE__, array( 'Amara_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Amara_Plugin', 'deactivate' ) );
