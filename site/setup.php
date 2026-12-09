<?php
/**
 * One-time site builder for the demo: services, pages built with Elementor,
 * menu, front page, styling and a few sample bookings.
 *
 * Run once after Hello Elementor, Elementor and Amara Bookings are active
 * (WordPress Playground runs it automatically; locally: wp eval-file setup.php).
 */

if ( ! defined( 'ABSPATH' ) ) {
	require '/wordpress/wp-load.php';
}

// Act as the first administrator: Elementor refuses kit/page saves otherwise.
wp_set_current_user( 1 );

// ------------------------------------------------------------------ Basics.
update_option( 'blogname', 'Amara Beauty Lounge' );
update_option( 'blogdescription', 'Hair, makeup & nails in Wuse 2, Abuja' );
update_option( 'timezone_string', 'Africa/Lagos' );
update_option( 'date_format', 'j F Y' );
update_option( 'time_format', 'g:i a' );
update_option( 'elementor_disable_color_schemes', 'yes' );
update_option( 'elementor_disable_typography_schemes', 'yes' );
update_option( 'elementor_font_display', 'swap' );
update_option( 'elementor_onboarded', true );
delete_transient( 'elementor_activation_redirect' );

global $wp_rewrite;
$wp_rewrite->set_permalink_structure( '/%postname%/' );

// Remove default content.
foreach ( array( 'hello-world', 'sample-page' ) as $slug ) {
	$old = get_page_by_path( $slug, OBJECT, array( 'post', 'page' ) );
	if ( $old ) {
		wp_delete_post( $old->ID, true );
	}
}

// --------------------------------------------------------------- Services.
$catalogue = array(
	'Hair'   => array(
		array( 'Silk press', 90, 25000, 'Wash, deep condition and a glossy straight finish with heat protection.' ),
		array( 'Knotless braids (medium)', 300, 45000, 'Waist-length medium knotless braids. Hair extensions included.' ),
		array( 'Wash & set', 60, 12000, 'Cleanse, condition and roller set or blow-dry.' ),
		array( 'Frontal wig install', 120, 35000, 'Customised frontal install with plucking and styling.' ),
		array( 'Cornrows (straight back)', 90, 15000, 'Neat straight-back cornrows, with or without extensions.' ),
	),
	'Makeup' => array(
		array( 'Soft glam', 75, 30000, 'Skin-first glam with lashes, perfect for events and shoots.' ),
		array( 'Bridal makeup', 120, 80000, 'Full bridal look with trial consultation and touch-up kit.' ),
		array( 'Gele tying', 30, 8000, 'Classic or modern gele, styled to match your outfit.' ),
		array( 'Natural day makeup', 45, 18000, 'Light, fresh makeup for work, interviews and day events.' ),
		array( 'Brow shaping & tint', 30, 7000, 'Thread or wax shaping with a tint to frame your face.' ),
	),
	'Nails'  => array(
		array( 'Gel manicure', 60, 15000, 'Shape, cuticle care and long-lasting gel colour.' ),
		array( 'Acrylic full set', 90, 20000, 'Full acrylic set in your chosen length and shape.' ),
		array( 'Spa pedicure', 60, 12000, 'Soak, scrub, massage and polish.' ),
		array( 'Gel pedicure', 75, 18000, 'Spa pedicure finished with long-lasting gel polish.' ),
		array( 'Nail art', 30, 5000, 'Hand-painted designs, chrome or French tips on any set.' ),
	),
);

$service_ids = array();
foreach ( $catalogue as $category => $items ) {
	$term    = term_exists( $category, Amara_Service_CPT::TAXONOMY );
	$term    = $term ? $term : wp_insert_term( $category, Amara_Service_CPT::TAXONOMY );
	$term_id = (int) $term['term_id'];

	foreach ( $items as $order => $item ) {
		$id = wp_insert_post(
			array(
				'post_type'    => Amara_Service_CPT::POST_TYPE,
				'post_status'  => 'publish',
				'post_title'   => $item[0],
				'post_excerpt' => $item[3],
				'post_content' => $item[3],
				'menu_order'   => $order,
			)
		);
		update_post_meta( $id, Amara_Service_CPT::META_DURATION, $item[1] );
		update_post_meta( $id, Amara_Service_CPT::META_PRICE, $item[2] );
		wp_set_object_terms( $id, array( $term_id ), Amara_Service_CPT::TAXONOMY );
		$service_ids[ $item[0] ] = $id;
	}
}

