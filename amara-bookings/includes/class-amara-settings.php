<?php
/**
 * Settings model: defaults, reading and sanitising the "amara_settings" option.
 *
 * The admin screen (admin/class-amara-settings-page.php) only draws the form;
 * every other class reads settings through this class.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_Settings
 */
class Amara_Settings {

	/** All settings live in one option, as an array. */
	const OPTION = 'amara_settings';

	/** Slot intervals the admin may choose, in minutes. */
	const INTERVALS = array( 15, 30, 45, 60 );

	/**
	 * Weekday keys (match PHP's date('D') lower-cased) and their labels.
	 *
	 * @return array
	 */
	public static function days() {
		return array(
			'mon' => __( 'Monday', 'amara-bookings' ),
			'tue' => __( 'Tuesday', 'amara-bookings' ),
			'wed' => __( 'Wednesday', 'amara-bookings' ),
			'thu' => __( 'Thursday', 'amara-bookings' ),
			'fri' => __( 'Friday', 'amara-bookings' ),
			'sat' => __( 'Saturday', 'amara-bookings' ),
			'sun' => __( 'Sunday', 'amara-bookings' ),
		);
	}

	/**
	 * Default settings used on first activation and as a fallback.
	 *
	 * @return array
	 */
	public static function defaults() {
		$hours = array();
		foreach ( array_keys( self::days() ) as $day ) {
			$hours[ $day ] = array(
				'closed' => 0,
				'open'   => '09:00',
				'close'  => '19:00',
			);
		}
		$hours['mon']['closed'] = 1;
		$hours['sat']           = array(
			'closed' => 0,
			'open'   => '08:00',
			'close'  => '20:00',
		);
		$hours['sun']           = array(
			'closed' => 0,
			'open'   => '13:00',
			'close'  => '18:00',
		);

		return array(
			'hours'         => $hours,
			'slot_interval' => 30,
			'whatsapp'      => '2348000000000',
			'notify_email'  => get_option( 'admin_email' ),
			'booking_page'  => 0,
		);
	}

	/**
	 * Saved settings merged over the defaults, so every key always exists.
	 *
	 * @return array
	 */
	public static function all() {
		$defaults = self::defaults();
		$saved    = get_option( self::OPTION, array() );
		$saved    = is_array( $saved ) ? $saved : array();
		$settings = array_merge( $defaults, $saved );

		$hours = array();
		foreach ( $defaults['hours'] as $day => $default_day ) {
			$saved_day     = isset( $settings['hours'][ $day ] ) && is_array( $settings['hours'][ $day ] ) ? $settings['hours'][ $day ] : array();
			$hours[ $day ] = array_merge( $default_day, $saved_day );
		}
		$settings['hours'] = $hours;

		return $settings;
	}

	/**
	 * One setting by key.
	 *
	 * @param string $key Setting key.
	 * @return mixed|null
	 */
	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/**
	 * Weekday key ("mon" ... "sun") for a Y-m-d date, in the site's timezone.
	 *
	 * @param string $date Y-m-d.
	 * @return string|null
	 */
	public static function weekday_key( $date ) {
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		return $day ? strtolower( $day->format( 'D' ) ) : null;
	}

	/**
	 * Opening hours for a date, or null when the salon is closed that day.
	 *
	 * @param string $date Y-m-d.
	 * @return array|null { open: "HH:MM", close: "HH:MM" }
	 */
	public static function hours_for_date( $date ) {
		$key   = self::weekday_key( $date );
		$hours = self::get( 'hours' );
		if ( ! $key || empty( $hours[ $key ] ) || ! empty( $hours[ $key ]['closed'] ) ) {
			return null;
		}
		return array(
			'open'  => $hours[ $key ]['open'],
			'close' => $hours[ $key ]['close'],
		);
	}

	/**
	 * Closed weekdays as JavaScript day numbers (0 = Sunday), for the form.
	 *
	 * @return int[]
	 */
	public static function closed_js_days() {
		$map    = array(
			'sun' => 0,
			'mon' => 1,
			'tue' => 2,
			'wed' => 3,
			'thu' => 4,
			'fri' => 5,
			'sat' => 6,
		);
		$closed = array();
		foreach ( self::get( 'hours' ) as $day => $row ) {
			if ( ! empty( $row['closed'] ) ) {
				$closed[] = $map[ $day ];
			}
		}
		return $closed;
	}

	/**
	 * URL of the page that holds [amara_booking_form].
	 *
	 * @return string
	 */
	public static function booking_page_url() {
		$page_id = absint( self::get( 'booking_page' ) );
		$url     = $page_id ? get_permalink( $page_id ) : false;
		return $url ? $url : home_url( '/' );
	}

	/**
	 * Sanitise the whole settings array before WordPress saves it.
	 *
	 * Registered as the sanitize_callback in register_setting(), so it runs
	 * on every save through options.php. Anything invalid falls back to a
	 * safe value instead of being stored.
	 *
	 * @param mixed $input Raw $_POST['amara_settings'].
	 * @return array
	 */
	public static function sanitize( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = self::defaults();
		$clean    = $defaults;

		foreach ( self::days() as $day => $label ) {
			$row   = isset( $input['hours'][ $day ] ) && is_array( $input['hours'][ $day ] ) ? $input['hours'][ $day ] : array();
			$open  = self::sanitize_time( isset( $row['open'] ) ? $row['open'] : '', $defaults['hours'][ $day ]['open'] );
			$close = self::sanitize_time( isset( $row['close'] ) ? $row['close'] : '', $defaults['hours'][ $day ]['close'] );

			$closed = empty( $row['closed'] ) ? 0 : 1;
			if ( ! $closed && $close <= $open ) {
				$closed = 1;
				add_settings_error(
					self::OPTION,
					'amara_hours_' . $day,
					/* translators: %s: weekday name. */
					sprintf( __( '%s: closing time must be after opening time, so the day was marked closed.', 'amara-bookings' ), $label )
				);
			}

			$clean['hours'][ $day ] = array(
				'closed' => $closed,
				'open'   => $open,
				'close'  => $close,
			);
		}

		$interval               = isset( $input['slot_interval'] ) ? absint( $input['slot_interval'] ) : 30;
		$clean['slot_interval'] = in_array( $interval, self::INTERVALS, true ) ? $interval : 30;

		$whatsapp          = isset( $input['whatsapp'] ) ? preg_replace( '/\D/', '', sanitize_text_field( $input['whatsapp'] ) ) : '';
		$clean['whatsapp'] = ( strlen( $whatsapp ) >= 8 && strlen( $whatsapp ) <= 15 ) ? $whatsapp : $defaults['whatsapp'];

		$email                 = isset( $input['notify_email'] ) ? sanitize_email( $input['notify_email'] ) : '';
		$clean['notify_email'] = is_email( $email ) ? $email : $defaults['notify_email'];

		$clean['booking_page'] = isset( $input['booking_page'] ) ? absint( $input['booking_page'] ) : 0;

		return $clean;
	}

	/**
	 * Accept only a 24-hour "HH:MM" time.
	 *
	 * @param string $value    Raw value.
	 * @param string $fallback Used when $value is invalid.
	 * @return string
	 */
	public static function sanitize_time( $value, $fallback ) {
		$value = sanitize_text_field( (string) $value );
		return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', $value ) ? $value : $fallback;
	}
}
