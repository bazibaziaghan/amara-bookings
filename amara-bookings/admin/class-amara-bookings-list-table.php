<?php
/**
 * Bookings table for wp-admin, built on core's WP_List_Table.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_Bookings_List_Table
 */
class Amara_Bookings_List_Table extends WP_List_Table {

	/**
	 * Booking data access.
	 *
	 * @var Amara_Booking_Repository
	 */
	private $repository;

	/**
	 * Constructor. "plural" becomes the bulk nonce action: bulk-bookings.
	 *
	 * @param Amara_Booking_Repository $repository Data access.
	 */
	public function __construct( Amara_Booking_Repository $repository ) {
		$this->repository = $repository;
		parent::__construct(
			array(
				'singular' => 'booking',
				'plural'   => 'bookings',
				'ajax'     => false,
			)
		);
	}

	/**
	 * Current filter values from the URL, sanitised.
	 *
	 * @return array { date, status }
	 */
	private function filters() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters.
		$date   = isset( $_GET['filter_date'] ) ? sanitize_text_field( wp_unslash( $_GET['filter_date'] ) ) : '';
		$status = isset( $_GET['filter_status'] ) ? sanitize_key( wp_unslash( $_GET['filter_status'] ) ) : '';
		// phpcs:enable
		return array(
			'date'   => preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ? $date : '',
			'status' => in_array( $status, Amara_Booking_Repository::STATUSES, true ) ? $status : '',
		);
	}

	/**
	 * Column keys and headings.
	 *
	 * @return array
	 */
	public function get_columns() {
		return array(
			'cb'       => '<input type="checkbox">',
			'customer' => __( 'Customer', 'amara-bookings' ),
			'service'  => __( 'Service', 'amara-bookings' ),
			'when'     => __( 'Date & time', 'amara-bookings' ),
			'status'   => __( 'Status', 'amara-bookings' ),
			'created'  => __( 'Booked on', 'amara-bookings' ),
		);
	}

	/**
	 * Bulk actions dropdown.
	 *
	 * @return array
	 */
	protected function get_bulk_actions() {
		return array(
			'mark_confirmed' => __( 'Mark as confirmed', 'amara-bookings' ),
			'mark_completed' => __( 'Mark as completed', 'amara-bookings' ),
			'mark_cancelled' => __( 'Mark as cancelled', 'amara-bookings' ),
		);
	}

	/**
	 * Load the rows for the current page and filters.
	 *
	 * @return void
	 */
	public function prepare_items() {
		$per_page = 20;
		$filters  = $this->filters();
		$result   = $this->repository->query(
			array(
				'date'     => $filters['date'],
				'status'   => $filters['status'],
				'per_page' => $per_page,
				'page'     => $this->get_pagenum(),
			)
		);

		$this->items           = $result['items'];
		$this->_column_headers = array( $this->get_columns(), array(), array(), 'customer' );
		$this->set_pagination_args(
			array(
				'total_items' => $result['total'],
				'per_page'    => $per_page,
			)
		);
	}

	/**
	 * Date + status filters above the table.
	 *
	 * @param string $which "top" or "bottom".
	 * @return void
	 */
	protected function extra_tablenav( $which ) {
		if ( 'top' !== $which ) {
			return;
		}
		$filters = $this->filters();
		?>
		<div class="alignleft actions amara-filters">
			<label class="screen-reader-text" for="amara-filter-date"><?php esc_html_e( 'Filter by date', 'amara-bookings' ); ?></label>
			<input type="date" id="amara-filter-date" name="filter_date" value="<?php echo esc_attr( $filters['date'] ); ?>">
			<label class="screen-reader-text" for="amara-filter-status"><?php esc_html_e( 'Filter by status', 'amara-bookings' ); ?></label>
			<select id="amara-filter-status" name="filter_status">
				<option value=""><?php esc_html_e( 'All statuses', 'amara-bookings' ); ?></option>
				<?php foreach ( Amara_Booking_Repository::status_labels() as $key => $label ) : ?>
					<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $filters['status'], $key ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php submit_button( __( 'Filter', 'amara-bookings' ), '', 'filter_action', false ); ?>
			<a class="button button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Amara_Bookings_Admin::SLUG . '&filter_date=' . wp_date( 'Y-m-d' ) ) ); ?>"><?php esc_html_e( 'Today', 'amara-bookings' ); ?></a>
			<?php if ( $filters['date'] || $filters['status'] ) : ?>
				<a class="button button-link" href="<?php echo esc_url( admin_url( 'admin.php?page=' . Amara_Bookings_Admin::SLUG ) ); ?>"><?php esc_html_e( 'Clear', 'amara-bookings' ); ?></a>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Checkbox column.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_cb( $item ) {
		return sprintf( '<input type="checkbox" name="booking[]" value="%d">', absint( $item['id'] ) );
	}

	/**
	 * Customer column with the row action links.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_customer( $item ) {
		$id      = absint( $item['id'] );
		$actions = array();
		$verbs   = array(
			'confirmed' => __( 'Confirm', 'amara-bookings' ),
			'completed' => __( 'Complete', 'amara-bookings' ),
			'cancelled' => __( 'Cancel', 'amara-bookings' ),
		);
		foreach ( $verbs as $status => $verb ) {
			if ( $status === $item['status'] ) {
				continue;
			}
			$url                = wp_nonce_url(
				add_query_arg(
					array(
						'page'         => Amara_Bookings_Admin::SLUG,
						'amara_action' => 'set_status',
						'booking_id'   => $id,
						'status'       => $status,
					),
					admin_url( 'admin.php' )
				),
				'amara_set_status_' . $id
			);
			$actions[ $status ] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $verb ) );
		}

		$out  = '<strong>' . esc_html( $item['customer_name'] ) . '</strong><br>';
		$out .= '<a href="' . esc_url( 'tel:' . preg_replace( '/[^\d+]/', '', $item['phone'] ) ) . '">' . esc_html( $item['phone'] ) . '</a>';
		if ( $item['email'] ) {
			$out .= '<br><a href="' . esc_url( 'mailto:' . $item['email'] ) . '">' . esc_html( $item['email'] ) . '</a>';
		}
		if ( $item['notes'] ) {
			$out .= '<br><em>' . esc_html( $item['notes'] ) . '</em>';
		}
		return $out . $this->row_actions( $actions );
	}

	/**
	 * Service name and price.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_service( $item ) {
		$id    = absint( $item['service_id'] );
		$title = get_the_title( $id );
		return esc_html( $title ? $title : __( '(deleted service)', 'amara-bookings' ) )
			. '<br><span class="description">' . esc_html( Amara_Service_CPT::format_price( Amara_Service_CPT::get_price( $id ) ) ) . '</span>';
	}

	/**
	 * Date and time range, with a "Today" badge.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_when( $item ) {
		$ts   = ( new DateTimeImmutable( $item['booking_date'] . ' 12:00', wp_timezone() ) )->getTimestamp();
		$time = Amara_Availability::label( Amara_Availability::to_minutes( $item['start_time'] ) )
			. ' – ' . Amara_Availability::label( Amara_Availability::to_minutes( $item['end_time'] ) );
		$out  = esc_html( wp_date( 'D j M Y', $ts ) );
		if ( wp_date( 'Y-m-d' ) === $item['booking_date'] ) {
			$out .= '<span class="amara-today">' . esc_html__( 'Today', 'amara-bookings' ) . '</span>';
		}
		return $out . '<br>' . esc_html( $time );
	}

	/**
	 * Status badge.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_status( $item ) {
		$labels = Amara_Booking_Repository::status_labels();
		$status = isset( $labels[ $item['status'] ] ) ? $item['status'] : 'pending';
		return sprintf( '<span class="amara-status amara-status--%1$s">%2$s</span>', esc_attr( $status ), esc_html( $labels[ $status ] ) );
	}

	/**
	 * When the booking was made.
	 *
	 * @param array $item Row.
	 * @return string
	 */
	protected function column_created( $item ) {
		return esc_html( mysql2date( 'j M Y, g:i a', $item['created_at'] ) );
	}

	/**
	 * Fallback for unknown columns.
	 *
	 * @param array  $item        Row.
	 * @param string $column_name Column.
	 * @return string
	 */
	protected function column_default( $item, $column_name ) {
		return isset( $item[ $column_name ] ) ? esc_html( $item[ $column_name ] ) : '';
	}

	/**
	 * Empty-state text.
	 *
	 * @return void
	 */
	public function no_items() {
		esc_html_e( 'No bookings found.', 'amara-bookings' );
	}
}
