<?php
/**
 * Booking repository: the only class that writes SQL for bookings.
 *
 * Every query goes through $wpdb->prepare(). Table names use the %i
 * (identifier) placeholder added in WordPress 6.2.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_Booking_Repository
 */
class Amara_Booking_Repository {

	/** Every allowed status. */
	const STATUSES = array( 'pending', 'confirmed', 'completed', 'cancelled' );

	/** Statuses that occupy a time slot. A cancelled booking frees its slot. */
	const BLOCKING_STATUSES = array( 'pending', 'confirmed', 'completed' );

	/** A lock older than this (seconds) is treated as left over from a crash. */
	const LOCK_TTL = 30;

	/**
	 * Bookings table name with the site prefix.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'amara_bookings';
	}

	/**
	 * Locks table name with the site prefix.
	 *
	 * @return string
	 */
	public static function lock_table() {
		global $wpdb;
		return $wpdb->prefix . 'amara_locks';
	}

	/**
	 * Translated label for each status.
	 *
	 * @return array
	 */
	public static function status_labels() {
		return array(
			'pending'   => __( 'Pending', 'amara-bookings' ),
			'confirmed' => __( 'Confirmed', 'amara-bookings' ),
			'completed' => __( 'Completed', 'amara-bookings' ),
			'cancelled' => __( 'Cancelled', 'amara-bookings' ),
		);
	}