// ------------------------------------------------------ Elementor helpers.
$amara_uid = function () {
	return substr( md5( wp_generate_password( 20, false ) ), 0, 7 );
};
$pad       = function ( $t, $r, $b, $l ) {
	return array(
		'unit'     => 'px',
		'top'      => (string) $t,
		'right'    => (string) $r,
		'bottom'   => (string) $b,
		'left'     => (string) $l,
		'isLinked' => false,
	);
};
$gap       = function ( $px ) {
	return array(
		'unit'   => 'px',
		'size'   => $px,
		'column' => (string) $px,
		'row'    => (string) $px,
	);
};
$px        = function ( $size ) {
	return array(
		'unit' => 'px',
		'size' => $size,
	);
};
$widget    = function ( $type, $settings ) use ( $amara_uid ) {
	return array(
		'id'         => $amara_uid(),
		'elType'     => 'widget',
		'widgetType' => $type,
		'settings'   => $settings,
		'elements'   => array(),
	);
};
// Full-width band with boxed content.
$band = function ( $bg, $children, $extra = array() ) use ( $amara_uid, $pad, $gap ) {
	return array(
		'id'       => $amara_uid(),
		'elType'   => 'container',
		'isInner'  => false,
		'settings' => array_merge(
			array(
				'content_width'         => 'boxed',
				'boxed_width'           => array( 'unit' => 'px', 'size' => 1180 ),
				'flex_direction'        => 'column',
				'flex_gap'              => $gap( 24 ),
				'background_background' => 'classic',
				'background_color'      => $bg,
				'padding'               => $pad( 80, 24, 80, 24 ),
				'padding_mobile'        => $pad( 52, 16, 52, 16 ),
			),
			$extra
		),
		'elements' => $children,
	);
};
// Inner row that stacks on phones.
$row = function ( $children, $extra = array() ) use ( $amara_uid, $pad, $gap ) {
	return array(
		'id'       => $amara_uid(),
		'elType'   => 'container',
		'isInner'  => true,
		'settings' => array_merge(
			array(
				'content_width'         => 'full',
				'flex_direction'        => 'row',
				'flex_direction_mobile' => 'column',
				'flex_wrap'             => 'wrap',
				'flex_gap'              => $gap( 24 ),
				'padding'               => $pad( 0, 0, 0, 0 ),
			),
			$extra
		),
		'elements' => $children,
	);
};
// Column inside a row.
$col = function ( $width, $children, $extra = array() ) use ( $amara_uid, $pad, $gap ) {
	return array(
		'id'       => $amara_uid(),
		'elType'   => 'container',
		'isInner'  => true,
		'settings' => array_merge(
			array(
				'content_width'  => 'full',
				'width'          => array( 'unit' => '%', 'size' => $width ),
				'width_tablet'   => array( 'unit' => '%', 'size' => $width < 40 ? 47 : $width ),
				'width_mobile'   => array( 'unit' => '%', 'size' => 100 ),
				'flex_direction' => 'column',
				'flex_gap'       => $gap( 16 ),
				'padding'        => $pad( 0, 0, 0, 0 ),
			),
			$extra
		),
		'elements' => $children,
	);
};
$heading = function ( $text, $tag, $size, $size_mobile, $color, $align = 'left' ) use ( $widget, $px ) {
	return $widget(
		'heading',
		array(
			'title'                       => $text,
			'header_size'                 => $tag,
			'align'                       => $align,
			'title_color'                 => $color,
			'typography_typography'       => 'custom',
			'typography_font_family'      => 'Playfair Display',
			'typography_font_weight'      => '600',
			'typography_font_size'        => $px( $size ),
			'typography_font_size_mobile' => $px( $size_mobile ),
			'typography_line_height'      => array( 'unit' => 'em', 'size' => 1.08 ),
		)
	);
};
$text = function ( $html, $color, $size = 17 ) use ( $widget, $px ) {
	return $widget(
		'text-editor',
		array(
			'editor'                 => $html,
			'text_color'             => $color,
			'typography_typography'  => 'custom',
			'typography_font_family' => 'DM Sans',
			'typography_font_size'   => $px( $size ),
			'typography_line_height' => array( 'unit' => 'em', 'size' => 1.6 ),
		)
	);
};
$button = function ( $label, $url, $bg, $fg, $external = false ) use ( $widget, $px, $pad ) {
	return $widget(
		'button',
		array(
			'text'                   => $label,
			'link'                   => array(
				'url'         => $url,
				'is_external' => $external ? 'on' : '',
				'nofollow'    => '',
			),
			'size'                   => 'md',
			'background_background'  => 'classic',
			'background_color'       => $bg,
			'button_background_hover_color' => $bg,
			'button_text_color'      => $fg,
			'hover_color'            => $fg,
			'border_radius'          => array( 'unit' => 'px', 'top' => '999', 'right' => '999', 'bottom' => '999', 'left' => '999', 'isLinked' => true ),
			'text_padding'           => $pad( 16, 32, 16, 32 ),
			'typography_typography'  => 'custom',
			'typography_font_family' => 'DM Sans',
			'typography_font_weight' => '600',
			'typography_font_size'   => $px( 17 ),
		)
	);
};
$shortcode = function ( $code ) use ( $widget ) {
	return $widget( 'shortcode', array( 'shortcode' => $code ) );
};
$html = function ( $markup ) use ( $widget ) {
	return $widget( 'html', array( 'html' => $markup ) );
};
$card = function ( $name, $button_text = 'Book now' ) use ( $widget, $service_ids ) {
	return $widget(
		'amara_book_now_card',
		array(
			'service_id'   => (string) $service_ids[ $name ],
			'button_text'  => $button_text,
			'show_excerpt' => 'yes',
			'show_image'   => 'yes',
		)
	);
};
$create_page = function ( $title, $slug, $data ) {
	$id = wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'post_title'  => $title,
			'post_name'   => $slug,
		)
	);
	update_post_meta( $id, '_elementor_edit_mode', 'builder' );
	update_post_meta( $id, '_elementor_template_type', 'wp-page' );
	update_post_meta( $id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '3.0.0' );
	update_post_meta( $id, '_wp_page_template', 'elementor_header_footer' );
	update_post_meta( $id, '_elementor_data', wp_slash( wp_json_encode( $data ) ) );
	return $id;
};

