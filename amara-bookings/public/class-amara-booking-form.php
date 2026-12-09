<?php
/**
 * [amara_booking_form] shortcode and the front-end assets.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_Booking_Form
 */
class Amara_Booking_Form {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'init', array( $this, 'register_assets' ) );
		add_shortcode( 'amara_booking_form', array( $this, 'render' ) );
	}

	/**
	 * Register (not enqueue) CSS/JS. They are only enqueued on pages that use
	 * a shortcode or the Elementor card, which keeps every other page light.
	 *
	 * @return void
	 */
	public function register_assets() {
		wp_register_style( 'amara-public', AMARA_BOOKINGS_URL . 'public/css/amara-public.css', array(), AMARA_BOOKINGS_VERSION );
		wp_register_script(
			'amara-booking-form',
			AMARA_BOOKINGS_URL . 'public/js/amara-booking-form.js',
			array(),
			AMARA_BOOKINGS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Published services grouped by category, for the <select>.
	 *
	 * @return array[] Each: { label, services: WP_Post[] }.
	 */
	public static function grouped_services() {
		$groups = array();
		$terms  = get_terms(
			array(
				'taxonomy'   => Amara_Service_CPT::TAXONOMY,
				'hide_empty' => true,
				'orderby'    => 'term_id',
			)
		);
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$groups[] = array(
					'label'    => $term->name,
					'slug'     => $term->slug,
					'services' => get_posts(
						array(
							'post_type'      => Amara_Service_CPT::POST_TYPE,
							'posts_per_page' => -1,
							'orderby'        => 'menu_order title',
							'order'          => 'ASC',
							'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
								array(
									'taxonomy' => Amara_Service_CPT::TAXONOMY,
									'terms'    => $term->term_id,
								),
							),
						)
					),
				);
			}
		}

		$uncategorised = get_posts(
			array(
				'post_type'      => Amara_Service_CPT::POST_TYPE,
				'posts_per_page' => -1,
				'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
					array(
						'taxonomy' => Amara_Service_CPT::TAXONOMY,
						'operator' => 'NOT EXISTS',
					),
				),
			)
		);
		if ( $uncategorised ) {
			$groups[] = array(
				'label'    => __( 'Other', 'amara-bookings' ),
				'slug'     => 'other',
				'services' => $uncategorised,
			);
		}

		return $groups;
	}

	/**
	 * Shortcode output.
	 *
	 * @return string
	 */
	public function render() {
		wp_enqueue_style( 'amara-public' );
		wp_enqueue_script( 'amara-booking-form' );

		$today  = new DateTimeImmutable( 'today', wp_timezone() );
		$config = array(
			'availabilityUrl' => esc_url_raw( rest_url( Amara_REST_Controller::ROUTE_NAMESPACE . '/availability' ) ),
			'bookingsUrl'     => esc_url_raw( rest_url( Amara_REST_Controller::ROUTE_NAMESPACE . '/bookings' ) ),
			'nonce'           => wp_create_nonce( 'wp_rest' ),
			'today'           => $today->format( 'Y-m-d' ),
			'closedDays'      => Amara_Settings::closed_js_days(),
			'i18n'            => array(
				'pick'     => __( 'Choose a service and a date to see free times.', 'amara-bookings' ),
				'loading'  => __( 'Checking free times…', 'amara-bookings' ),
				'closed'   => __( 'We are closed on this day. Please pick another date.', 'amara-bookings' ),
				'past'     => __( 'That date has already passed.', 'amara-bookings' ),
				'none'     => __( 'No free times left on this day. Please try another date.', 'amara-bookings' ),
				'noSlot'   => __( 'Please choose a time.', 'amara-bookings' ),
				'error'    => __( 'Something went wrong. Please try again.', 'amara-bookings' ),
				'sending'  => __( 'Booking…', 'amara-bookings' ),
				'submit'   => __( 'Confirm booking', 'amara-bookings' ),
				'required' => __( 'Please fill in your name, phone and email.', 'amara-bookings' ),
			),
		);
		wp_add_inline_script( 'amara-booking-form', 'window.amaraBooking = ' . wp_json_encode( $config ) . ';', 'before' );

		// Pre-select a service from ?service=ID (set by the Book Now buttons). Read-only, so no nonce.
		$selected = isset( $_GET['service'] ) ? absint( wp_unslash( $_GET['service'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$groups   = self::grouped_services();

		ob_start();
		?>
		<div class="amara-booking" data-amara-booking>
			<form class="amara-booking__form" novalidate>
				<fieldset class="amara-step">
					<legend><span class="amara-step__num">1</span><?php esc_html_e( 'Choose a service', 'amara-bookings' ); ?></legend>
					<label class="screen-reader-text" for="amara-service"><?php esc_html_e( 'Service', 'amara-bookings' ); ?></label>
					<select id="amara-service" name="service_id" required>
						<option value=""><?php esc_html_e( 'Select a service…', 'amara-bookings' ); ?></option>
						<?php foreach ( $groups as $group ) : ?>
							<optgroup label="<?php echo esc_attr( $group['label'] ); ?>">
								<?php foreach ( $group['services'] as $service ) : ?>
									<option value="<?php echo esc_attr( $service->ID ); ?>" <?php selected( $selected, $service->ID ); ?>>
										<?php
										echo esc_html(
											sprintf(
												/* translators: 1: service, 2: minutes, 3: price. */
												__( '%1$s · %2$d min · %3$s', 'amara-bookings' ),
												get_the_title( $service ),
												Amara_Service_CPT::get_duration( $service->ID ),
												Amara_Service_CPT::format_price( Amara_Service_CPT::get_price( $service->ID ) )
											)
										);
										?>
									</option>
								<?php endforeach; ?>
							</optgroup>
						<?php endforeach; ?>
					</select>
				</fieldset>

				<fieldset class="amara-step">
					<legend><span class="amara-step__num">2</span><?php esc_html_e( 'Pick a date', 'amara-bookings' ); ?></legend>
					<label class="screen-reader-text" for="amara-date"><?php esc_html_e( 'Date', 'amara-bookings' ); ?></label>
					<input type="date" id="amara-date" name="date" required
						min="<?php echo esc_attr( $today->format( 'Y-m-d' ) ); ?>"
						max="<?php echo esc_attr( $today->modify( '+' . Amara_Availability::MAX_DAYS_AHEAD . ' days' )->format( 'Y-m-d' ) ); ?>">
				</fieldset>

				<fieldset class="amara-step">
					<legend><span class="amara-step__num">3</span><?php esc_html_e( 'Choose a time', 'amara-bookings' ); ?></legend>
					<div class="amara-slots" data-amara-slots aria-live="polite">
						<p class="amara-hint"><?php esc_html_e( 'Choose a service and a date to see free times.', 'amara-bookings' ); ?></p>
					</div>
				</fieldset>

				<fieldset class="amara-step">
					<legend><span class="amara-step__num">4</span><?php esc_html_e( 'Your details', 'amara-bookings' ); ?></legend>
					<p class="amara-field">
						<label for="amara-name"><?php esc_html_e( 'Full name', 'amara-bookings' ); ?></label>
						<input type="text" id="amara-name" name="customer_name" autocomplete="name" maxlength="100" required>
					</p>
					<p class="amara-field">
						<label for="amara-phone"><?php esc_html_e( 'Phone (WhatsApp)', 'amara-bookings' ); ?></label>
						<input type="tel" id="amara-phone" name="phone" autocomplete="tel" inputmode="tel" placeholder="0803 000 0000" maxlength="20" required>
					</p>
					<p class="amara-field">
						<label for="amara-email"><?php esc_html_e( 'Email', 'amara-bookings' ); ?></label>
						<input type="email" id="amara-email" name="email" autocomplete="email" maxlength="100" required>
					</p>
					<p class="amara-field">
						<label for="amara-notes"><?php esc_html_e( 'Notes (optional)', 'amara-bookings' ); ?></label>
						<textarea id="amara-notes" name="notes" rows="3" maxlength="500"></textarea>
					</p>
					<div class="amara-hp" aria-hidden="true">
						<label for="amara-website"><?php esc_html_e( 'Leave this empty', 'amara-bookings' ); ?></label>
						<input type="text" id="amara-website" name="website" tabindex="-1" autocomplete="off">
					</div>
				</fieldset>

				<p class="amara-error" data-amara-error role="alert" hidden></p>
				<button type="submit" class="amara-btn amara-btn--block"><?php esc_html_e( 'Confirm booking', 'amara-bookings' ); ?></button>
			</form>

			<div class="amara-confirmation" data-amara-confirmation tabindex="-1" hidden>
				<p class="amara-confirmation__badge"><?php esc_html_e( 'Booking received', 'amara-bookings' ); ?></p>
				<h3 class="amara-confirmation__title"><?php esc_html_e( 'See you soon!', 'amara-bookings' ); ?></h3>
				<dl class="amara-summary">
					<dt><?php esc_html_e( 'Reference', 'amara-bookings' ); ?></dt><dd data-field="reference"></dd>
					<dt><?php esc_html_e( 'Service', 'amara-bookings' ); ?></dt><dd data-field="service"></dd>
					<dt><?php esc_html_e( 'Date', 'amara-bookings' ); ?></dt><dd data-field="date_label"></dd>
					<dt><?php esc_html_e( 'Time', 'amara-bookings' ); ?></dt><dd data-field="time_label"></dd>
					<dt><?php esc_html_e( 'Price', 'amara-bookings' ); ?></dt><dd data-field="price"></dd>
				</dl>
				<a class="amara-btn amara-btn--whatsapp amara-btn--block" data-amara-whatsapp href="#" target="_blank" rel="noopener noreferrer">
					<?php esc_html_e( 'Send to the salon on WhatsApp', 'amara-bookings' ); ?>
				</a>
				<p class="amara-hint"><?php esc_html_e( 'Your booking is pending until the salon confirms it. We have emailed you the details.', 'amara-bookings' ); ?></p>
			</div>
		</div>
		<?php
		return (string) ob_get_clean();
	}
}
