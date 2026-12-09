<?php
/**
 * Creates the database tables and default settings.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_Activator
 */
class Amara_Activator {

	/** Bump this when the table schema changes; maybe_upgrade() reruns dbDelta. */
	const DB_VERSION = '1.0.0';

	/** Option that stores the installed schema version. */
	const DB_VERSION_OPTION = 'amara_db_version';

	/**
	 * Activation: create tables, store default settings (only if none exist).
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_tables();
		add_option( Amara_Settings::OPTION, Amara_Settings::defaults() );
		update_option( self::DB_VERSION_OPTION, self::DB_VERSION );
	}

	/**
	 * Run dbDelta again after a plugin update that changed the schema.
	 *
	 * Activation hooks do not run on updates, so this check runs on every load.
	 * It is one cached get_option() call, so it costs almost nothing.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( self::DB_VERSION_OPTION ) !== self::DB_VERSION ) {
			self::activate();
		}
	}

	/**
	 * Create or update both tables with dbDelta().
	 *
	 * dbDelta compares this SQL with the live table and adds what is missing,
	 * so the same function works for a fresh install and for upgrades. It is
	 * picky: two spaces after PRIMARY KEY, one column per line, KEY not INDEX.
	 *
	 * The locks table holds one row per date while a booking is being saved.
	 * Its PRIMARY KEY guarantees only one request can hold a date's lock.
	 *
	 * @return void
	 */
	public static function create_tables() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$bookings        = $wpdb->prefix . 'amara_bookings';
		$locks           = $wpdb->prefix . 'amara_locks';

		$sql = "CREATE TABLE {$bookings} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			service_id bigint(20) unsigned NOT NULL,
			customer_name varchar(100) NOT NULL,
			phone varchar(20) NOT NULL,
			email varchar(100) NOT NULL DEFAULT '',
			booking_date date NOT NULL,
			start_time time NOT NULL,
			end_time time NOT NULL,
			status varchar(20) NOT NULL DEFAULT 'pending',
			notes text NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY booking_date_status (booking_date,status),
			KEY service_id (service_id)
		) {$charset_collate};
		CREATE TABLE {$locks} (
			lock_key varchar(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (lock_key)
		) {$charset_collate};";

		dbDelta( $sql );
	}
}