// Colours.
$ink   = '#2b1a14';
$blush = '#f7dcd6';
$paper = '#fffaf8';
$gold  = '#d9a54a';
$soft  = '#6b5048';

// --------------------------------------------------------- Illustrations.
$bulbs = '';
for ( $i = 0; $i <= 10; $i++ ) {
	$a      = M_PI - ( M_PI * $i / 10 );
	$x      = 200 + 132 * cos( $a );
	$y      = 178 - 132 * sin( $a );
	$bulbs .= sprintf( '<circle cx="%.1f" cy="%.1f" r="9" fill="#ffe9b8"/><circle cx="%.1f" cy="%.1f" r="16" fill="#ffe9b8" opacity=".18"/>', $x, $y, $x, $y );
}
$hero_svg = '<svg class="amara-hero-art" viewBox="0 0 400 430" role="img" aria-label="Illustration of a lit vanity mirror with brushes, a lipstick and a nail polish bottle">'
	. '<defs><linearGradient id="amg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#fbe9e4"/><stop offset="1" stop-color="#e9b7ad"/></linearGradient></defs>'
	. '<ellipse cx="200" cy="418" rx="190" ry="12" fill="#1a0f0b" opacity=".5"/>'
	. '<path d="M60 380V178a140 140 0 0 1 280 0v202z" fill="#4a2e24"/>'
	. '<path d="M84 380V180a116 116 0 0 1 232 0v200z" fill="url(#amg)"/>'
	. '<path d="M120 380 250 110l30 14-118 256z" fill="#fff" opacity=".28"/>'
	. $bulbs
	. '<rect x="20" y="372" width="360" height="40" rx="8" fill="#d9a54a"/><rect x="20" y="372" width="360" height="8" rx="4" fill="#f0c879"/>'
	. '<rect x="108" y="300" width="56" height="74" rx="10" fill="#2b1a14"/>'
	. '<path d="M120 300 112 232M136 300l0-80M152 300l12-70" stroke="#2b1a14" stroke-width="6" stroke-linecap="round"/>'
	. '<path d="M106 226q6-22 14 0zM128 214q8-24 16 0zM158 224q10-20 14 2z" fill="#d9a54a"/>'
	. '<rect x="236" y="318" width="30" height="56" rx="4" fill="#d9a54a"/><rect x="240" y="284" width="22" height="38" rx="3" fill="#b8323a"/><path d="M240 284l22-14v14z" fill="#8e1f28"/>'
	. '<rect x="286" y="330" width="40" height="44" rx="8" fill="#c94f6d"/><rect x="298" y="300" width="16" height="32" rx="3" fill="#2b1a14"/>'
	. '</svg>';

