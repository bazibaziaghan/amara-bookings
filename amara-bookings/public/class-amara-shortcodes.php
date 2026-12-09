<?php
/**
 * Display shortcodes used by the Elementor pages:
 * [amara_services_menu] and [amara_opening_hours].
 *
 * Prices and hours come from the plugin, so the salon edits them in one
 * place and every page stays in sync.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_Shortcodes
 */
class Amara_Shortcodes {

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_shortcode( 'amara_services_menu', array( $this, 'services_menu' ) );
		add_shortcode( 'amara_opening_hours', array( $this, 'opening_hours' ) );
	}

	/**
	 * Price list grouped by category, each service with a Book link.
	 *
	 * @param array|string $atts Shortcode attributes: category (slug, optional).
	 * @return string
	 */
	public function services_menu( $atts ) {
		$atts = shortcode_atts( array( 'category' => '' ), $atts, 'amara_services_menu' );
		wp_enqueue_style( 'amara-public' );

		$book_url = Amara_Settings::booking_page_url();
		$only     = sanitize_title( $atts['category'] );

		ob_start();
		echo '<div class="amara-menu">';
		foreach ( Amara_Booking_Form::grouped_services() as $group ) {
			if ( '' !== $only && $only !== $group['slug'] ) {
				continue;
			}
			?>
			<section class="amara-menu__group" id="<?php echo esc_attr( 'menu-' . $group['slug'] ); ?>" style="<?php echo esc_attr( '--amara-rows:' . ( count( $group['services'] ) + 1 ) ); ?>">
				<h2 class="amara-menu__heading"><?php echo esc_html( $group['label'] ); ?></h2>
				<ul class="amara-menu__list">
					<?php foreach ( $group['services'] as $service ) : ?>
						<li class="amara-menu__item">
							<div class="amara-menu__info">
								<h3 class="amara-menu__name"><?php echo esc_html( get_the_title( $service ) ); ?></h3>
								<?php if ( has_excerpt( $service ) ) : ?>
									<p class="amara-menu__desc"><?php echo esc_html( get_the_excerpt( $service ) ); ?></p>
								<?php endif; ?>
								<p class="amara-menu__duration">
									<?php
									/* translators: %d: minutes. */
									echo esc_html( sprintf( __( '%d min', 'amara-bookings' ), Amara_Service_CPT::get_duration( $service->ID ) ) );
									?>
								</p>
							</div>
							<div class="amara-menu__side">
								<span class="amara-menu__price"><?php echo esc_html( Amara_Service_CPT::format_price( Amara_Service_CPT::get_price( $service->ID ) ) ); ?></span>
								<a class="amara-btn amara-btn--small" href="<?php echo esc_url( add_query_arg( 'service', $service->ID, $book_url ) ); ?>">
									<?php esc_html_e( 'Book', 'amara-bookings' ); ?>
									<span class="screen-reader-text"><?php echo esc_html( get_the_title( $service ) ); ?></span>
								</a>
							</div>
						</li>
					<?php endforeach; ?>
				</ul>
			</section>
			<?php
		}
		echo '</div>';
		return (string) ob_get_clean();
	}

	/**
	 * Opening hours table, today's row highlighted.
	 *
	 * @return string
	 */
	public function opening_hours() {
		wp_enqueue_style( 'amara-public' );

		$hours = Amara_Settings::get( 'hours' );
		$today = strtolower( wp_date( 'D' ) );

		ob_start();
		?>
		<table class="amara-hours">
			<tbody>
			<?php foreach ( Amara_Settings::days() as $key => $label ) : ?>
				<?php $row = $hours[ $key ]; ?>
				<tr class="<?php echo esc_attr( $key === $today ? 'is-today' : '' ); ?>">
					<th scope="row"><?php echo esc_html( $label ); ?></th>
					<td>
						<?php
						if ( ! empty( $row['closed'] ) ) {
							esc_html_e( 'Closed', 'amara-bookings' );
						} else {
							echo esc_html(
								Amara_Availability::label( Amara_Availability::to_minutes( $row['open'] ) )
								. ' – '
								. Amara_Availability::label( Amara_Availability::to_minutes( $row['close'] ) )
							);
						}
						?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
		<?php
		return (string) ob_get_clean();
	}
}
