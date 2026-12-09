<?php
/**
 * REST API: GET /amara/v1/availability and POST /amara/v1/bookings.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_REST_Controller
 */
class Amara_REST_Controller {

	/** Route namespace: URLs start with /wp-json/amara/v1/. */
	const ROUTE_NAMESPACE = 'amara/v1';

	/**
	 * Free-slot calculator.
	 *
	 * @var Amara_Availability
	 */
	private $availability;

	/**
	 * Booking data access.
	 *
	 * @var Amara_Booking_Repository
	 */
	private $repository;

	/**
	 * Emails + WhatsApp.
	 *
	 * @var Amara_Notifier
	 */
	private $notifier;

	/**
	 * Constructor: dependencies are passed in, which keeps this class testable.
	 *
	 * @param Amara_Availability       $availability Slots.
	 * @param Amara_Booking_Repository $repository   Data.
	 * @param Amara_Notifier           $notifier     Notifications.
	 */
	public function __construct( Amara_Availability $availability, Amara_Booking_Repository $repository, Amara_Notifier $notifier ) {
		$this->availability = $availability;
		$this->repository   = $repository;
		$this->notifier     = $notifier;
	}

	/**
	 * Hook route registration.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Declare both routes with their argument schemas.
	 *
	 * WordPress validates "type", "required" and "pattern" before our callback
	 * runs, and returns a 400 error by itself when they fail.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/availability',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_availability' ),
				'permission_callback' => '__return_true', // Public, read-only data.
				'args'                => array(
					'service_id' => array(
						'required'          => true,
						'type'              => 'integer',
						'minimum'           => 1,
						'sanitize_callback' => 'absint',
					),
					'date'       => array(
						'required' => true,
						'type'     => 'string',
						'pattern'  => '^\d{4}-\d{2}-\d{2}$',
					),
				),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/bookings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'create_booking' ),
				'permission_callback' => array( $this, 'check_nonce' ),
				'args'                => array(
					'service_id'    => array(
						'required' => true,
						'type'     => 'integer',
						'minimum'  => 1,
					),
					'date'          => array(
						'required' => true,
						'type'     => 'string',
						'pattern'  => '^\d{4}-\d{2}-\d{2}$',
					),
					'start_time'    => array(
						'required' => true,
						'type'     => 'string',
						'pattern'  => '^\d{2}:\d{2}$',
					),
					'customer_name' => array(
						'required'  => true,
						'type'      => 'string',
						'maxLength' => 100,
					),
					'phone'         => array(
						'required' => true,
						'type'     => 'string',
					),
					'email'         => array(
						'required' => true,
						'type'     => 'string',
					),
					'notes'         => array(
						'type'    => 'string',
						'default' => '',
					),
					'website'       => array( // Honeypot: real people never fill it.
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Permission check for creating bookings: require a valid wp_rest nonce.
	 *
	 * The form page prints wp_create_nonce( 'wp_rest' ) and the JavaScript
	 * sends it in the X-WP-Nonce header. Works for logged-out visitors too
	 * (their nonce is tied to user ID 0), and stops other sites posting
	 * bookings through a visitor's browser.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function check_nonce( WP_REST_Request $request ) {
		$nonce = (string) $request->get_header( 'X-WP-Nonce' );
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return new WP_Error( 'amara_bad_nonce', __( 'Your session has expired. Please refresh the page and try again.', 'amara-bookings' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * GET /availability → { service_id, date, closed, slots[] }.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_availability( WP_REST_Request $request ) {
		$service_id = absint( $request['service_id'] );
		$date       = sanitize_text_field( $request['date'] );

		$slots = $this->availability->get_free_slots( $service_id, $date );
		if ( is_wp_error( $slots ) ) {
			return $slots;
		}

		$response = rest_ensure_response(
			array(
				'service_id' => $service_id,
				'date'       => $date,
				'closed'     => null === Amara_Settings::hours_for_date( $date ),
				'slots'      => $slots,
			)
		);
		$response->header( 'Cache-Control', 'no-store' ); // Slots change with every booking.
		return $response;
	}

	/**
	 * POST /bookings: validate, re-check the slot on the server, save, notify.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function create_booking( WP_REST_Request $request ) {
		if ( '' !== trim( (string) $request['website'] ) ) {
			return new WP_Error( 'amara_spam', __( 'Booking could not be sent.', 'amara-bookings' ), array( 'status' => 400 ) );
		}

		$service_id = absint( $request['service_id'] );
		$date       = sanitize_text_field( $request['date'] );
		$start      = sanitize_text_field( $request['start_time'] );
		$name       = sanitize_text_field( $request['customer_name'] );
		$phone      = self::sanitize_phone( $request['phone'] );
		$email      = sanitize_email( $request['email'] );
		$notes      = mb_substr( sanitize_textarea_field( $request['notes'] ), 0, 500 );

		$errors = array();
		if ( mb_strlen( $name ) < 2 ) {
			$errors[] = __( 'Please enter your name.', 'amara-bookings' );
		}
		$digits = strlen( preg_replace( '/\D/', '', $phone ) );
		if ( $digits < 7 || $digits > 15 ) {
			$errors[] = __( 'Please enter a valid phone number.', 'amara-bookings' );
		}
		if ( ! is_email( $email ) ) {
			$errors[] = __( 'Please enter a valid email address.', 'amara-bookings' );
		}
		if ( $errors ) {
			return new WP_Error( 'amara_invalid', implode( ' ', $errors ), array( 'status' => 400 ) );
		}

		// Never trust the browser: recalculate. Covers past dates, closed days,
		// outside opening hours, wrong slot alignment and already-taken times.
		$slot = $this->availability->find_free_slot( $service_id, $date, $start );
		if ( is_wp_error( $slot ) ) {
			return $slot;
		}
		if ( false === $slot ) {
			return new WP_Error( 'amara_slot_taken', __( 'Sorry, that time is no longer available. Please choose another.', 'amara-bookings' ), array( 'status' => 409 ) );
		}

		// Race-safe insert (per-date lock + overlap re-check inside the lock).
		$booking_id = $this->repository->create_if_free(
			array(
				'service_id'    => $service_id,
				'customer_name' => $name,
				'phone'         => $phone,
				'email'         => $email,
				'booking_date'  => $date,
				'start_time'    => $slot['start'] . ':00',
				'end_time'      => $slot['end'] . ':00',
				'notes'         => $notes,
			)
		);
		if ( is_wp_error( $booking_id ) ) {
			return $booking_id;
		}

		$booking = $this->repository->get( $booking_id );
		$emails  = $this->notifier->send_emails( $booking );
		$details = $this->notifier->describe( $booking );

		return new WP_REST_Response(
			array(
				'id'           => $booking_id,
				'reference'    => $details['reference'],
				'service'      => $details['service'],
				'price'        => $details['price'],
				'date_label'   => $details['date_label'],
				'time_label'   => $details['time_label'],
				'name'         => $details['name'],
				'whatsapp_url' => $this->notifier->whatsapp_url( $booking ),
				'emails_sent'  => $emails,
			),
			201
		);
	}

	/**
	 * Keep digits, spaces, dashes and a leading +.
	 *
	 * @param mixed $phone Raw value.
	 * @return string
	 */
	public static function sanitize_phone( $phone ) {
		$phone = sanitize_text_field( (string) $phone );
		$phone = preg_replace( '/[^\d+\-\s]/', '', $phone );
		return substr( trim( $phone ), 0, 20 );
	}
}