// Gallery photos: free-licence Unsplash photos, imported into the Media
// Library so WordPress generates responsive sizes (srcset) for them.
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';
require_once ABSPATH . 'wp-admin/includes/image.php';

$photos = array(
	array( 'Knotless braids', 'photo-1648010035195-6b0a56e14667', 'Anthony McKissic', 'anthonymckissic42', 'Woman with long knotless box braids finished with pink beads' ),
	array( 'Cornrows', 'photo-1594254773847-9fce26e950bc', 'Alex Robinson', 'aliixar', 'Close-up of neat cornrows braided in a geometric pattern' ),
	array( 'Braiding in progress', 'photo-1757866332992-723bf8d6169c', 'Mohamed B.', 'bangscreative', 'Hands braiding dark hair into square sections' ),
	array( 'Soft glam', 'photo-1637851362556-46d07c374023', 'Reece van der Merwe', 'reecevandermerwe', 'Woman with glowing soft glam makeup and a red manicure' ),
	array( 'Bridal gele', 'photo-1788035962644-6a783701ac92', 'McFollis', 'thisismcfollis', 'Woman in a green gele headwrap with matching dress and necklace' ),
	array( 'Natural hair care', 'photo-1632765866070-3fadf25d3d5b', 'Good Faces Agency', 'goodfacesagency', 'Woman with a full afro and glossy lips' ),
	array( 'Gel manicure', 'photo-1632345031435-8727f6897d53', 'Giorgio Trovato', 'giorgiotrovato', 'Nail technician shaping a client\'s nails during a manicure' ),
	array( 'Nail art', 'photo-1720343409646-960f6dcccae3', 'Kingsley Hemans', 'hemansjr', 'Hands with long patterned nail art and gold rings' ),
	array( 'Styled and ready', 'photo-1762745103094-6760fab8eb50', 'Praise Judah', 'pjayth3kreator', 'Woman with freshly styled hair sitting in a salon chair' ),
);

$utm     = '?utm_source=amara_bookings_demo&utm_medium=referral';
$gallery = '<div class="amara-gallery">';
foreach ( $photos as $p ) {
	list( $label, $photo_id, $author, $handle, $alt ) = $p;
	$remote = 'https://images.unsplash.com/' . $photo_id . '?w=1000&h=1000&fit=crop&crop=faces,center&q=72&fm=jpg';

	// Download → Media Library. Fall back to the remote URL if the import fails.
	$img = '';
	$tmp = download_url( $remote, 30 );
	if ( ! is_wp_error( $tmp ) ) {
		$attachment_id = media_handle_sideload(
			array(
				'name'     => sanitize_title( $label ) . '.jpg',
				'tmp_name' => $tmp,
			),
			0,
			$label
		);
		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $tmp );
		} else {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
			wp_update_post(
				array(
					'ID'           => $attachment_id,
					'post_excerpt' => 'Photo by ' . $author . ' on Unsplash',
				)
			);
			$img = wp_get_attachment_image(
				$attachment_id,
				'large',
				false,
				array(
					'loading' => 'lazy',
					'sizes'   => '(min-width: 768px) 33vw, 50vw',
				)
			);
		}
	}
	if ( '' === $img ) {
		$img = '<img src="' . esc_url( $remote ) . '" alt="' . esc_attr( $alt ) . '" loading="lazy" width="1000" height="1000">';
	}

	$gallery .= '<figure class="amara-tile">' . $img
		. '<figcaption><strong>' . esc_html( $label ) . '</strong>'
		. '<span>Photo: <a href="' . esc_url( 'https://unsplash.com/@' . $handle . $utm ) . '" target="_blank" rel="noopener">' . esc_html( $author ) . '</a> / '
		. '<a href="' . esc_url( 'https://unsplash.com/' . $utm ) . '" target="_blank" rel="noopener">Unsplash</a></span>'
		. '</figcaption></figure>';
}
$gallery .= '</div>';