	/**
	 * One booking as an associative array, or null.
	 *
	 * @param int $id Booking ID.
	 * @return array|null
	 */
	public function get( $id ) {
		global $wpdb;
		return $wpdb->get_row(
			$wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ),
			ARRAY_A
		);
	}

	/**
	 * Start/end times of every booking that blocks time on a date.
	 *
	 * @param string $date Y-m-d.
	 * @return array[] Each row: start_time, end_time ("HH:MM:SS").
	 */
	public function get_busy_ranges( $date ) {
		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( self::BLOCKING_STATUSES ), '%s' ) );

		// $placeholders is only "%s,%s,%s", never user data.
		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = "SELECT start_time, end_time FROM %i WHERE booking_date = %s AND status IN ({$placeholders}) ORDER BY start_time ASC";

		return $wpdb->get_results(
			$wpdb->prepare( $sql, array_merge( array( self::table(), $date ), self::BLOCKING_STATUSES ) ), // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			ARRAY_A
		);
	}

	/**
	 * Does any blocking booking overlap [start, end) on this date?
	 *
	 * Two ranges overlap when each starts before the other ends.
	 *
	 * @param string $date  Y-m-d.
	 * @param string $start "HH:MM:SS".
	 * @param string $end   "HH:MM:SS".
	 * @return bool
	 */
	public function has_overlap( $date, $start, $end ) {
		global $wpdb;
		$placeholders = implode( ',', array_fill( 0, count( self::BLOCKING_STATUSES ), '%s' ) );

		// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$sql = "SELECT COUNT(*) FROM %i WHERE booking_date = %s AND start_time < %s AND end_time > %s AND status IN ({$placeholders})";

		$count = $wpdb->get_var(
			$wpdb->prepare( $sql, array_merge( array( self::table(), $date, $end, $start ), self::BLOCKING_STATUSES ) ) // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		);
		return (int) $count > 0;
	}

	/**
	 * Insert a booking only if its time is still free. Safe against two
	 * customers submitting the same slot at the same moment.
	 *
	 * How: take a per-date lock (a row in the locks table whose PRIMARY KEY is
	 * the date), re-check for overlaps while holding it, insert, release.
	 * A second request for the same date waits for the lock, then sees the
	 * first booking in its overlap check and is refused.
	 *
	 * @param array $data service_id, customer_name, phone, email, booking_date,
	 *                    start_time, end_time, notes.
	 * @return int|WP_Error New booking ID, or an error.
	 */
	public function create_if_free( array $data ) {
		global $wpdb;

		$lock_key = 'date_' . $data['booking_date'];
		if ( ! $this->acquire_lock( $lock_key ) ) {
			return new WP_Error( 'amara_busy', __( 'The booking system is busy. Please try again in a moment.', 'amara-bookings' ), array( 'status' => 503 ) );
		}

		try {
			if ( $this->has_overlap( $data['booking_date'], $data['start_time'], $data['end_time'] ) ) {
				return new WP_Error( 'amara_slot_taken', __( 'Sorry, someone has just booked that time. Please choose another.', 'amara-bookings' ), array( 'status' => 409 ) );
			}

			$inserted = $wpdb->insert(
				self::table(),
				array(
					'service_id'    => $data['service_id'],
					'customer_name' => $data['customer_name'],
					'phone'         => $data['phone'],
					'email'         => $data['email'],
					'booking_date'  => $data['booking_date'],
					'start_time'    => $data['start_time'],
					'end_time'      => $data['end_time'],
					'status'        => 'pending',
					'notes'         => $data['notes'],
					'created_at'    => current_time( 'mysql' ),
				),
				array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
			);

			if ( ! $inserted ) {
				return new WP_Error( 'amara_db_error', __( 'Could not save your booking. Please try again.', 'amara-bookings' ), array( 'status' => 500 ) );
			}

			return (int) $wpdb->insert_id;
		} finally {
			// Runs even after the returns above, so the lock is always released.
			$this->release_lock( $lock_key );
		}
	}

	/**
	 * Change a booking's status.
	 *
	 * @param int    $id     Booking ID.
	 * @param string $status One of self::STATUSES.
	 * @return bool
	 */
	public function update_status( $id, $status ) {
		global $wpdb;
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return false;
		}
		return false !== $wpdb->update(
			self::table(),
			array( 'status' => $status ),
			array( 'id' => absint( $id ) ),
			array( '%s' ),
			array( '%d' )
		);
	}

	/**
	 * Paged, filtered list for the admin screen.
	 *
	 * Order: today's bookings first, then upcoming, then past.
	 *
	 * @param array $args date (Y-m-d|''), status (''|status), per_page, page.
	 * @return array { items: array[], total: int }
	 */
	public function query( array $args ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'date'     => '',
				'status'   => '',
				'per_page' => 20,
				'page'     => 1,
			)
		);

		$where  = array( '1 = 1' );
		$params = array( self::table() );
		if ( '' !== $args['date'] ) {
			$where[]  = 'booking_date = %s';
			$params[] = $args['date'];
		}
		if ( in_array( $args['status'], self::STATUSES, true ) ) {
			$where[]  = 'status = %s';
			$params[] = $args['status'];
		}
		$where_sql = implode( ' AND ', $where );

		// $where_sql only contains the fixed strings above, values are placeholders.
		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where_sql}", $params ) );

		$today    = wp_date( 'Y-m-d' );
		$per_page = max( 1, absint( $args['per_page'] ) );
		$offset   = ( max( 1, absint( $args['page'] ) ) - 1 ) * $per_page;

		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE {$where_sql}
				ORDER BY CASE WHEN booking_date = %s THEN 0 WHEN booking_date > %s THEN 1 ELSE 2 END ASC,
				booking_date ASC, start_time ASC
				LIMIT %d OFFSET %d",
				array_merge( $params, array( $today, $today, $per_page, $offset ) )
			),
			ARRAY_A
		);
		// phpcs:enable

		return array(
			'items' => $items ? $items : array(),
			'total' => $total,
		);
	}

	/**
	 * Try to take a named lock, waiting up to $timeout seconds.
	 *
	 * INSERT into a PRIMARY KEY column is atomic in every database engine:
	 * if two requests insert the same key at once, exactly one succeeds.
	 * Works on MySQL/MariaDB and on SQLite (WordPress Playground).
	 *
	 * @param string $key     Lock name.
	 * @param int    $timeout Seconds to keep trying.
	 * @return bool True when the lock is ours.
	 */
	private function acquire_lock( $key, $timeout = 5 ) {
		global $wpdb;
		$table = self::lock_table();

		// Clear a lock left behind by a request that crashed mid-way.
		$wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE lock_key = %s AND created_at < %s',
				$table,
				$key,
				gmdate( 'Y-m-d H:i:s', time() - self::LOCK_TTL )
			)
		);

		$deadline = microtime( true ) + $timeout;
		$previous = $wpdb->suppress_errors( true ); // A duplicate-key failure is expected here.
		do {
			$ok = $wpdb->insert(
				$table,
				array(
					'lock_key'   => $key,
					'created_at' => gmdate( 'Y-m-d H:i:s' ),
				),
				array( '%s', '%s' )
			);
			if ( $ok ) {
				$wpdb->suppress_errors( $previous );
				return true;
			}
			usleep( 100000 ); // Wait 0.1 s and try again.
		} while ( microtime( true ) < $deadline );

		$wpdb->suppress_errors( $previous );
		return false;
	}

	/**
	 * Release a lock taken by acquire_lock().
	 *
	 * @param string $key Lock name.
	 * @return void
	 */
	private function release_lock( $key ) {
		global $wpdb;
		$wpdb->delete( self::lock_table(), array( 'lock_key' => $key ), array( '%s' ) );
	}
}
