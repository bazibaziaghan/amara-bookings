<?php
/**
 * Admin "Amara Bookings" menu and the bookings screen controller.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_Bookings_Admin
 */
class Amara_Bookings_Admin {

	/** Menu slug of the bookings screen (also the parent menu). */
	const SLUG = 'amara-bookings';

	/** Capability required for everything in this menu. */
	const CAPABILITY = 'manage_options';

	/**
	 * Booking data access.
	 *
	 * @var Amara_Booking_Repository
	 */
	private $repository;

	/**
	 * Constructor.
	 *
	 * @param Amara_Booking_Repository $repository Data access.
	 */
	public function __construct( Amara_Booking_Repository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_head', array( $this, 'print_styles' ) );
	}

	/**
	 * Add the top-level menu. "load-{$hook}" runs before any HTML is sent,
	 * which is where we process actions so we can redirect afterwards.
	 *
	 * @return void
	 */
	public function add_menu() {
		$hook = add_menu_page(
			__( 'Bookings', 'amara-bookings' ),
			__( 'Amara Bookings', 'amara-bookings' ),
			self::CAPABILITY,
			self::SLUG,
			array( $this, 'render' ),
			'dashicons-calendar-alt',
			26
		);
		add_submenu_page( self::SLUG, __( 'Bookings', 'amara-bookings' ), __( 'All Bookings', 'amara-bookings' ), self::CAPABILITY, self::SLUG, array( $this, 'render' ) );
		add_action( 'load-' . $hook, array( $this, 'handle_actions' ) );
	}

	/**
	 * Create the list table (loads WP_List_Table only when needed).
	 *
	 * @return Amara_Bookings_List_Table
	 */
	private function table() {
		if ( ! class_exists( 'WP_List_Table' ) ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
		}
		require_once AMARA_BOOKINGS_PATH . 'admin/class-amara-bookings-list-table.php';
		return new Amara_Bookings_List_Table( $this->repository );
	}

	/**
	 * Status changes from row links and bulk actions.
	 *
	 * Each path: capability check → nonce check → sanitise → update → redirect.
	 * The redirect (Post/Redirect/Get) stops a browser refresh repeating it.
	 *
	 * @return void
	 */
	public function handle_actions() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage bookings.', 'amara-bookings' ), 403 );
		}

		$updated = 0;

		// Single row link: ?amara_action=set_status&booking_id=5&status=confirmed&_wpnonce=...
		if ( isset( $_GET['amara_action'], $_GET['booking_id'], $_GET['status'] ) && 'set_status' === $_GET['amara_action'] ) {
			$id = absint( $_GET['booking_id'] );
			check_admin_referer( 'amara_set_status_' . $id );
			$status = sanitize_key( wp_unslash( $_GET['status'] ) );
			if ( $this->repository->update_status( $id, $status ) ) {
				$updated = 1;
			}
		} else {
			// Bulk action from the checkbox column.
			$table  = $this->table();
			$action = $table->current_action();
			if ( $action && 0 === strpos( $action, 'mark_' ) && ! empty( $_GET['booking'] ) ) {
				check_admin_referer( 'bulk-bookings' );
				$status = sanitize_key( substr( $action, 5 ) );
				$ids    = array_map( 'absint', (array) wp_unslash( $_GET['booking'] ) );
				foreach ( $ids as $id ) {
					if ( $id && $this->repository->update_status( $id, $status ) ) {
						++$updated;
					}
				}
			} else {
				return;
			}
		}

		$args = array(
			'page'          => self::SLUG,
			'amara_updated' => $updated,
		);
		foreach ( array( 'filter_date', 'filter_status' ) as $key ) {
			if ( ! empty( $_GET[ $key ] ) ) {
				$args[ $key ] = sanitize_text_field( wp_unslash( $_GET[ $key ] ) );
			}
		}
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/**
	 * Print the bookings screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( self::CAPABILITY ) ) {
			wp_die( esc_html__( 'You are not allowed to manage bookings.', 'amara-bookings' ), 403 );
		}

		$table = $this->table();
		$table->prepare_items();
		$updated = isset( $_GET['amara_updated'] ) ? absint( $_GET['amara_updated'] ) : null; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php esc_html_e( 'Bookings', 'amara-bookings' ); ?></h1>
			<hr class="wp-header-end">
			<?php if ( null !== $updated ) : ?>
				<div class="notice notice-success is-dismissible"><p>
					<?php
					/* translators: %d: number of bookings. */
					echo esc_html( sprintf( _n( '%d booking updated.', '%d bookings updated.', $updated, 'amara-bookings' ), $updated ) );
					?>
				</p></div>
			<?php endif; ?>
			<form method="get">
				<input type="hidden" name="page" value="<?php echo esc_attr( self::SLUG ); ?>">
				<?php $table->display(); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Small status badge styles, only on our screen.
	 *
	 * @return void
	 */
	public function print_styles() {
		$screen = get_current_screen();
		if ( ! $screen || false === strpos( $screen->id, self::SLUG ) ) {
			return;
		}
		?>
		<style>
			.amara-status{display:inline-block;padding:2px 10px;border-radius:999px;font-weight:600;font-size:12px}
			.amara-status--pending{background:#fcf0d4;color:#7a5200}
			.amara-status--confirmed{background:#dcf1e3;color:#155d33}
			.amara-status--completed{background:#e3e8f4;color:#273b6b}
			.amara-status--cancelled{background:#f6e0dd;color:#8a1f12}
			.amara-today{display:inline-block;margin-left:6px;padding:1px 8px;border-radius:999px;background:#2b1a14;color:#fff;font-size:11px;font-weight:600}
			.amara-filters{display:inline-flex;gap:6px;align-items:center;flex-wrap:wrap}
		</style>
		<?php
	}
}