// ------------------------------------------------------------------ Pages.
$book_id    = $create_page( 'Book an Appointment', 'book', array() ); // Content added below once URL exists.
$book_url   = get_permalink( $book_id );
$wa_number  = '2348000000000';
$maps_url   = 'https://www.google.com/maps/search/?api=1&query=Wuse+2%2C+Abuja';
$sample_tag = '<p style="font-size:13px;opacity:.75;margin-top:8px">Sample content for this portfolio demo.</p>';

$settings                 = Amara_Settings::all();
$settings['booking_page'] = $book_id;
update_option( Amara_Settings::OPTION, $settings );

$home = array(
	$band(
		$ink,
		array(
			$row(
				array(
					$col(
						52,
						array(
							$text( '<p style="color:' . $gold . ';font-weight:700;margin:0">Wuse 2, Abuja · Open six days a week</p>', $gold, 16 ),
							$heading( 'Hair, makeup and nails, done beautifully.', 'h1', 58, 40, '#ffffff' ),
							$text( '<p>Silk presses, knotless braids, bridal glam and gel nails by a team that takes its time. Pick a service, choose a free slot and you are booked in under a minute.</p>', '#f2e4df', 18 ),
							$row(
								array(
									$button( 'Book now', $book_url, $gold, $ink ),
									$button( 'See prices', home_url( '/services-prices/' ), 'rgba(255,255,255,0.08)', '#ffffff' ),
								),
								array( 'flex_direction_mobile' => 'row', 'flex_gap' => $gap( 12 ) )
							),
						),
						array( 'flex_justify_content' => 'center' )
					),
					$col( 42, array( $html( $hero_svg ) ) ),
				),
				array( 'flex_align_items' => 'center', 'flex_justify_content' => 'space-between' )
			),
		),
		array( 'padding' => $pad( 64, 24, 88, 24 ), 'padding_mobile' => $pad( 36, 16, 48, 16 ) )
	),
	$band(
		$paper,
		array(
			$heading( 'Most booked this month', 'h2', 40, 30, $ink ),
			$text( '<p>Prices are fixed and include everything listed. No surprises at the till.</p>', $soft ),
			$row(
				array(
					$col( 31, array( $card( 'Knotless braids (medium)' ) ) ),
					$col( 31, array( $card( 'Soft glam' ) ) ),
					$col( 31, array( $card( 'Gel manicure' ) ) ),
				)
			),
		)
	),
	$band(
		$blush,
		array(
			$heading( 'What clients say', 'h2', 40, 30, $ink ),
			$row(
				array(
					$col( 31, array( $text( '<p style="font-size:20px;font-family:Playfair Display,serif">“My silk press lasted two full weeks and still moved like silk.”</p><p><strong>Client name</strong> · Silk press</p>', $ink ) ), array( 'background_background' => 'classic', 'background_color' => '#ffffff', 'padding' => $pad( 24, 24, 24, 24 ), 'border_radius' => array( 'unit' => 'px', 'top' => '20', 'right' => '20', 'bottom' => '20', 'left' => '20', 'isLinked' => true ) ) ),
					$col( 31, array( $text( '<p style="font-size:20px;font-family:Playfair Display,serif">“Booked at midnight, got a WhatsApp confirmation by morning.”</p><p><strong>Client name</strong> · Soft glam</p>', $ink ) ), array( 'background_background' => 'classic', 'background_color' => '#ffffff', 'padding' => $pad( 24, 24, 24, 24 ), 'border_radius' => array( 'unit' => 'px', 'top' => '20', 'right' => '20', 'bottom' => '20', 'left' => '20', 'isLinked' => true ) ) ),
					$col( 31, array( $text( '<p style="font-size:20px;font-family:Playfair Display,serif">“They tied my gele perfectly and were done right on time.”</p><p><strong>Client name</strong> · Gele tying</p>', $ink ) ), array( 'background_background' => 'classic', 'background_color' => '#ffffff', 'padding' => $pad( 24, 24, 24, 24 ), 'border_radius' => array( 'unit' => 'px', 'top' => '20', 'right' => '20', 'bottom' => '20', 'left' => '20', 'isLinked' => true ) ) ),
				)
			),
			$text( '<p style="font-size:13px">Sample reviews for this portfolio demo. Replace them with real client reviews.</p>', $soft, 13 ),
		)
	),
	$band(
		$paper,
		array(
			$row(
				array(
					$col( 46, array( $heading( 'Opening hours', 'h2', 36, 28, $ink ), $shortcode( '[amara_opening_hours]' ) ) ),
					$col(
						46,
						array(
							$heading( 'Find us in Wuse 2', 'h2', 36, 28, $ink ),
							$text( '<p>Amara Beauty Lounge<br>Wuse 2, Abuja, FCT</p><p>Easy parking, five minutes from Banex Junction. Message us on WhatsApp for directions.</p>' . $sample_tag, $soft ),
							$button( 'Open in Google Maps', $maps_url, $ink, '#ffffff', true ),
						)
					),
				),
				array( 'flex_justify_content' => 'space-between' )
			),
		)
	),
	$band(
		$ink,
		array(
			$heading( 'Ready for your next appointment?', 'h2', 40, 30, '#ffffff', 'center' ),
			$text( '<p style="text-align:center">See live availability and book in under a minute.</p>', '#f2e4df' ),
			$button( 'Book now', $book_url, $gold, $ink ),
		),
		array( 'flex_align_items' => 'center' )
	),
);

