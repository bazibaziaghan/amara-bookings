<?php
/**
 * Elementor integration: widget category + widget registration.
 *
 * These hooks only fire when Elementor is active, so the plugin still works
 * (shortcodes, admin, REST) without Elementor installed.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_Elementor
 */
class Amara_Elementor {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'elementor/elements/categories_registered', array( $this, 'register_category' ) );
		add_action( 'elementor/widgets/register', array( $this, 'register_widgets' ) );
	}

	/**
	 * Add an "Amara Beauty Lounge" group to the Elementor widget panel.
	 *
	 * @param \Elementor\Elements_Manager $elements_manager Manager.
	 * @return void
	 */
	public function register_category( $elements_manager ) {
		$elements_manager->add_category(
			'amara',
			array(
				'title' => __( 'Amara Beauty Lounge', 'amara-bookings' ),
				'icon'  => 'eicon-price-list',
			)
		);
	}

	/**
	 * Load and register our widget class. The file is required here, not at
	 * the top, because it extends \Elementor\Widget_Base, which only exists
	 * once Elementor has loaded.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Manager.
	 * @return void
	 */
	public function register_widgets( $widgets_manager ) {
		require_once AMARA_BOOKINGS_PATH . 'elementor/widgets/class-amara-book-now-card-widget.php';
		$widgets_manager->register( new Amara_Book_Now_Card_Widget() );
	}
}
