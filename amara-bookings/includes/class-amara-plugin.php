<?php
/**
 * Main plugin class: loads files and wires each feature into WordPress.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_Plugin
 *
 * Singleton "conductor". It does no feature work itself; it loads the
 * feature classes, builds them with their dependencies and asks each one
 * to register its hooks.
 */
final class Amara_Plugin {

	/**
	 * The one and only instance.
	 *
	 * @var Amara_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Services feature (custom post type + meta).
	 *
	 * @var Amara_Service_CPT
	 */
	public $services;

	/**
	 * All SQL for the bookings table.
	 *
	 * @var Amara_Booking_Repository
	 */
	public $repository;

	/**
	 * Free-slot calculator.
	 *
	 * @var Amara_Availability
	 */
	public $availability;

	/**
	 * Emails + WhatsApp links.
	 *
	 * @var Amara_Notifier
	 */
	public $notifier;

	/**
	 * Get (and on first call, create) the plugin instance.
	 *
	 * @return Amara_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Private so nobody can call `new Amara_Plugin()` and boot it twice.
	 */
	private function __construct() {
		self::load_dependencies();

		// Create / update the tables if the stored schema version is old.
		Amara_Activator::maybe_upgrade();

		$this->services     = new Amara_Service_CPT();
		$this->repository   = new Amara_Booking_Repository();
		$this->availability = new Amara_Availability( $this->repository );
		$this->notifier     = new Amara_Notifier();

		$this->services->register_hooks();
		( new Amara_REST_Controller( $this->availability, $this->repository, $this->notifier ) )->register_hooks();
		( new Amara_Booking_Form() )->register_hooks();
		( new Amara_Shortcodes() )->register_hooks();
		( new Amara_Elementor() )->register_hooks();

		if ( is_admin() ) {
			( new Amara_Bookings_Admin( $this->repository ) )->register_hooks();
			( new Amara_Settings_Page() )->register_hooks();
		}
	}

	/**
	 * Require every class file. Static so activate() can call it too.
	 *
	 * @return void
	 */
	public static function load_dependencies() {
		$files = array(
			'includes/class-amara-settings.php',
			'includes/class-amara-activator.php',
			'includes/class-amara-service-cpt.php',
			'includes/class-amara-booking-repository.php',
			'includes/class-amara-availability.php',
			'includes/class-amara-notifier.php',
			'includes/class-amara-rest-controller.php',
			'public/class-amara-booking-form.php',
			'public/class-amara-shortcodes.php',
			'elementor/class-amara-elementor.php',
			'admin/class-amara-bookings-admin.php',
			'admin/class-amara-settings-page.php',
		);
		foreach ( $files as $file ) {
			require_once AMARA_BOOKINGS_PATH . $file;
		}
	}

	/**
	 * Runs once when the plugin is activated.
	 *
	 * @return void
	 */
	public static function activate() {
		self::load_dependencies();
		Amara_Activator::activate();

		// Register the post type before flushing so /service/ URLs are included.
		$services = new Amara_Service_CPT();
		$services->register_post_type();
		$services->register_taxonomy();
		flush_rewrite_rules();
	}

	/**
	 * Runs once when the plugin is deactivated. Data is kept.
	 *
	 * @return void
	 */
	public static function deactivate() {
		unregister_post_type( 'amara_service' );
		flush_rewrite_rules();
	}
}