$page_header = function ( $title, $intro ) use ( $band, $heading, $text, $ink, $pad ) {
	return $band(
		$ink,
		array( $heading( $title, 'h1', 52, 38, '#ffffff' ), $text( '<p>' . $intro . '</p>', '#f2e4df', 18 ) ),
		array( 'padding' => $pad( 56, 24, 56, 24 ), 'padding_mobile' => $pad( 36, 16, 36, 16 ) )
	);
};

$services_page = array(
	$page_header( 'Services & Prices', 'All prices are in naira and include products. Tap “Book” on any service to see free times.' ),
	$band( $paper, array( $shortcode( '[amara_services_menu]' ) ) ),
);

$gallery_page = array(
	$page_header( 'Gallery', 'A look at the styles we do most.' ),
	$band(
		$paper,
		array(
			$html( $gallery ),
			$text( '<p style="font-size:13px">Free-licence stock photos from Unsplash, credited under each image. Replace them with the salon&#8217;s own work.</p>', $soft, 13 ),
		)
	),
);

$book_page = array(
	$page_header( 'Book an appointment', 'Choose a service, a date and one of the free times. We hold your slot straight away.' ),
	$band( $blush, array( $shortcode( '[amara_booking_form]' ) ) ),
);

$contact_page = array(
	$page_header( 'Contact', 'The fastest way to reach us is WhatsApp.' ),
	$band(
		$paper,
		array(
			$row(
				array(
					$col(
						46,
						array(
							$heading( 'Talk to us', 'h2', 32, 26, $ink ),
							$text( '<p>WhatsApp: +234 800 000 0000<br>Email: hello@example.com<br>Wuse 2, Abuja, FCT</p>' . $sample_tag, $soft ),
							$button( 'Chat on WhatsApp', 'https://wa.me/' . $wa_number, '#1f8f4e', '#ffffff', true ),
							$button( 'Open in Google Maps', $maps_url, $ink, '#ffffff', true ),
						)
					),
					$col( 46, array( $heading( 'Opening hours', 'h2', 32, 26, $ink ), $shortcode( '[amara_opening_hours]' ) ) ),
				),
				array( 'flex_justify_content' => 'space-between' )
			),
		)
	),
);

$home_id     = $create_page( 'Home', 'home', $home );
$services_id = $create_page( 'Services & Prices', 'services-prices', $services_page );
$gallery_id  = $create_page( 'Gallery', 'gallery', $gallery_page );
$contact_id  = $create_page( 'Contact', 'contact', $contact_page );
update_post_meta( $book_id, '_elementor_data', wp_slash( wp_json_encode( $book_page ) ) );

update_option( 'show_on_front', 'page' );
update_option( 'page_on_front', $home_id );

// ------------------------------------------------------------------- Menu.
$menu_id = wp_create_nav_menu( 'Main menu' );
foreach ( array( $home_id, $services_id, $gallery_id, $book_id, $contact_id ) as $page_id ) {
	wp_update_nav_menu_item(
		$menu_id,
		0,
		array(
			'menu-item-object-id' => $page_id,
			'menu-item-object'    => 'page',
			'menu-item-type'      => 'post_type',
			'menu-item-status'    => 'publish',
		)
	);
}
set_theme_mod(
	'nav_menu_locations',
	array(
		'menu-1' => $menu_id, // Header only: a footer menu would just repeat it.
	)
);

