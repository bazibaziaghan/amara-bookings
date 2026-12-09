<?php
/**
 * Availability: works out which start times are free for a service on a date.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_Availability
 *
 * The algorithm, in plain words:
 * 1. Reject bad input: unknown service, malformed date, past date, too far ahead.
 * 2. Look up that weekday's opening hours. Closed day → no slots.
 * 3. Walk from opening time in steps of the slot interval. A start time is
 *    offered only if the whole service (start + duration) ends by closing time,
 *    it is not in the past (with 30 min notice), and it does not overlap any
 *    pending/confirmed/completed booking that day.
 */
class Amara_Availability {

	/** How far ahead customers may book. */
	const MAX_DAYS_AHEAD = 90;

	/** Minimum notice for same-day bookings, in minutes. */
	const MIN_NOTICE = 30;

	/**
	 * Data access.
	 *
	 * @var Amara_Booking_Repository
	 */
	private $repository;

	/**
	 * Constructor.
	 *
	 * @param Amara_Booking_Repository $repository Booking data access.
	 */
	public function __construct( Amara_Booking_Repository $repository ) {
		$this->repository = $repository;
	}

	/**
	 * Check that the service exists and the date is bookable in principle.
	 *
	 * @param int    $service_id Service post ID.
	 * @param string $date       Y-m-d.
	 * @return true|WP_Error
	 */
	public function validate_request( $service_id, $date ) {
		$service = get_post( $service_id );
		if ( ! $service || Amara_Service_CPT::POST_TYPE !== $service->post_type || 'publish' !== $service->post_status ) {
			return new WP_Error( 'amara_invalid_service', __( 'Please choose a valid service.', 'amara-bookings' ), array( 'status' => 400 ) );
		}

		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $date, wp_timezone() );
		if ( ! $day || $day->format( 'Y-m-d' ) !== $date ) {
			return new WP_Error( 'amara_invalid_date', __( 'Please choose a valid date.', 'amara-bookings' ), array( 'status' => 400 ) );
		}

		$today = new DateTimeImmutable( 'today', wp_timezone() );
		if ( $day < $today ) {
			return new WP_Error( 'amara_past_date', __( 'That date has already passed.', 'amara-bookings' ), array( 'status' => 400 ) );
		}
		if ( $day > $today->modify( '+' . self::MAX_DAYS_AHEAD . ' days' ) ) {
			/* translators: %d: number of days. */
			return new WP_Error( 'amara_too_far', sprintf( __( 'You can book up to %d days ahead.', 'amara-bookings' ), self::MAX_DAYS_AHEAD ), array( 'status' => 400 ) );
		}

		return true;
	}

	/**
	 * Free start times for a service on a date.
	 *
	 * @param int    $service_id Service post ID.
	 * @param string $date       Y-m-d.
	 * @return array[]|WP_Error List of { start, end, label }.
	 */
	public function get_free_slots( $service_id, $date ) {
		$valid = $this->validate_request( $service_id, $date );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$hours = Amara_Settings::hours_for_date( $date );
		if ( null === $hours ) {
			return array(); // Closed that day.
		}

		$duration = Amara_Service_CPT::get_duration( $service_id );
		$interval = max( 5, absint( Amara_Settings::get( 'slot_interval' ) ) );
		$open     = self::to_minutes( $hours['open'] );
		$close    = self::to_minutes( $hours['close'] );

		// Same day: nothing earlier than "now + notice".
		$earliest = $open;
		if ( wp_date( 'Y-m-d' ) === $date ) {
			$now      = (int) wp_date( 'G' ) * 60 + (int) wp_date( 'i' );
			$earliest = max( $open, $now + self::MIN_NOTICE );
		}

		$busy = array();
		foreach ( $this->repository->get_busy_ranges( $date ) as $row ) {
			$busy[] = array( self::to_minutes( $row['start_time'] ), self::to_minutes( $row['end_time'] ) );
		}

		$slots = array();
		for ( $start = $open; $start + $duration <= $close; $start += $interval ) {
			if ( $start < $earliest ) {
				continue;
			}
			$end = $start + $duration;
			foreach ( $busy as $range ) {
				if ( $start < $range[1] && $end > $range[0] ) {
					continue 2; // Overlaps a booking: skip this start time.
				}
			}
			$slots[] = array(
				'start' => self::from_minutes( $start ),
				'end'   => self::from_minutes( $end ),
				'label' => self::label( $start ),
			);
		}

		return $slots;
	}

	/**
	 * Return the slot that starts at $start if it is free, else false.
	 *
	 * Used when a booking is submitted: the server re-calculates instead of
	 * trusting the time the browser sent.
	 *
	 * @param int    $service_id Service post ID.
	 * @param string $date       Y-m-d.
	 * @param string $start      "HH:MM".
	 * @return array|false|WP_Error
	 */
	public function find_free_slot( $service_id, $date, $start ) {
		$slots = $this->get_free_slots( $service_id, $date );
		if ( is_wp_error( $slots ) ) {
			return $slots;
		}
		foreach ( $slots as $slot ) {
			if ( $slot['start'] === $start ) {
				return $slot;
			}
		}
		return false;
	}

	/**
	 * "09:30" or "09:30:00" → 570.
	 *
	 * @param string $time Time string.
	 * @return int Minutes since midnight.
	 */
	public static function to_minutes( $time ) {
		$parts = explode( ':', (string) $time );
		return (int) $parts[0] * 60 + ( isset( $parts[1] ) ? (int) $parts[1] : 0 );
	}

	/**
	 * 570 → "09:30".
	 *
	 * @param int $minutes Minutes since midnight.
	 * @return string
	 */
	public static function from_minutes( $minutes ) {
		return sprintf( '%02d:%02d', intdiv( $minutes, 60 ), $minutes % 60 );
	}

	/**
	 * 570 → "9:30 am" in the site's time format.
	 *
	 * @param int $minutes Minutes since midnight.
	 * @return string
	 */
	public static function label( $minutes ) {
		return wp_date( get_option( 'time_format' ), $minutes * 60, new DateTimeZone( 'UTC' ) );
	}
}
