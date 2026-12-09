<?php
/**
 * Notifier: booking emails and the WhatsApp hand-off link.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_Notifier
 */
class Amara_Notifier {

	/**
	 * Human-readable details of a booking, shared by emails, WhatsApp and the
	 * confirmation screen. Plain text: escape when printing as HTML.
	 *
	 * @param array $booking Row from the bookings table.
	 * @return array
	 */
	public function describe( array $booking ) {
		$service_id = (int) $booking['service_id'];
		$timestamp  = ( new DateTimeImmutable( $booking['booking_date'] . ' 12:00', wp_timezone() ) )->getTimestamp();
		$start      = Amara_Availability::to_minutes( $booking['start_time'] );
		$end        = Amara_Availability::to_minutes( $booking['end_time'] );

		return array(
			'reference'  => sprintf( 'AB-%05d', (int) $booking['id'] ),
			'service'    => get_the_title( $service_id ),
			'price'      => Amara_Service_CPT::format_price( Amara_Service_CPT::get_price( $service_id ) ),
			'date_label' => wp_date( 'l, j F Y', $timestamp ),
			'time_label' => Amara_Availability::label( $start ) . ' – ' . Amara_Availability::label( $end ),
			'name'       => $booking['customer_name'],
			'phone'      => $booking['phone'],
			'email'      => $booking['email'],
			'notes'      => (string) $booking['notes'],
		);
	}

	/**
	 * wa.me link that opens WhatsApp with the booking details typed in.
	 *
	 * rawurlencode() turns spaces and new lines into %20 and %0A, which is the
	 * format wa.me expects in ?text=.
	 *
	 * @param array $booking Row from the bookings table.
	 * @return string
	 */
	public function whatsapp_url( array $booking ) {
		$d      = $this->describe( $booking );
		$number = preg_replace( '/\D/', '', (string) Amara_Settings::get( 'whatsapp' ) );

		$lines = array(
			/* translators: %s: salon name. */
			sprintf( __( 'Hello %s! I just booked online.', 'amara-bookings' ), get_bloginfo( 'name' ) ),
			/* translators: %s: booking reference. */
			sprintf( __( 'Ref: %s', 'amara-bookings' ), $d['reference'] ),
			/* translators: 1: service name, 2: price. */
			sprintf( __( 'Service: %1$s (%2$s)', 'amara-bookings' ), $d['service'], $d['price'] ),
			/* translators: %s: date. */
			sprintf( __( 'Date: %s', 'amara-bookings' ), $d['date_label'] ),
			/* translators: %s: time range. */
			sprintf( __( 'Time: %s', 'amara-bookings' ), $d['time_label'] ),
			/* translators: %s: customer name. */
			sprintf( __( 'Name: %s', 'amara-bookings' ), $d['name'] ),
			/* translators: %s: phone number. */
			sprintf( __( 'Phone: %s', 'amara-bookings' ), $d['phone'] ),
		);

		return 'https://wa.me/' . $number . '?text=' . rawurlencode( implode( "\n", $lines ) );
	}

	/**
	 * Email the salon and the customer.
	 *
	 * wp_mail() returns false when the server cannot send mail (common on
	 * local sites); the booking is already saved, so we only report it.
	 *
	 * @param array $booking Row from the bookings table.
	 * @return array { salon: bool, customer: bool }
	 */
	public function send_emails( array $booking ) {
		$d       = $this->describe( $booking );
		$salon   = get_bloginfo( 'name' );
		$details = $this->details_text( $d );

		/* translators: 1: reference, 2: customer name, 3: date. */
		$salon_subject = sprintf( __( 'New booking %1$s – %2$s, %3$s', 'amara-bookings' ), $d['reference'], $d['name'], $d['date_label'] );
		$salon_body    = __( 'A new booking was made on the website:', 'amara-bookings' ) . "\n\n" . $details . "\n\n"
			. __( 'Manage it in WP Admin → Amara Bookings.', 'amara-bookings' ) . "\n" . admin_url( 'admin.php?page=amara-bookings' );

		/* translators: %s: salon name. */
		$customer_subject = sprintf( __( 'Your appointment at %s', 'amara-bookings' ), $salon );
		/* translators: %s: customer name. */
		$customer_body = sprintf( __( 'Hi %s,', 'amara-bookings' ), $d['name'] ) . "\n\n"
			. __( 'Thank you for booking with us. Here are your details:', 'amara-bookings' ) . "\n\n" . $details . "\n\n"
			. __( 'We will confirm your appointment shortly. Reply to this email or message us on WhatsApp if you need to change it.', 'amara-bookings' ) . "\n\n" . $salon;

		$headers = array( 'Content-Type: text/plain; charset=UTF-8' );

		return array(
			'salon'    => wp_mail( (string) Amara_Settings::get( 'notify_email' ), $salon_subject, $salon_body, $headers ),
			'customer' => is_email( $d['email'] ) ? wp_mail( $d['email'], $customer_subject, $customer_body, $headers ) : false,
		);
	}

	/**
	 * Booking details as plain-text lines for emails.
	 *
	 * @param array $d Output of describe().
	 * @return string
	 */
	private function details_text( array $d ) {
		$rows = array(
			__( 'Reference', 'amara-bookings' ) => $d['reference'],
			__( 'Service', 'amara-bookings' )   => $d['service'] . ' (' . $d['price'] . ')',
			__( 'Date', 'amara-bookings' )      => $d['date_label'],
			__( 'Time', 'amara-bookings' )      => $d['time_label'],
			__( 'Name', 'amara-bookings' )      => $d['name'],
			__( 'Phone', 'amara-bookings' )     => $d['phone'],
			__( 'Email', 'amara-bookings' )     => $d['email'],
		);
		if ( '' !== $d['notes'] ) {
			$rows[ __( 'Notes', 'amara-bookings' ) ] = $d['notes'];
		}

		$out = '';
		foreach ( $rows as $label => $value ) {
			$out .= $label . ': ' . $value . "\n";
		}
		return trim( $out );
	}
}