// ------------------------------------------------- Theme look (Additional CSS).
wp_update_custom_css_post(
	'
body{background:#fffaf8;color:#2b1a14;font-family:"DM Sans",system-ui,sans-serif}
.site-header{background:#2b1a14;padding:14px 16px;max-width:none;position:sticky;top:0;z-index:999;box-shadow:0 6px 20px -12px rgba(0,0,0,.6)}
.admin-bar .site-header{top:32px}
@media(max-width:782px){.admin-bar .site-header{top:46px}}
@media(max-width:600px){.admin-bar .site-header{top:0}}
html{scroll-padding-top:96px}
.site-header .header-inner,.site-footer .footer-inner{max-width:1180px;margin:0 auto}
.site-header .site-title a,.site-header .site-title,.site-header a{color:#fff;font-family:"Playfair Display",Georgia,serif}
.site-header .site-title{font-size:24px;font-weight:600;margin:0}
.site-header .site-description{color:#e9b7ad;font-size:13px}
.site-navigation ul.menu li a{color:#fff;font-family:"DM Sans",system-ui,sans-serif;font-weight:500;padding:10px 12px}
.site-navigation ul.menu li.current-menu-item>a{color:#d9a54a}
.site-navigation-toggle-holder .site-navigation-toggle{color:#fff;background:transparent;border-color:#6b5048}
.site-navigation-dropdown ul.menu li a{background:#2b1a14;color:#fff}
.site-footer{background:#1c110d;color:#cdb3ab;padding:18px 16px;font-size:14px}
.site-footer .site-branding,.site-footer .site-description{display:none!important}
.site-footer .footer-inner{justify-content:center;text-align:center}
.site-footer .copyright p{margin:0}
.site-footer .copyright p::before{content:"\00A9  Amara Beauty Lounge. "}
.amara-hero-art{display:block;width:100%;height:auto;max-width:460px;margin:0 auto}
.amara-gallery{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.amara-tile{margin:0}
.amara-tile img{display:block;width:100%;height:auto;aspect-ratio:1/1;object-fit:cover;border-radius:18px;background:#f7dcd6}
.amara-tile figcaption{display:flex;flex-direction:column;gap:2px;margin-top:10px}
.amara-tile figcaption strong{font-weight:600;font-size:17px}
.amara-tile figcaption span{font-size:13px;color:#6b5048}
.amara-tile figcaption a{color:inherit;text-decoration:underline}
@media(min-width:768px){.amara-gallery{grid-template-columns:repeat(3,minmax(0,1fr));gap:24px}}
'
);

// ---------------------------------------------------------- Sample bookings.
$repo  = new Amara_Booking_Repository();
$avail = new Amara_Availability( $repo );
$seed  = array(
	array( 0, 'Silk press', 'Adaeze O.', 'confirmed' ),
	array( 0, 'Gel manicure', 'Fatima B.', 'pending' ),
	array( 1, 'Knotless braids (medium)', 'Ngozi E.', 'pending' ),
	array( 2, 'Soft glam', 'Kemi A.', 'confirmed' ),
);
foreach ( $seed as $s ) {
	$date  = ( new DateTimeImmutable( 'today', wp_timezone() ) )->modify( '+' . $s[0] . ' days' )->format( 'Y-m-d' );
	$slots = $avail->get_free_slots( $service_ids[ $s[1] ], $date );
	if ( is_wp_error( $slots ) || ! $slots ) {
		continue;
	}
	$slot = $slots[ (int) floor( count( $slots ) / 3 ) ];
	$id   = $repo->create_if_free(
		array(
			'service_id'    => $service_ids[ $s[1] ],
			'customer_name' => $s[2],
			'phone'         => '0800 000 0000',
			'email'         => 'client@example.com',
			'booking_date'  => $date,
			'start_time'    => $slot['start'] . ':00',
			'end_time'      => $slot['end'] . ':00',
			'notes'         => 'Sample booking',
		)
	);
	if ( ! is_wp_error( $id ) ) {
		$repo->update_status( $id, $s[3] );
	}
}

flush_rewrite_rules();
if ( class_exists( '\Elementor\Plugin' ) ) {
	\Elementor\Plugin::$instance->files_manager->clear_cache();
}
echo 'Amara site ready';
