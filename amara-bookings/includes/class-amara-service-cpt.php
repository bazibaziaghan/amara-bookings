<?php
/**
 * "Service" custom post type, its category taxonomy and its meta fields.
 *
 * @package Amara_Bookings
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Amara_Service_CPT
 *
 * A service is something the salon sells (e.g. "Knotless braids").
 * Title = service name, meta = duration (minutes) and price (whole naira),
 * taxonomy = category (Hair, Makeup, Nails).
 */
class Amara_Service_CPT {

	/** Post type key. Prefixed so it can't clash with a theme's "service" type. */
	const POST_TYPE = 'amara_service';

	/** Taxonomy key for Hair / Makeup / Nails. */
	const TAXONOMY = 'amara_service_cat';

	/** Meta keys. The leading underscore hides them from the "Custom Fields" box. */
	const META_DURATION = '_amara_duration';
	const META_PRICE    = '_amara_price';

	/** Nonce action + field name for the meta box form. */
	const NONCE_ACTION = 'amara_save_service_meta';
	const NONCE_NAME   = 'amara_service_meta_nonce';

	/** Allowed duration range, in minutes. */
	const MIN_DURATION = 5;
	const MAX_DURATION = 600;

	/**
	 * Attach every method of this class to the WordPress hook that needs it.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'init', array( $this, 'register_post_type' ) );
		add_action( 'init', array( $this, 'register_taxonomy' ) );
		add_action( 'init', array( $this, 'register_meta' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		// "save_post_{post_type}" only fires for our post type, so no type check is needed.
		add_action( 'save_post_' . self::POST_TYPE, array( $this, 'save_meta' ) );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( $this, 'add_admin_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( $this, 'render_admin_column' ), 10, 2 );
	}

	/**
	 * Register the "amara_service" post type.
	 *
	 * @return void
	 */
	public function register_post_type() {
		$labels = array(
			'name'               => __( 'Services', 'amara-bookings' ),
			'singular_name'      => __( 'Service', 'amara-bookings' ),
			'add_new'            => __( 'Add Service', 'amara-bookings' ),
			'add_new_item'       => __( 'Add New Service', 'amara-bookings' ),
			'edit_item'          => __( 'Edit Service', 'amara-bookings' ),
			'new_item'           => __( 'New Service', 'amara-bookings' ),
			'view_item'          => __( 'View Service', 'amara-bookings' ),
			'search_items'       => __( 'Search Services', 'amara-bookings' ),
			'not_found'          => __( 'No services found.', 'amara-bookings' ),
			'not_found_in_trash' => __( 'No services found in Trash.', 'amara-bookings' ),
			'all_items'          => __( 'All Services', 'amara-bookings' ),
			'menu_name'          => __( 'Services', 'amara-bookings' ),
		);

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => $labels,
				'public'       => true,
				'show_in_rest' => true,  // Block editor + REST access.
				'has_archive'  => false, // The "Services & Prices" page is built in Elementor instead.
				'rewrite'      => array( 'slug' => 'service' ),
				'menu_icon'    => 'dashicons-art',
				'supports'     => array( 'title', 'editor', 'excerpt', 'thumbnail' ),
			)
		);
	}

	/**
	 * Register the service category taxonomy (Hair, Makeup, Nails).
	 *
	 * Hierarchical = behaves like post categories (checkbox list), not tags.
	 *
	 * @return void
	 */
	public function register_taxonomy() {
		register_taxonomy(
			self::TAXONOMY,
			self::POST_TYPE,
			array(
				'labels'            => array(
					'name'          => __( 'Service Categories', 'amara-bookings' ),
					'singular_name' => __( 'Service Category', 'amara-bookings' ),
					'menu_name'     => __( 'Categories', 'amara-bookings' ),
				),
				'hierarchical'      => true,
				'show_in_rest'      => true,
				'show_admin_column' => true,
				'rewrite'           => array( 'slug' => 'service-category' ),
			)
		);
	}

	/**
	 * Register duration and price as typed, sanitised meta.
	 *
	 * Registering meta means WordPress itself runs our sanitize callback on
	 * every write (meta box, REST API, or code), not just our form.
	 *
	 * @return void
	 */
	public function register_meta() {
		register_post_meta(
			self::POST_TYPE,
			self::META_DURATION,
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 60,
				'show_in_rest'      => true,
				'sanitize_callback' => array( $this, 'sanitize_duration' ),
				'auth_callback'     => array( $this, 'can_edit_meta' ),
			)
		);

		register_post_meta(
			self::POST_TYPE,
			self::META_PRICE,
			array(
				'type'              => 'integer',
				'single'            => true,
				'default'           => 0,
				'show_in_rest'      => true,
				'sanitize_callback' => 'absint',
				'auth_callback'     => array( $this, 'can_edit_meta' ),
			)
		);
	}

	/**
	 * Force a duration into a whole number inside the allowed range.
	 *
	 * @param mixed $value Raw value.
	 * @return int Minutes.
	 */
	public function sanitize_duration( $value ) {
		$minutes = absint( $value );
		return min( max( $minutes, self::MIN_DURATION ), self::MAX_DURATION );
	}

	/**
	 * Who may change our protected meta: anyone who can edit this service.
	 *
	 * WordPress passes more arguments; we only need the post ID.
	 *
	 * @param bool   $allowed  Current decision (ignored).
	 * @param string $meta_key Meta key (ignored).
	 * @param int    $post_id  Post being edited.
	 * @return bool
	 */
	public function can_edit_meta( $allowed, $meta_key, $post_id ) {
		return current_user_can( 'edit_post', $post_id );
	}

	/**
	 * Add the "Service details" box to the service edit screen.
	 *
	 * @return void
	 */
	public function add_meta_box() {
		add_meta_box(
			'amara_service_details',
			__( 'Service details', 'amara-bookings' ),
			array( $this, 'render_meta_box' ),
			self::POST_TYPE,
			'side',
			'high'
		);
	}

	/**
	 * Print the meta box HTML: a nonce plus two number inputs.
	 *
	 * @param WP_Post $post The service being edited.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );

		$duration = self::get_duration( $post->ID );
		$price    = self::get_price( $post->ID );
		?>
		<p>
			<label for="amara_duration"><?php esc_html_e( 'Duration (minutes)', 'amara-bookings' ); ?></label><br>
			<input type="number" id="amara_duration" name="amara_duration"
				value="<?php echo esc_attr( $duration ); ?>"
				min="<?php echo esc_attr( self::MIN_DURATION ); ?>"
				max="<?php echo esc_attr( self::MAX_DURATION ); ?>"
				step="5" class="small-text" required>
		</p>
		<p>
			<label for="amara_price"><?php esc_html_e( 'Price (₦)', 'amara-bookings' ); ?></label><br>
			<input type="number" id="amara_price" name="amara_price"
				value="<?php echo esc_attr( $price ); ?>"
				min="0" step="100" class="regular-text" required>
		</p>
		<?php
	}

	/**
	 * Save the meta box values when a service is saved.
	 *
	 * Each early return is a security or sanity guard.
	 *
	 * @param int $post_id ID of the service being saved.
	 * @return void
	 */
	public function save_meta( $post_id ) {
		// 1. Our form must be in the request, with a valid nonce (proves it came from our screen).
		if ( ! isset( $_POST[ self::NONCE_NAME ] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) );
		if ( ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		// 2. Ignore autosaves and revisions; only real saves count.
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		// 3. The current user must be allowed to edit this exact post.
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// 4. Sanitise and store. register_meta() sanitises again on write.
		if ( isset( $_POST['amara_duration'] ) ) {
			$duration = $this->sanitize_duration( absint( wp_unslash( $_POST['amara_duration'] ) ) );
			update_post_meta( $post_id, self::META_DURATION, $duration );
		}

		if ( isset( $_POST['amara_price'] ) ) {
			update_post_meta( $post_id, self::META_PRICE, absint( wp_unslash( $_POST['amara_price'] ) ) );
		}
	}

	/**
	 * Add Duration and Price columns to the Services list, right after Title.
	 *
	 * @param array $columns Existing columns (key => label).
	 * @return array
	 */
	public function add_admin_columns( $columns ) {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['amara_duration'] = __( 'Duration', 'amara-bookings' );
				$new['amara_price']    = __( 'Price', 'amara-bookings' );
			}
		}
		return $new;
	}

	/**
	 * Print the value of one of our custom columns for one row.
	 *
	 * @param string $column  Column key.
	 * @param int    $post_id Row's post ID.
	 * @return void
	 */
	public function render_admin_column( $column, $post_id ) {
		if ( 'amara_duration' === $column ) {
			/* translators: %d: number of minutes. */
			echo esc_html( sprintf( __( '%d min', 'amara-bookings' ), self::get_duration( $post_id ) ) );
		} elseif ( 'amara_price' === $column ) {
			echo esc_html( self::format_price( self::get_price( $post_id ) ) );
		}
	}

	/*
	 * ------------------------------------------------------------------
	 * Static helpers used by the rest of the plugin (availability, form,
	 * emails, Elementor widget), so meta keys live in one place only.
	 * ------------------------------------------------------------------
	 */

	/**
	 * Service duration in minutes.
	 *
	 * @param int $service_id Service post ID.
	 * @return int
	 */
	public static function get_duration( $service_id ) {
		return absint( get_post_meta( $service_id, self::META_DURATION, true ) );
	}

	/**
	 * Service price in whole naira.
	 *
	 * @param int $service_id Service post ID.
	 * @return int
	 */
	public static function get_price( $service_id ) {
		return absint( get_post_meta( $service_id, self::META_PRICE, true ) );
	}

	/**
	 * Format a naira amount for display, e.g. 25000 → "₦25,000".
	 *
	 * Returns plain text: the caller must still escape it when printing.
	 *
	 * @param int $amount Whole naira.
	 * @return string
	 */
	public static function format_price( $amount ) {
		return '₦' . number_format_i18n( absint( $amount ) );
	}
}
