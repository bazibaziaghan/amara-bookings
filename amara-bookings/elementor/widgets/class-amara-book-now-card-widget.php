<?php
/**
 * Elementor widget: "Amara Book Now Card".
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

use Elementor\Controls_Manager;
use Elementor\Group_Control_Typography;
use Elementor\Widget_Base;

/**
 * Class Amara_Book_Now_Card_Widget
 *
 * Shows one service (image, category, name, excerpt, duration, price) and a
 * button to the booking page with that service pre-selected.
 */
class Amara_Book_Now_Card_Widget extends Widget_Base {

	/**
	 * Machine name, stored in the page's Elementor data.
	 *
	 * @return string
	 */
	public function get_name() {
		return 'amara_book_now_card';
	}

	/**
	 * Name shown in the widget panel.
	 *
	 * @return string
	 */
	public function get_title() {
		return __( 'Amara Book Now Card', 'amara-bookings' );
	}

	/**
	 * Panel icon (an Elementor icon class).
	 *
	 * @return string
	 */
	public function get_icon() {
		return 'eicon-price-table';
	}

	/**
	 * Panel group.
	 *
	 * @return array
	 */
	public function get_categories() {
		return array( 'amara' );
	}

	/**
	 * Search words for the panel.
	 *
	 * @return array
	 */
	public function get_keywords() {
		return array( 'amara', 'booking', 'service', 'price', 'book' );
	}

	/**
	 * Stylesheet Elementor must load on pages that use this widget.
	 *
	 * @return array
	 */
	public function get_style_depends() {
		return array( 'amara-public' );
	}

	/**
	 * Service ID → title, for the select control.
	 *
	 * @return array
	 */
	private function service_options() {
		$options = array();
		$posts   = get_posts(
			array(
				'post_type'      => Amara_Service_CPT::POST_TYPE,
				'posts_per_page' => 100,
				'orderby'        => 'title',
				'order'          => 'ASC',
			)
		);
		foreach ( $posts as $post ) {
			$options[ (string) $post->ID ] = get_the_title( $post );
		}
		return $options;
	}

	/**
	 * Editor controls: Content tab (service, button text, excerpt) and
	 * Style tab (colours, title typography). "selectors" make Elementor
	 * write the CSS, so no PHP is needed for styling.
	 *
	 * @return void
	 */
	protected function register_controls() {
		$this->start_controls_section(
			'section_content',
			array(
				'label' => __( 'Service', 'amara-bookings' ),
				'tab'   => Controls_Manager::TAB_CONTENT,
			)
		);

		$options = $this->service_options();
		$this->add_control(
			'service_id',
			array(
				'label'   => __( 'Service', 'amara-bookings' ),
				'type'    => Controls_Manager::SELECT,
				'options' => $options,
				'default' => $options ? (string) array_key_first( $options ) : '',
			)
		);

		$this->add_control(
			'button_text',
			array(
				'label'   => __( 'Button text', 'amara-bookings' ),
				'type'    => Controls_Manager::TEXT,
				'default' => __( 'Book now', 'amara-bookings' ),
			)
		);

		$this->add_control(
			'show_excerpt',
			array(
				'label'        => __( 'Show description', 'amara-bookings' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->add_control(
			'show_image',
			array(
				'label'        => __( 'Show featured image', 'amara-bookings' ),
				'type'         => Controls_Manager::SWITCHER,
				'return_value' => 'yes',
				'default'      => 'yes',
			)
		);

		$this->end_controls_section();

		$this->start_controls_section(
			'section_style',
			array(
				'label' => __( 'Card', 'amara-bookings' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);

		$this->add_control(
			'card_background',
			array(
				'label'     => __( 'Background', 'amara-bookings' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .amara-card' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_control(
			'button_background',
			array(
				'label'     => __( 'Button colour', 'amara-bookings' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .amara-btn' => 'background-color: {{VALUE}};' ),
			)
		);

		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'label'    => __( 'Title typography', 'amara-bookings' ),
				'selector' => '{{WRAPPER}} .amara-card__title',
			)
		);

		$this->end_controls_section();
	}

	/**
	 * Front-end (and editor preview) HTML. Everything is escaped.
	 *
	 * @return void
	 */
	protected function render() {
		$settings   = $this->get_settings_for_display();
		$service_id = absint( $settings['service_id'] );
		$service    = $service_id ? get_post( $service_id ) : null;

		if ( ! $service || Amara_Service_CPT::POST_TYPE !== $service->post_type || 'publish' !== $service->post_status ) {
			if ( \Elementor\Plugin::$instance->editor->is_edit_mode() ) {
				echo '<div class="amara-card__notice">' . esc_html__( 'Choose a published service in the widget settings.', 'amara-bookings' ) . '</div>';
			}
			return;
		}

		$terms    = get_the_terms( $service, Amara_Service_CPT::TAXONOMY );
		$category = ( $terms && ! is_wp_error( $terms ) ) ? $terms[0]->name : '';
		$url      = add_query_arg( 'service', $service_id, Amara_Settings::booking_page_url() );
		$button   = '' !== trim( (string) $settings['button_text'] ) ? $settings['button_text'] : __( 'Book now', 'amara-bookings' );
		?>
		<article class="amara-card">
			<?php if ( 'yes' === $settings['show_image'] && has_post_thumbnail( $service ) ) : ?>
				<div class="amara-card__media"><?php echo get_the_post_thumbnail( $service, 'medium_large', array( 'loading' => 'lazy' ) ); ?></div>
			<?php endif; ?>
			<div class="amara-card__body">
				<?php if ( $category ) : ?>
					<p class="amara-card__category"><?php echo esc_html( $category ); ?></p>
				<?php endif; ?>
				<h3 class="amara-card__title"><?php echo esc_html( get_the_title( $service ) ); ?></h3>
				<?php if ( 'yes' === $settings['show_excerpt'] && has_excerpt( $service ) ) : ?>
					<p class="amara-card__excerpt"><?php echo esc_html( get_the_excerpt( $service ) ); ?></p>
				<?php endif; ?>
				<div class="amara-card__meta">
					<span class="amara-card__duration">
						<?php
						/* translators: %d: minutes. */
						echo esc_html( sprintf( __( '%d min', 'amara-bookings' ), Amara_Service_CPT::get_duration( $service_id ) ) );
						?>
					</span>
					<span class="amara-card__price"><?php echo esc_html( Amara_Service_CPT::format_price( Amara_Service_CPT::get_price( $service_id ) ) ); ?></span>
				</div>
				<a class="amara-btn amara-btn--block" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $button ); ?></a>
			</div>
		</article>
		<?php
	}
}
