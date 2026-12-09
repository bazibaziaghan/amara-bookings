<?php
/**
 * Settings screen (Amara Bookings → Settings), built with the Settings API.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_Settings_Page
 */
class Amara_Settings_Page {

	/** Page slug. */
	const SLUG = 'amara-settings';

	/** Settings group used by settings_fields() / options.php. */
	const GROUP = 'amara_settings_group';

	/**
	 * Hooks. Priority 20 so the parent menu already exists.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'add_page' ), 20 );
		add_action( 'admin_init', array( $this, 'register_setting' ) );
	}

	/**
	 * Add the submenu page.
	 *
	 * @return void
	 */
	public function add_page() {
		add_submenu_page(
			Amara_Bookings_Admin::SLUG,
			__( 'Booking Settings', 'amara-bookings' ),
			__( 'Settings', 'amara-bookings' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	/**
	 * Register the option with its sanitize callback.
	 *
	 * options.php then handles the nonce (from settings_fields()), checks the
	 * manage_options capability and runs Amara_Settings::sanitize() for us.
	 *
	 * @return void
	 */
	public function register_setting() {
		register_setting(
			self::GROUP,
			Amara_Settings::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( 'Amara_Settings', 'sanitize' ),
			)
		);
	}

	/**
	 * Print the form.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change these settings.', 'amara-bookings' ), 403 );
		}

		$s    = Amara_Settings::all();
		$name = Amara_Settings::OPTION;
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Booking Settings', 'amara-bookings' ); ?></h1>
			<?php settings_errors( $name ); ?>
			<form method="post" action="options.php">
				<?php settings_fields( self::GROUP ); ?>

				<h2><?php esc_html_e( 'Opening hours', 'amara-bookings' ); ?></h2>
				<table class="widefat striped" style="max-width:640px">
					<thead><tr>
						<th><?php esc_html_e( 'Day', 'amara-bookings' ); ?></th>
						<th><?php esc_html_e( 'Closed', 'amara-bookings' ); ?></th>
						<th><?php esc_html_e( 'Opens', 'amara-bookings' ); ?></th>
						<th><?php esc_html_e( 'Closes', 'amara-bookings' ); ?></th>
					</tr></thead>
					<tbody>
					<?php foreach ( Amara_Settings::days() as $day => $label ) : ?>
						<?php
						$row  = $s['hours'][ $day ];
						$base = $name . '[hours][' . $day . ']';
						?>
						<tr>
							<th scope="row"><?php echo esc_html( $label ); ?></th>
							<td><input type="checkbox" name="<?php echo esc_attr( $base . '[closed]' ); ?>" value="1" <?php checked( $row['closed'], 1 ); ?> aria-label="<?php echo esc_attr( sprintf( /* translators: %s: day. */ __( 'Closed on %s', 'amara-bookings' ), $label ) ); ?>"></td>
							<td><input type="time" name="<?php echo esc_attr( $base . '[open]' ); ?>" value="<?php echo esc_attr( $row['open'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: day. */ __( '%s opening time', 'amara-bookings' ), $label ) ); ?>"></td>
							<td><input type="time" name="<?php echo esc_attr( $base . '[close]' ); ?>" value="<?php echo esc_attr( $row['close'] ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: day. */ __( '%s closing time', 'amara-bookings' ), $label ) ); ?>"></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>

				<h2><?php esc_html_e( 'Booking options', 'amara-bookings' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="amara-interval"><?php esc_html_e( 'Slot interval', 'amara-bookings' ); ?></label></th>
						<td>
							<select id="amara-interval" name="<?php echo esc_attr( $name . '[slot_interval]' ); ?>">
								<?php foreach ( Amara_Settings::INTERVALS as $minutes ) : ?>
									<option value="<?php echo esc_attr( $minutes ); ?>" <?php selected( (int) $s['slot_interval'], $minutes ); ?>>
										<?php
										/* translators: %d: minutes. */
										echo esc_html( sprintf( __( 'Every %d minutes', 'amara-bookings' ), $minutes ) );
										?>
									</option>
								<?php endforeach; ?>
							</select>
							<p class="description"><?php esc_html_e( 'How often a new start time is offered.', 'amara-bookings' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="amara-whatsapp"><?php esc_html_e( 'Salon WhatsApp number', 'amara-bookings' ); ?></label></th>
						<td>
							<input type="text" id="amara-whatsapp" class="regular-text" inputmode="numeric" name="<?php echo esc_attr( $name . '[whatsapp]' ); ?>" value="<?php echo esc_attr( $s['whatsapp'] ); ?>">
							<p class="description"><?php esc_html_e( 'International format, digits only, e.g. 2348031234567.', 'amara-bookings' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="amara-email"><?php esc_html_e( 'Notification email', 'amara-bookings' ); ?></label></th>
						<td><input type="email" id="amara-email" class="regular-text" name="<?php echo esc_attr( $name . '[notify_email]' ); ?>" value="<?php echo esc_attr( $s['notify_email'] ); ?>"></td>
					</tr>
					<tr>
						<th scope="row"><label for="amara-page"><?php esc_html_e( 'Booking page', 'amara-bookings' ); ?></label></th>
						<td>
							<?php
							wp_dropdown_pages(
								array(
									'name'              => esc_attr( $name . '[booking_page]' ),
									'id'                => 'amara-page',
									'selected'          => absint( $s['booking_page'] ),
									'show_option_none'  => esc_html__( '— Select —', 'amara-bookings' ),
									'option_none_value' => '0',
								)
							);
							?>
							<p class="description"><?php esc_html_e( 'The page with the [amara_booking_form] shortcode. "Book" buttons link here.', 'amara-bookings' ); ?></p>
						</td>
					</tr>
				</table>

				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}
}
