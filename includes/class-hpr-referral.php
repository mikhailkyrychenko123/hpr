<?php
/**
 * Front-end referral sharing interface.
 *
 * @package HPR_Referral
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HPR_Referral {
	/**
	 * Register front-end integrations.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_account_endpoint' ), 0 );
		add_action( 'init', array( __CLASS__, 'maybe_upgrade_schema' ), 1 );
		add_action( 'init', array( __CLASS__, 'capture_referral' ), 2 );
		add_action( 'template_redirect', array( __CLASS__, 'prevent_account_page_cache' ), 0 );
		add_action( 'user_register', array( __CLASS__, 'record_registration' ), 10, 1 );
		add_action( 'um_registration_complete', array( __CLASS__, 'sync_um_registration' ), 20, 3 );
		add_action( 'um_after_user_is_approved', array( __CLASS__, 'sync_um_approval' ), 10, 1 );
		add_action( 'added_user_meta', array( __CLASS__, 'sync_um_status_meta' ), 10, 4 );
		add_action( 'updated_user_meta', array( __CLASS__, 'sync_um_status_meta' ), 10, 4 );
		add_filter( 'woocommerce_coupon_is_valid', array( __CLASS__, 'validate_referral_coupon' ), 10, 3 );
		add_shortcode( 'hpr_referral_button', array( __CLASS__, 'render_shortcode' ) );
		add_shortcode( 'hpr_referrals_account', array( __CLASS__, 'render_account_shortcode' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'add_woocommerce_account_menu_item' ), 40 );
		add_action( 'woocommerce_account_hpr-referrals_endpoint', array( __CLASS__, 'render_account_endpoint' ) );
		add_filter( 'um_account_page_default_tabs_hook', array( __CLASS__, 'add_ultimate_member_account_tab' ), 100 );
		add_filter( 'um_account_content_hook_hpr_referrals', array( __CLASS__, 'render_ultimate_member_account_tab' ), 20 );

		if ( class_exists( 'WooCommerce' ) ) {
			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_for_product' ), 35 );
			add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'handle_order_status_changed' ), 10, 4 );
			add_action( 'woocommerce_order_refunded', array( __CLASS__, 'handle_order_refund' ), 10, 2 );
		}
	}

	/**
	 * Register the optional WooCommerce My Account endpoint.
	 *
	 * @return void
	 */
	public static function register_account_endpoint() {
		add_rewrite_endpoint( 'hpr-referrals', EP_ROOT | EP_PAGES );

		if ( HPR_REFERRAL_VERSION !== get_option( 'hpr_referral_rewrite_version' ) ) {
			flush_rewrite_rules( false );
			update_option( 'hpr_referral_rewrite_version', HPR_REFERRAL_VERSION );
		}
	}

	/**
	 * Add the referral dashboard to the WooCommerce account navigation.
	 *
	 * @param array $items Existing account menu items.
	 * @return array
	 */
	public static function add_woocommerce_account_menu_item( $items ) {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return $items;
		}

		$logout = isset( $items['customer-logout'] ) ? $items['customer-logout'] : null;
		unset( $items['customer-logout'] );
		$items['hpr-referrals'] = 'Referrals & Rewards';

		if ( null !== $logout ) {
			$items['customer-logout'] = $logout;
		}

		return $items;
	}

	/**
	 * Render the WooCommerce account endpoint.
	 *
	 * @return void
	 */
	public static function render_account_endpoint() {
		echo do_shortcode( '[hpr_referrals_account]' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Add an optional tab to Ultimate Member's account page.
	 *
	 * @param array $tabs Existing account tabs.
	 * @return array
	 */
	public static function add_ultimate_member_account_tab( $tabs ) {
		if ( ! function_exists( 'UM' ) ) {
			return $tabs;
		}

		$tabs[150]['hpr_referrals'] = array(
			'icon'   => 'um-faicon-gift',
			'title'  => 'Referrals & Rewards',
			'custom' => true,
		);

		return $tabs;
	}

	/**
	 * Render the Ultimate Member account tab.
	 *
	 * @param string $output Existing tab output.
	 * @return string
	 */
	public static function render_ultimate_member_account_tab( $output = '' ) {
		return do_shortcode( '[hpr_referrals_account]' );
	}

	/**
	 * Create the token and event tables during activation.
	 *
	 * @return void
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset_collate = $wpdb->get_charset_collate();
		$tokens_table    = self::get_tokens_table();
		$events_table    = self::get_events_table();
		$referrals_table = self::get_referrals_table();

		$tokens_sql = "CREATE TABLE {$tokens_table} (
			user_id bigint(20) unsigned NOT NULL,
			token_hash char(64) NOT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (user_id),
			UNIQUE KEY token_hash (token_hash)
		) {$charset_collate};";

		$events_sql = "CREATE TABLE {$events_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			referrer_user_id bigint(20) unsigned NOT NULL,
			referred_user_id bigint(20) unsigned NULL,
			token_hash char(64) NOT NULL,
			event_type varchar(32) NOT NULL DEFAULT 'click',
			object_id bigint(20) unsigned NULL,
			visitor_hash char(64) NOT NULL DEFAULT '',
			event_details longtext NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY referrer_user_id (referrer_user_id),
			KEY referred_user_id (referred_user_id),
			KEY token_hash (token_hash),
			KEY object_id (object_id),
			KEY visitor_hash (visitor_hash),
			KEY event_created (event_type,created_at)
		) {$charset_collate};";

		$referrals_sql = "CREATE TABLE {$referrals_table} (
			referred_user_id bigint(20) unsigned NOT NULL,
			referrer_user_id bigint(20) unsigned NOT NULL,
			token_hash char(64) NOT NULL,
			account_status varchar(32) NOT NULL DEFAULT 'pending',
			friend_coupon_status varchar(32) NOT NULL DEFAULT 'pending_approval',
			referrer_coupon_status varchar(32) NOT NULL DEFAULT 'pending_first_order',
			registered_at datetime NOT NULL,
			approved_at datetime NULL,
			order_id bigint(20) unsigned NULL,
			friend_coupon_id bigint(20) unsigned NULL,
			referrer_coupon_id bigint(20) unsigned NULL,
			PRIMARY KEY  (referred_user_id),
			KEY referrer_user_id (referrer_user_id),
			KEY token_hash (token_hash),
			KEY account_status (account_status)
		) {$charset_collate};";

		dbDelta( $tokens_sql );
		dbDelta( $events_sql );
		dbDelta( $referrals_sql );
		self::ensure_account_page();
		update_option( 'hpr_referral_db_version', HPR_REFERRAL_VERSION );
	}

	/**
	 * Upgrade storage when the plugin is updated while active.
	 *
	 * @return void
	 */
	public static function maybe_upgrade_schema() {
		if ( HPR_REFERRAL_VERSION !== get_option( 'hpr_referral_db_version' ) ) {
			self::install();
		}
	}

	/**
	 * Create the standalone referral account page once.
	 *
	 * @return int
	 */
	private static function ensure_account_page() {
		$page_id = absint( get_option( 'hpr_referral_account_page_id' ) );
		$page    = $page_id ? get_post( $page_id ) : null;
		if ( $page && 'trash' !== $page->post_status ) {
			return $page_id;
		}

		$existing = get_page_by_path( 'referrals-rewards', OBJECT, 'page' );
		if ( $existing && has_shortcode( $existing->post_content, 'hpr_referrals_account' ) ) {
			update_option( 'hpr_referral_account_page_id', $existing->ID );
			return (int) $existing->ID;
		}

		$new_page_id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Referrals & Rewards',
				'post_name'    => 'referrals-rewards',
				'post_content' => '[hpr_referrals_account]',
			),
			true
		);

		if ( ! is_wp_error( $new_page_id ) && $new_page_id ) {
			update_option( 'hpr_referral_account_page_id', absint( $new_page_id ) );
			return absint( $new_page_id );
		}

		return 0;
	}

	/**
	 * Get the token table name.
	 *
	 * @return string
	 */
	private static function get_tokens_table() {
		global $wpdb;
		return $wpdb->prefix . 'hpr_referral_tokens';
	}

	/**
	 * Get the event table name.
	 *
	 * @return string
	 */
	private static function get_events_table() {
		global $wpdb;
		return $wpdb->prefix . 'hpr_referral_events';
	}

	/**
	 * Get the referral relationship table name.
	 *
	 * @return string
	 */
	private static function get_referrals_table() {
		global $wpdb;
		return $wpdb->prefix . 'hpr_referrals';
	}

	/**
	 * Record one immutable event in a referral journey.
	 *
	 * @param int    $referrer_id   Referring member ID.
	 * @param string $token_hash    Hashed referral token.
	 * @param string $event_type    Event key.
	 * @param int    $referred_id   Referred member ID.
	 * @param int    $object_id     Related WooCommerce object ID.
	 * @param array  $details       Event-specific values.
	 * @param string $visitor_hash  Anonymous browser identifier hash.
	 * @return void
	 */
	private static function record_event( $referrer_id, $token_hash, $event_type, $referred_id = 0, $object_id = 0, $details = array(), $visitor_hash = '' ) {
		global $wpdb;

		$wpdb->insert(
			self::get_events_table(),
			array(
				'referrer_user_id' => absint( $referrer_id ),
				'referred_user_id' => absint( $referred_id ) ? absint( $referred_id ) : null,
				'token_hash'       => sanitize_text_field( $token_hash ),
				'event_type'       => sanitize_key( $event_type ),
				'object_id'        => absint( $object_id ) ? absint( $object_id ) : null,
				'visitor_hash'     => preg_match( '/^[a-f0-9]{64}$/', $visitor_hash ) ? $visitor_hash : '',
				'event_details'    => ! empty( $details ) ? wp_json_encode( $details ) : null,
				'created_at'       => current_time( 'mysql', true ),
			),
			array( '%d', '%d', '%s', '%s', '%d', '%s', '%s', '%s' )
		);
	}

	/**
	 * Return a stable, anonymous browser identifier for repeat-visit attribution.
	 *
	 * @return string Hashed visitor identifier.
	 */
	private static function get_visitor_hash() {
		$visitor = isset( $_COOKIE['hpr_referral_visitor'] ) && is_string( $_COOKIE['hpr_referral_visitor'] ) ? sanitize_text_field( wp_unslash( $_COOKIE['hpr_referral_visitor'] ) ) : '';
		if ( ! preg_match( '/^[a-f0-9]{32}$/', $visitor ) ) {
			try {
				$visitor = bin2hex( random_bytes( 16 ) );
			} catch ( Exception $exception ) {
				return '';
			}

			$cookie_path = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
			$options     = array(
				'expires'  => time() + ( 30 * DAY_IN_SECONDS ),
				'path'     => $cookie_path,
				'secure'   => is_ssl() || 'https' === wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ),
				'httponly' => true,
				'samesite' => 'Lax',
			);
			if ( defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ) {
				$options['domain'] = COOKIE_DOMAIN;
			}
			setcookie( 'hpr_referral_visitor', $visitor, $options );
			$_COOKIE['hpr_referral_visitor'] = $visitor;
		}

		return hash( 'sha256', $visitor );
	}

	/**
	 * Get or create a stable random referral token for a WordPress account.
	 *
	 * @param int $user_id WordPress user ID.
	 * @return string
	 */
	public static function get_user_token( $user_id ) {
		global $wpdb;

		$user_id = absint( $user_id );
		if ( ! $user_id ) {
			return '';
		}

		$existing = get_user_meta( $user_id, 'hpr_referral_token', true );
		if ( is_string( $existing ) && preg_match( '/^[a-f0-9]{48}$/', $existing ) ) {
			$existing_hash = hash( 'sha256', $existing );
			$stored_hash   = $wpdb->get_var( $wpdb->prepare( 'SELECT token_hash FROM ' . self::get_tokens_table() . ' WHERE user_id = %d', $user_id ) );
			if ( $stored_hash && hash_equals( $stored_hash, $existing_hash ) ) {
				return $existing;
			}
			if ( $stored_hash ) {
				$updated = $wpdb->update( self::get_tokens_table(), array( 'token_hash' => $existing_hash ), array( 'user_id' => $user_id ), array( '%s' ), array( '%d' ) );
				return false === $updated ? '' : $existing;
			}

			$restored = $wpdb->insert( self::get_tokens_table(), array( 'user_id' => $user_id, 'token_hash' => $existing_hash, 'created_at' => current_time( 'mysql', true ) ), array( '%d', '%s', '%s' ) );
			return false === $restored ? '' : $existing;
		}

		try {
			$token = bin2hex( random_bytes( 24 ) );
		} catch ( Exception $exception ) {
			return '';
		}

		$token_hash = hash( 'sha256', $token );
		$inserted   = $wpdb->insert(
			self::get_tokens_table(),
			array(
				'user_id'    => $user_id,
				'token_hash' => $token_hash,
				'created_at' => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s' )
		);

		if ( false === $inserted ) {
			$existing_user = $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM ' . self::get_tokens_table() . ' WHERE user_id = %d', $user_id ) );
			if ( $existing_user ) {
				return get_user_meta( $user_id, 'hpr_referral_token', true );
			}
			return '';
		}

		update_user_meta( $user_id, 'hpr_referral_token', $token );
		return $token;
	}

	/**
	 * Capture referral clicks before page rendering or age-gate redirects.
	 *
	 * @return void
	 */
	public static function capture_referral() {
		if ( ! isset( $_GET['hpr_ref'] ) ) {
			return;
		}
		if ( ! is_string( $_GET['hpr_ref'] ) ) {
			self::redirect_without_referral_param();
		}

		$token = strtolower( sanitize_text_field( wp_unslash( $_GET['hpr_ref'] ) ) );
		if ( ! preg_match( '/^[a-f0-9]{48}$/', $token ) ) {
			self::redirect_without_referral_param();
			return;
		}

		global $wpdb;
		$token_hash  = hash( 'sha256', $token );
		$referrer_id = absint( $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM ' . self::get_tokens_table() . ' WHERE token_hash = %s', $token_hash ) ) );
		if ( ! $referrer_id ) {
			self::redirect_without_referral_param();
			return;
		}
		self::send_no_cache_headers();

		if ( get_current_user_id() !== $referrer_id ) {
			$visitor_hash = self::get_visitor_hash();
			self::record_event( $referrer_id, $token_hash, 'click', 0, 0, array(), $visitor_hash );

			if ( ! self::get_cookie_referrer_id() ) {
				self::set_attribution_cookie( $token );
			}
		}

		self::redirect_without_referral_param();
	}

	/**
	 * Remove referral tokens from the address bar after processing a link.
	 *
	 * @return void
	 */
	private static function redirect_without_referral_param() {
		self::send_no_cache_headers();
		$clean_url = remove_query_arg( 'hpr_ref' );
		wp_safe_redirect( $clean_url ? $clean_url : home_url( '/' ), 302, 'HPR Refer a Friend' );
		exit;
	}

	/**
	 * Prevent shared page caches from storing account-specific referral data.
	 *
	 * @return void
	 */
	public static function prevent_account_page_cache() {
		$page_id = absint( get_option( 'hpr_referral_account_page_id' ) );
		$has_account_shortcode = false;
		if ( is_singular() ) {
			$queried_post = get_post( get_queried_object_id() );
			$has_account_shortcode = $queried_post && (
				has_shortcode( $queried_post->post_content, 'hpr_referrals_account' ) ||
				has_shortcode( $queried_post->post_content, 'ultimatemember_account' ) ||
				has_shortcode( $queried_post->post_content, 'ultimatemember' )
			);
		}
		$woocommerce_account_endpoint = function_exists( 'is_account_page' ) && is_account_page() && function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'hpr-referrals' );
		if ( ( $page_id && is_page( $page_id ) ) || $has_account_shortcode || $woocommerce_account_endpoint ) {
			self::send_no_cache_headers();
		}
	}

	/**
	 * Tell WordPress and compatible cache plugins not to cache referral pages.
	 *
	 * @return void
	 */
	private static function send_no_cache_headers() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		if ( ! headers_sent() ) {
			nocache_headers();
		}
	}

	/**
	 * Set first-touch attribution for thirty days.
	 *
	 * @param string $token Referral token.
	 * @return void
	 */
	private static function set_attribution_cookie( $token ) {
		$cookie_path = defined( 'COOKIEPATH' ) && COOKIEPATH ? COOKIEPATH : '/';
		$options     = array(
			'expires'  => time() + ( 30 * DAY_IN_SECONDS ),
			'path'     => $cookie_path,
			'secure'   => is_ssl() || 'https' === wp_parse_url( home_url( '/' ), PHP_URL_SCHEME ),
			'httponly' => true,
			'samesite' => 'Lax',
		);

		if ( defined( 'COOKIE_DOMAIN' ) && COOKIE_DOMAIN ) {
			$options['domain'] = COOKIE_DOMAIN;
		}

		setcookie( 'hpr_referral', $token, $options );
		$_COOKIE['hpr_referral'] = $token;
	}

	/**
	 * Resolve the referring account stored in the attribution cookie.
	 *
	 * @return int
	 */
	public static function get_cookie_referrer_id() {
		if ( empty( $_COOKIE['hpr_referral'] ) || ! is_string( $_COOKIE['hpr_referral'] ) ) {
			return 0;
		}

		$token = strtolower( sanitize_text_field( wp_unslash( $_COOKIE['hpr_referral'] ) ) );
		if ( ! preg_match( '/^[a-f0-9]{48}$/', $token ) ) {
			return 0;
		}

		global $wpdb;
		$referrer_id = absint( $wpdb->get_var( $wpdb->prepare( 'SELECT user_id FROM ' . self::get_tokens_table() . ' WHERE token_hash = %s', hash( 'sha256', $token ) ) ) );
		return get_current_user_id() === $referrer_id ? 0 : $referrer_id;
	}

	/**
	 * Attribute a newly registered account to the saved first-touch referral.
	 *
	 * @param int $user_id New WordPress user ID.
	 * @return void
	 */
	public static function record_registration( $user_id ) {
		global $wpdb;

		$user_id = absint( $user_id );
		if ( ! $user_id || ( is_admin() && ! wp_doing_ajax() ) ) {
			return;
		}

		$referrer_id = self::get_cookie_referrer_id();
		if ( ! $referrer_id || $referrer_id === $user_id ) {
			return;
		}

		$existing_referral = $wpdb->get_var( $wpdb->prepare( 'SELECT referred_user_id FROM ' . self::get_referrals_table() . ' WHERE referred_user_id = %d', $user_id ) );
		if ( $existing_referral ) {
			return;
		}

		$token      = isset( $_COOKIE['hpr_referral'] ) && is_string( $_COOKIE['hpr_referral'] ) ? strtolower( sanitize_text_field( wp_unslash( $_COOKIE['hpr_referral'] ) ) ) : '';
		$token_hash = preg_match( '/^[a-f0-9]{48}$/', $token ) ? hash( 'sha256', $token ) : '';
		if ( ! $token_hash ) {
			return;
		}

		$account_status      = self::get_user_account_status( $user_id );
		$friend_coupon_state = 'approved' === $account_status ? 'pending_issuance' : 'pending_approval';
		$inserted            = $wpdb->insert(
			self::get_referrals_table(),
			array(
				'referred_user_id'      => $user_id,
				'referrer_user_id'      => $referrer_id,
				'token_hash'            => $token_hash,
				'account_status'        => $account_status,
				'friend_coupon_status'  => $friend_coupon_state,
				'referrer_coupon_status' => 'pending_first_order',
				'registered_at'         => current_time( 'mysql', true ),
				'approved_at'           => 'approved' === $account_status ? current_time( 'mysql', true ) : null,
			),
			array( '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s' )
		);

		if ( false === $inserted ) {
			return;
		}

		self::record_event( $referrer_id, $token_hash, 'registration', $user_id, 0, array( 'status' => $account_status ), self::get_visitor_hash() );

		if ( 'approved' === $account_status ) {
			self::maybe_issue_friend_coupon( $user_id );
		}
	}

	/**
	 * Sync the final approval state after an Ultimate Member registration.
	 *
	 * @param int   $user_id        Registered user ID.
	 * @param array $submitted_data Registration data.
	 * @param array $form_data      Ultimate Member form data.
	 * @return void
	 */
	public static function sync_um_registration( $user_id, $submitted_data = array(), $form_data = array() ) {
		self::record_registration( $user_id );
		self::update_referral_account_status( $user_id );
	}

	/**
	 * Sync a later Ultimate Member approval action.
	 *
	 * @param int $user_id Approved user ID.
	 * @return void
	 */
	public static function sync_um_approval( $user_id ) {
		self::update_referral_account_status( $user_id );
	}

	/**
	 * Keep referral state aligned when Ultimate Member changes account_status.
	 *
	 * @param int    $meta_id    User meta ID.
	 * @param int    $user_id    User ID.
	 * @param string $meta_key   Meta key.
	 * @param mixed  $meta_value Meta value.
	 * @return void
	 */
	public static function sync_um_status_meta( $meta_id, $user_id, $meta_key, $meta_value ) {
		if ( 'account_status' === $meta_key ) {
			self::update_referral_account_status( $user_id );
		}
	}

	/**
	 * Create and email the referred member's WooCommerce coupon after approval.
	 *
	 * @param int $user_id Approved referred account ID.
	 * @return void
	 */
	private static function maybe_issue_friend_coupon( $user_id ) {
		global $wpdb;

		$user_id = absint( $user_id );
		if ( ! $user_id || ! class_exists( 'WC_Coupon' ) || ! function_exists( 'wc_get_coupon_id_by_code' ) || 'approved' !== self::get_user_account_status( $user_id ) ) {
			return;
		}

		$referral = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::get_referrals_table() . ' WHERE referred_user_id = %d', $user_id ) );
		if ( ! $referral ) {
			return;
		}

		if ( $referral->friend_coupon_id ) {
			$coupon = new WC_Coupon( absint( $referral->friend_coupon_id ) );
			if ( $coupon && $coupon->get_id() ) {
				self::email_friend_coupon( $user_id, $coupon );
				return;
			}
		}

		if ( 'pending_issuance' !== $referral->friend_coupon_status ) {
			return;
		}

		$lock_key = 'hpr_friend_coupon_issuing';
		$lock     = absint( get_user_meta( $user_id, $lock_key, true ) );
		if ( $lock ) {
			if ( ( time() - $lock ) < HOUR_IN_SECONDS ) {
				return;
			}
			update_user_meta( $user_id, $lock_key, time() );
		} elseif ( ! add_user_meta( $user_id, $lock_key, time(), true ) ) {
			return;
		}

		$user = get_userdata( $user_id );
		if ( ! $user || ! is_email( $user->user_email ) ) {
			delete_user_meta( $user_id, $lock_key );
			return;
		}
		$settings = self::get_settings();
		if ( 'single' === $settings['coupon_usage'] && self::has_paid_order( $user_id ) ) {
			$wpdb->update(
				self::get_referrals_table(),
				array(
					'friend_coupon_status'   => 'cancelled',
					'referrer_coupon_status' => 'cancelled',
				),
				array( 'referred_user_id' => $user_id ),
				array( '%s', '%s' ),
				array( '%d' )
			);
			delete_user_meta( $user_id, $lock_key );
			return;
		}

		$prefix   = strtoupper( preg_replace( '/[^A-Z0-9_-]/i', '', $settings['coupon_prefix'] ) );
		$code     = '';
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$candidate = $prefix . strtoupper( wp_generate_password( 10, false, false ) );
			if ( ! wc_get_coupon_id_by_code( $candidate ) ) {
				$code = $candidate;
				break;
			}
		}

		if ( ! $code ) {
			delete_user_meta( $user_id, $lock_key );
			return;
		}

		$coupon = new WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( (float) $settings['coupon_discount'] );
		$coupon->set_description( sprintf( 'HPR referral reward for user #%d', $user_id ) );
		$coupon->set_individual_use( ! empty( $settings['coupon_individual_use'] ) );
		$coupon->set_usage_limit( 'single' === $settings['coupon_usage'] ? 1 : 0 );
		$coupon->set_usage_limit_per_user( 'single' === $settings['coupon_usage'] ? 1 : 0 );
		$coupon->set_email_restrictions( array( $user->user_email ) );
		$coupon->set_minimum_amount( (float) $settings['coupon_minimum_spend'] > 0 ? wc_format_decimal( $settings['coupon_minimum_spend'] ) : '' );
		$coupon_days = absint( $settings['coupon_expiry_days'] );
		if ( $coupon_days > 0 ) {
			$coupon->set_date_expires( time() + ( $coupon_days * DAY_IN_SECONDS ) );
		}

		$coupon_id = $coupon->save();
		if ( ! $coupon_id ) {
			delete_user_meta( $user_id, $lock_key );
			return;
		}

		update_post_meta( $coupon_id, '_hpr_referral_friend_coupon', 'yes' );
		update_post_meta( $coupon_id, '_hpr_referral_reward_type', 'friend' );
		update_post_meta( $coupon_id, '_hpr_referral_friend_user_id', $user_id );
		update_post_meta( $coupon_id, '_hpr_referral_referred_user_id', $user_id );
		update_post_meta( $coupon_id, '_hpr_referral_first_order_only', 'single' === $settings['coupon_usage'] ? 'yes' : 'no' );
		$updated = $wpdb->update(
			self::get_referrals_table(),
			array(
				'friend_coupon_id'     => $coupon_id,
				'friend_coupon_status' => 'issued',
			),
			array( 'referred_user_id' => $user_id ),
			array( '%d', '%s' ),
			array( '%d' )
		);
		if ( false === $updated || 0 === $updated ) {
			wp_delete_post( $coupon_id, true );
			delete_user_meta( $user_id, $lock_key );
			return;
		}

		self::record_event( $referral->referrer_user_id, $referral->token_hash, 'friend_coupon_issued', $user_id, $coupon_id, array( 'coupon_code' => $coupon->get_code() ) );
		self::email_friend_coupon( $user_id, $coupon );
		delete_user_meta( $user_id, $lock_key );
	}

	/**
	 * Email a coupon code once, retrying later if mail delivery fails.
	 *
	 * @param int      $user_id Referred account ID.
	 * @param WC_Coupon $coupon Coupon object.
	 * @return void
	 */
	private static function email_friend_coupon( $user_id, $coupon ) {
		self::email_reward_coupon( $user_id, $coupon, 'friend', 0 );
	}

	/**
	 * Send the inviter's reward coupon email.
	 *
	 * @param int       $user_id Referrer account ID.
	 * @param WC_Coupon $coupon  Coupon object.
	 * @param int       $order_id Qualifying order ID.
	 * @return void
	 */
	private static function email_referrer_coupon( $user_id, $coupon, $order_id ) {
		self::email_reward_coupon( $user_id, $coupon, 'referrer', $order_id );
	}

	/**
	 * Send a configured email for an issued referral coupon.
	 *
	 * @param int       $user_id   Recipient account ID.
	 * @param WC_Coupon $coupon    Coupon object.
	 * @param string    $type      Coupon owner type.
	 * @param int       $order_id  Qualifying order ID.
	 * @return void
	 */
	private static function email_reward_coupon( $user_id, $coupon, $type, $order_id = 0 ) {
		$user      = get_userdata( absint( $user_id ) );
		$coupon_id = $coupon->get_id();
		$meta_base = 'friend' === $type ? 'hpr_friend_coupon_email' : 'hpr_referrer_coupon_email';
		if ( ! $user || ! is_email( $user->user_email ) || ! $coupon_id || absint( get_user_meta( $user_id, $meta_base . '_sent', true ) ) === $coupon_id ) {
			return;
		}

		$last_attempt = absint( get_user_meta( $user_id, $meta_base . '_attempt', true ) );
		if ( $last_attempt && ( time() - $last_attempt ) < HOUR_IN_SECONDS ) {
			return;
		}

		update_user_meta( $user_id, $meta_base . '_attempt', time() );
		$expiry       = $coupon->get_date_expires();
		$expiry_line  = $expiry ? 'Valid until: ' . wp_date( get_option( 'date_format' ), $expiry->getTimestamp() ) : '';
		$account_page = absint( get_option( 'hpr_referral_account_page_id' ) );
		$account_url  = $account_page ? get_permalink( $account_page ) : home_url( '/' );
		$first_order  = 'yes' === get_post_meta( $coupon_id, '_hpr_referral_first_order_only', true );
		$usage_line   = $first_order ? 'your first eligible paid order' : ( 'single' === self::get_settings()['coupon_usage'] ? 'your next eligible order' : 'eligible orders' );
		$referred_id  = 'referrer' === $type ? absint( get_post_meta( $coupon_id, '_hpr_referral_referred_user_id', true ) ) : absint( $user_id );
		$friend       = $referred_id ? get_userdata( $referred_id ) : false;
		$order        = $order_id && function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false;
		$settings     = self::get_settings();
		$subject_key  = 'friend' === $type ? 'coupon_email_subject' : 'referrer_email_subject';
		$body_key     = 'friend' === $type ? 'coupon_email_body' : 'referrer_email_body';
		$replacements = array(
			array( '{first_name}', '{friend_name}', '{order_number}', '{coupon_code}', '{discount_percentage}', '{coupon_usage}', '{coupon_expiry_line}', '{account_url}', '{site_name}' ),
			array(
				$user->first_name ? $user->first_name : $user->display_name,
				$friend ? $friend->display_name : '',
				$order ? $order->get_order_number() : ( $order_id ? (string) $order_id : '' ),
				$coupon->get_code(),
				wc_format_localized_decimal( $coupon->get_amount() ),
				$usage_line,
				$expiry_line,
				$account_url,
				wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			),
		);
		$subject      = sanitize_text_field( str_replace( $replacements[0], $replacements[1], $settings[ $subject_key ] ) );
		$message      = str_replace( $replacements[0], $replacements[1], $settings[ $body_key ] );
		$sent         = wp_mail( $user->user_email, $subject, $message );
		$referral     = $referred_id ? self::get_referral_for_user( $referred_id ) : null;
		if ( $sent ) {
			update_user_meta( $user_id, $meta_base . '_sent', $coupon_id );
			if ( $referral ) {
				self::record_event( $referral->referrer_user_id, $referral->token_hash, 'coupon_email_accepted', $referred_id, $coupon_id, array( 'reward_type' => $type ) );
			}
		} elseif ( $referral ) {
			self::record_event( $referral->referrer_user_id, $referral->token_hash, 'coupon_email_failed', $referred_id, $coupon_id, array( 'reward_type' => $type ) );
		}
	}

	/**
	 * Validate HPR coupon ownership and first-order restrictions.
	 *
	 * @param bool      $valid    Whether WooCommerce considers the coupon valid.
	 * @param WC_Coupon $coupon   Coupon being validated.
	 * @param WC_Discounts $discounts Discount context.
	 * @return bool
	 */
	public static function validate_referral_coupon( $valid, $coupon, $discounts ) {
		if ( ! $valid || ! ( $coupon instanceof WC_Coupon ) ) {
			return $valid;
		}

		$coupon_id = $coupon->get_id();
		$type      = get_post_meta( $coupon_id, '_hpr_referral_reward_type', true );
		if ( ! $type && 'yes' === get_post_meta( $coupon_id, '_hpr_referral_friend_coupon', true ) ) {
			$type = 'friend';
		}
		if ( ! in_array( $type, array( 'friend', 'referrer' ), true ) ) {
			return $valid;
		}

		$owner_id = 'friend' === $type ? absint( get_post_meta( $coupon_id, '_hpr_referral_friend_user_id', true ) ) : absint( get_post_meta( $coupon_id, '_hpr_referral_referrer_user_id', true ) );
		if ( ! $owner_id || get_current_user_id() !== $owner_id || 'approved' !== self::get_user_account_status( $owner_id ) ) {
			return false;
		}

		$referral = self::get_referral_for_user( absint( get_post_meta( $coupon_id, '_hpr_referral_referred_user_id', true ) ) );
		if ( ! $referral ) {
			return false;
		}
		if ( 'referrer' === $type && ( absint( $referral->referrer_coupon_id ) !== $coupon_id || 'issued' !== $referral->referrer_coupon_status ) ) {
			return false;
		}
		if ( 'friend' === $type && 'approved' !== $referral->account_status ) {
			return false;
		}

		if ( 'friend' === $type && 'yes' === get_post_meta( $coupon_id, '_hpr_referral_first_order_only', true ) && self::has_paid_order( $owner_id ) ) {
			return false;
		}

		return true;
	}

	/**
	 * Find a referral record by the invited member's account ID.
	 *
	 * @param int $user_id Referred member ID.
	 * @return object|null
	 */
	private static function get_referral_for_user( $user_id ) {
		global $wpdb;
		$user_id = absint( $user_id );
		return $user_id ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::get_referrals_table() . ' WHERE referred_user_id = %d', $user_id ) ) : null;
	}

	/**
	 * Check whether a referral event already exists for one object.
	 *
	 * @param int    $referred_id Invited member ID.
	 * @param string $event_type Event key.
	 * @param int    $object_id Related object ID.
	 * @return bool
	 */
	private static function has_referral_event( $referred_id, $event_type, $object_id ) {
		global $wpdb;
		$count = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM ' . self::get_events_table() . ' WHERE referred_user_id = %d AND event_type = %s AND object_id = %d',
				absint( $referred_id ),
				sanitize_key( $event_type ),
				absint( $object_id )
			)
		);
		return (int) $count > 0;
	}

	/**
	 * Check for any paid WooCommerce order tied to a member or their email.
	 *
	 * @param int $user_id WordPress account ID.
	 * @return bool
	 */
	private static function has_paid_order( $user_id ) {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return true;
		}

		$user          = get_userdata( $user_id );
		$paid_statuses = function_exists( 'wc_get_is_paid_statuses' ) ? wc_get_is_paid_statuses() : array( 'processing', 'completed' );
		$user_orders   = wc_get_orders(
			array(
				'customer_id' => absint( $user_id ),
				'status'      => $paid_statuses,
				'limit'       => 1,
				'return'      => 'ids',
			)
		);
		if ( ! empty( $user_orders ) ) {
			return true;
		}

		$email_orders = $user && is_email( $user->user_email ) ? wc_get_orders(
			array(
				'billing_email' => $user->user_email,
				'status'        => $paid_statuses,
				'limit'         => 1,
				'return'        => 'ids',
			)
		) : array();

		return ! empty( $email_orders );
	}

	/**
	 * Track WooCommerce order status and issue an inviter reward once per order.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from_status Previous order status.
	 * @param string   $to_status Current order status.
	 * @param WC_Order $order Order object.
	 * @return void
	 */
	public static function handle_order_status_changed( $order_id, $from_status, $to_status, $order = null ) {
		global $wpdb;

		$order_id = absint( $order_id );
		$order    = $order instanceof WC_Order ? $order : ( function_exists( 'wc_get_order' ) ? wc_get_order( $order_id ) : false );
		if ( ! $order_id || ! $order ) {
			return;
		}
		self::record_coupon_redemptions( $order );

		$referred_id = absint( $order->get_customer_id() );
		if ( ! $referred_id && is_email( $order->get_billing_email() ) ) {
			$matched_user = get_user_by( 'email', $order->get_billing_email() );
			$referred_id  = $matched_user ? absint( $matched_user->ID ) : 0;
		}
		$referral = self::get_referral_for_user( $referred_id );
		if ( ! $referral ) {
			return;
		}

		self::record_event(
			$referral->referrer_user_id,
			$referral->token_hash,
			'order_status_changed',
			$referred_id,
			$order_id,
			array(
				'from'         => sanitize_key( $from_status ),
				'to'           => sanitize_key( $to_status ),
				'order_number' => $order->get_order_number(),
				'total'        => $order->get_total(),
			)
		);
		if ( in_array( sanitize_key( $to_status ), array( 'cancelled', 'refunded' ), true ) ) {
			self::revoke_referrer_reward_for_order( $referral, $order, sanitize_key( $to_status ) );
			return;
		}

		$settings      = self::get_settings();
		$target_status = sanitize_key( $settings['reward_order_status'] );
		if ( sanitize_key( $to_status ) !== $target_status ) {
			return;
		}

		if ( self::has_referral_event( $referred_id, 'qualifying_order', $order_id ) ) {
			if ( absint( $referral->order_id ) === $order_id && 'pending_issuance' === $referral->referrer_coupon_status ) {
				self::maybe_issue_referrer_coupon( $referred_id );
			}
			return;
		}

		if ( 'approved' !== $referral->account_status || 'pending_first_order' !== $referral->referrer_coupon_status || absint( $referral->order_id ) ) {
			return;
		}

		// Claim only the first qualifying order. The conditional update prevents two
		// near-simultaneous order status callbacks from replacing each other's order.
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE " . self::get_referrals_table() . " SET order_id = %d, referrer_coupon_status = %s WHERE referred_user_id = %d AND referrer_coupon_status = %s AND order_id IS NULL",
				$order_id,
				'pending_issuance',
				$referred_id,
				'pending_first_order'
			)
		);
		if ( 1 !== (int) $updated ) {
			return;
		}

		self::record_event(
			$referral->referrer_user_id,
			$referral->token_hash,
			'qualifying_order',
			$referred_id,
			$order_id,
			array( 'status' => $target_status, 'order_number' => $order->get_order_number(), 'total' => $order->get_total() )
		);
		self::maybe_issue_referrer_coupon( $referred_id );
	}

	/**
	 * Issue the inviter coupon tied to a qualifying order.
	 *
	 * @param int $referred_id Invited member ID.
	 * @return void
	 */
	private static function maybe_issue_referrer_coupon( $referred_id ) {
		global $wpdb;

		$referral = self::get_referral_for_user( $referred_id );
		if ( ! $referral || ! class_exists( 'WC_Coupon' ) || ! function_exists( 'wc_get_coupon_id_by_code' ) || 'pending_issuance' !== $referral->referrer_coupon_status || ! absint( $referral->order_id ) ) {
			return;
		}
		if ( absint( $referral->referrer_coupon_id ) ) {
			$coupon = new WC_Coupon( absint( $referral->referrer_coupon_id ) );
			if ( $coupon->get_id() ) {
				self::email_referrer_coupon( $referral->referrer_user_id, $coupon, absint( $referral->order_id ) );
			}
			return;
		}

		$order = wc_get_order( absint( $referral->order_id ) );
		if ( ! $order || sanitize_key( $order->get_status() ) !== sanitize_key( self::get_settings()['reward_order_status'] ) ) {
			return;
		}
		$referrer = get_userdata( absint( $referral->referrer_user_id ) );
		if ( ! $referrer || ! is_email( $referrer->user_email ) ) {
			return;
		}

		$lock_key = 'hpr_referrer_coupon_issuing';
		$lock     = absint( get_user_meta( $referred_id, $lock_key, true ) );
		if ( $lock && ( time() - $lock ) < HOUR_IN_SECONDS ) {
			return;
		}
		if ( $lock ) {
			update_user_meta( $referred_id, $lock_key, time() );
		} elseif ( ! add_user_meta( $referred_id, $lock_key, time(), true ) ) {
			return;
		}

		$settings = self::get_settings();
		$prefix   = strtoupper( preg_replace( '/[^A-Z0-9_-]/i', '', $settings['referrer_coupon_prefix'] ) );
		$code     = '';
		for ( $attempt = 0; $attempt < 5; $attempt++ ) {
			$candidate = $prefix . strtoupper( wp_generate_password( 10, false, false ) );
			if ( ! wc_get_coupon_id_by_code( $candidate ) ) {
				$code = $candidate;
				break;
			}
		}
		if ( ! $code ) {
			delete_user_meta( $referred_id, $lock_key );
			return;
		}

		$coupon = new WC_Coupon();
		$coupon->set_code( $code );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( (float) $settings['coupon_discount'] );
		$coupon->set_description( sprintf( 'HPR inviter reward for referral #%d', absint( $referred_id ) ) );
		$coupon->set_individual_use( ! empty( $settings['coupon_individual_use'] ) );
		$coupon->set_usage_limit( 'single' === $settings['coupon_usage'] ? 1 : 0 );
		$coupon->set_usage_limit_per_user( 'single' === $settings['coupon_usage'] ? 1 : 0 );
		$coupon->set_email_restrictions( array( $referrer->user_email ) );
		$coupon->set_minimum_amount( (float) $settings['coupon_minimum_spend'] > 0 ? wc_format_decimal( $settings['coupon_minimum_spend'] ) : '' );
		$coupon_days = absint( $settings['coupon_expiry_days'] );
		if ( $coupon_days > 0 ) {
			$coupon->set_date_expires( time() + ( $coupon_days * DAY_IN_SECONDS ) );
		}
		$coupon_id = $coupon->save();
		if ( ! $coupon_id ) {
			delete_user_meta( $referred_id, $lock_key );
			return;
		}

		update_post_meta( $coupon_id, '_hpr_referral_reward_type', 'referrer' );
		update_post_meta( $coupon_id, '_hpr_referral_referrer_user_id', absint( $referral->referrer_user_id ) );
		update_post_meta( $coupon_id, '_hpr_referral_referred_user_id', absint( $referred_id ) );
		update_post_meta( $coupon_id, '_hpr_referral_trigger_order_id', absint( $referral->order_id ) );
		$updated = $wpdb->update(
			self::get_referrals_table(),
			array(
				'referrer_coupon_id'     => $coupon_id,
				'referrer_coupon_status' => 'issued',
			),
			array( 'referred_user_id' => absint( $referred_id ) ),
			array( '%d', '%s' ),
			array( '%d' )
		);
		if ( false === $updated || 0 === $updated ) {
			wp_delete_post( $coupon_id, true );
			delete_user_meta( $referred_id, $lock_key );
			return;
		}

		self::record_event( $referral->referrer_user_id, $referral->token_hash, 'referrer_coupon_issued', $referred_id, $coupon_id, array( 'coupon_code' => $coupon->get_code(), 'order_id' => absint( $referral->order_id ) ) );
		self::email_referrer_coupon( $referral->referrer_user_id, $coupon, absint( $referral->order_id ) );
		delete_user_meta( $referred_id, $lock_key );
	}

	/**
	 * Revoke an inviter reward after its qualifying order is cancelled or refunded.
	 *
	 * @param object   $referral Referral row.
	 * @param WC_Order $order Qualifying order.
	 * @param string   $reason Cancellation or refund reason.
	 * @return void
	 */
	private static function revoke_referrer_reward_for_order( $referral, $order, $reason ) {
		global $wpdb;

		$referred_id = absint( $referral->referred_user_id );
		$order_id    = absint( $order->get_id() );
		if ( absint( $referral->order_id ) !== $order_id || self::has_referral_event( $referred_id, 'referrer_reward_revoked', $order_id ) ) {
			return;
		}

		$coupon_id = absint( $referral->referrer_coupon_id );
		$used      = 0;
		$code      = '';
		if ( $coupon_id && class_exists( 'WC_Coupon' ) ) {
			$coupon = new WC_Coupon( $coupon_id );
			if ( $coupon->get_id() ) {
				$used = absint( $coupon->get_usage_count() );
				$code = $coupon->get_code();
				$coupon->set_date_expires( time() - DAY_IN_SECONDS );
				$coupon->save();
			}
		}

		$next_status = $used > 0 ? 'revoked_used' : 'pending_first_order';
		$data        = array( 'referrer_coupon_status' => $next_status );
		$formats     = array( '%s' );
		if ( 0 === $used ) {
			$data['referrer_coupon_id'] = null;
			$data['order_id']           = null;
			$formats[]                  = '%d';
			$formats[]                  = '%d';
		}
		$wpdb->update( self::get_referrals_table(), $data, array( 'referred_user_id' => $referred_id ), $formats, array( '%d' ) );
		self::record_event(
			$referral->referrer_user_id,
			$referral->token_hash,
			'referrer_reward_revoked',
			$referred_id,
			$order_id,
			array( 'reason' => sanitize_key( $reason ), 'coupon_id' => $coupon_id, 'coupon_code' => $code, 'coupon_uses' => $used, 'result' => $next_status )
		);
	}

	/**
	 * Handle order status changes for referrals and log HPR coupon uses.
	 *
	 * @param WC_Order $order Order object.
	 * @param object   $referral Referral row.
	 * @return void
	 */
	private static function record_coupon_redemptions( $order ) {
		if ( ! method_exists( $order, 'get_coupon_codes' ) ) {
			return;
		}
		$logged = $order->get_meta( '_hpr_referral_logged_coupon_ids', true );
		$logged = is_array( $logged ) ? array_map( 'absint', $logged ) : array();
		foreach ( $order->get_coupon_codes() as $code ) {
			$coupon_id = function_exists( 'wc_get_coupon_id_by_code' ) ? absint( wc_get_coupon_id_by_code( $code ) ) : 0;
			$type      = $coupon_id ? get_post_meta( $coupon_id, '_hpr_referral_reward_type', true ) : '';
			if ( ! $coupon_id || ! in_array( $type, array( 'friend', 'referrer' ), true ) || in_array( $coupon_id, $logged, true ) ) {
				continue;
			}
			$referred_id = absint( get_post_meta( $coupon_id, '_hpr_referral_referred_user_id', true ) );
			$referral    = self::get_referral_for_user( $referred_id );
			if ( ! $referral ) {
				continue;
			}
			self::record_event( $referral->referrer_user_id, $referral->token_hash, 'coupon_redeemed', $referred_id, $coupon_id, array( 'coupon_code' => $code, 'reward_type' => $type, 'order_id' => $order->get_id(), 'order_number' => $order->get_order_number() ) );
			$logged[] = $coupon_id;
		}
		if ( $logged ) {
			$order->update_meta_data( '_hpr_referral_logged_coupon_ids', array_values( array_unique( $logged ) ) );
			$order->save_meta_data();
		}
	}

	/**
	 * Restore HPR coupon usage after a refunded order and update referral rewards.
	 *
	 * @param int $order_id Refunded order ID.
	 * @param int $refund_id Refund object ID.
	 * @return void
	 */
	public static function handle_order_refund( $order_id, $refund_id ) {
		$order = function_exists( 'wc_get_order' ) ? wc_get_order( absint( $order_id ) ) : false;
		if ( ! $order ) {
			return;
		}
		self::release_referral_coupon_usage( $order );

		$referred_id = absint( $order->get_customer_id() );
		if ( ! $referred_id && is_email( $order->get_billing_email() ) ) {
			$matched_user = get_user_by( 'email', $order->get_billing_email() );
			$referred_id  = $matched_user ? absint( $matched_user->ID ) : 0;
		}
		$referral = self::get_referral_for_user( $referred_id );
		if ( $referral && ! self::has_referral_event( $referred_id, 'order_refunded', absint( $refund_id ) ) ) {
			self::record_event(
				$referral->referrer_user_id,
				$referral->token_hash,
				'order_refunded',
				$referred_id,
				absint( $refund_id ),
				array( 'order_id' => absint( $order_id ), 'amount' => method_exists( $order, 'get_total_refunded' ) ? $order->get_total_refunded() : '' )
			);
		}
		if ( $referral ) {
			self::revoke_referrer_reward_for_order( $referral, $order, 'refunded' );
		}
	}

	/**
	 * Release the WooCommerce usage count for HPR coupons in a refunded order once.
	 *
	 * @param WC_Order $order Refunded order.
	 * @return void
	 */
	private static function release_referral_coupon_usage( $order ) {
		$released = $order->get_meta( '_hpr_referral_released_coupon_ids', true );
		$released = is_array( $released ) ? array_map( 'absint', $released ) : array();
		$identities = $order->get_meta( '_coupon_usage_identities', true );
		$identities = is_array( $identities ) ? $identities : array();
		$changed    = false;
		foreach ( $order->get_coupon_codes() as $code ) {
			$coupon_id = absint( wc_get_coupon_id_by_code( $code ) );
			if ( ! $coupon_id || ! in_array( get_post_meta( $coupon_id, '_hpr_referral_reward_type', true ), array( 'friend', 'referrer' ), true ) || in_array( $coupon_id, $released, true ) ) {
				continue;
			}
			$coupon = new WC_Coupon( $coupon_id );
			if ( $coupon->get_id() && $coupon->get_usage_count() > 0 ) {
				$used_by = isset( $identities[ $coupon_id ] ) ? $identities[ $coupon_id ] : ( $order->get_user_id() ? $order->get_user_id() : $order->get_billing_email() );
				$coupon->decrease_usage_count( $used_by );
			}
			$referred_id = absint( get_post_meta( $coupon_id, '_hpr_referral_referred_user_id', true ) );
			$referral    = self::get_referral_for_user( $referred_id );
			if ( $referral ) {
				self::record_event( $referral->referrer_user_id, $referral->token_hash, 'coupon_usage_released', $referred_id, $coupon_id, array( 'coupon_code' => $code, 'refund_order_id' => $order->get_id() ) );
			}
			$released[] = $coupon_id;
			$changed    = true;
		}
		if ( $changed ) {
			$order->update_meta_data( '_hpr_referral_released_coupon_ids', array_values( array_unique( $released ) ) );
			$order->save_meta_data();
		}
	}

	/**
	 * Update stored referral progress from the member account state.
	 *
	 * @param int $user_id Referred user ID.
	 * @return void
	 */
	private static function update_referral_account_status( $user_id ) {
		global $wpdb;

		$user_id        = absint( $user_id );
		$account_status = self::get_user_account_status( $user_id );
		$existing       = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::get_referrals_table() . ' WHERE referred_user_id = %d', $user_id ) );
		$friend_coupon  = 'approved' === $account_status ? ( $existing && $existing->friend_coupon_id ? 'issued' : 'pending_issuance' ) : ( in_array( $account_status, array( 'rejected', 'inactive' ), true ) ? 'cancelled' : 'pending_approval' );
		$data           = array(
			'account_status'       => $account_status,
			'friend_coupon_status' => $friend_coupon,
		);
		if ( in_array( $account_status, array( 'rejected', 'inactive' ), true ) ) {
			$data['referrer_coupon_status'] = 'cancelled';
		} elseif ( 'approved' === $account_status ) {
			$current_reward_status = $wpdb->get_var( $wpdb->prepare( 'SELECT referrer_coupon_status FROM ' . self::get_referrals_table() . ' WHERE referred_user_id = %d', $user_id ) );
			if ( 'cancelled' === $current_reward_status ) {
				$data['referrer_coupon_status'] = 'pending_first_order';
			}
		}
		$format = array( '%s', '%s' );
		if ( isset( $data['referrer_coupon_status'] ) ) {
			$format[] = '%s';
		}
		if ( 'approved' === $account_status && ( ! $existing || ! $existing->approved_at ) ) {
			$data['approved_at'] = current_time( 'mysql', true );
			$format[]            = '%s';
		}

		$wpdb->update( self::get_referrals_table(), $data, array( 'referred_user_id' => $user_id ), $format, array( '%d' ) );
		if ( $existing && $existing->account_status !== $account_status ) {
			self::record_event(
				$existing->referrer_user_id,
				$existing->token_hash,
				'account_status_changed',
				$user_id,
				0,
				array( 'from' => sanitize_key( $existing->account_status ), 'to' => $account_status )
			);
			if ( 'approved' === $account_status ) {
				self::record_event( $existing->referrer_user_id, $existing->token_hash, 'account_approved', $user_id, 0, array( 'approved_at' => current_time( 'mysql', true ) ) );
			}
		}
		if ( 'approved' === $account_status ) {
			self::maybe_issue_friend_coupon( $user_id );
			$pending_rows = $wpdb->get_col( $wpdb->prepare( 'SELECT referred_user_id FROM ' . self::get_referrals_table() . ' WHERE referrer_user_id = %d AND referrer_coupon_status = %s', $user_id, 'pending_issuance' ) );
			foreach ( $pending_rows as $pending_referred_id ) {
				self::maybe_issue_referrer_coupon( absint( $pending_referred_id ) );
			}
		}
	}

	/**
	 * Resolve an account's approval state from Ultimate Member when available.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private static function get_user_account_status( $user_id ) {
		if ( function_exists( 'UM' ) ) {
			$status = get_user_meta( $user_id, 'account_status', true );
			if ( is_string( $status ) && '' !== $status && 'undefined' !== sanitize_key( $status ) ) {
				return sanitize_key( $status );
			}

			$um_user = UM()->user();
			if ( is_object( $um_user ) && method_exists( $um_user, 'is_approved' ) && $um_user->is_approved( absint( $user_id ) ) ) {
				return 'approved';
			}

			return 'awaiting_admin_review';
		}

		return 'approved';
	}

	/**
	 * Render a private referral dashboard for the signed-in account.
	 *
	 * @return string
	 */
	public static function render_account_shortcode() {
		wp_enqueue_style( 'hpr-referral', HPR_REFERRAL_URL . 'assets/css/frontend.css', array(), HPR_REFERRAL_VERSION );
		wp_enqueue_script( 'hpr-referral', HPR_REFERRAL_URL . 'assets/js/frontend.js', array(), HPR_REFERRAL_VERSION, true );

		if ( ! is_user_logged_in() ) {
			ob_start();
			?>
			<div class="hpr-account hpr-account--guest">
				<header class="hpr-account__header"><p class="hpr-referral__eyebrow">HPR COMMUNITY</p><h2>You’re invited</h2><p>Create your researcher account to continue.</p></header>
				<div class="hpr-referral__member-actions"><a class="hpr-referral__register-button" href="<?php echo esc_url( self::get_registration_url() ); ?>">Create researcher account</a></div>
			</div>
			<?php
			return ob_get_clean();
		}

		global $wpdb;
		$user_id       = get_current_user_id();
		self::update_referral_account_status( $user_id );
		self::maybe_issue_friend_coupon( $user_id );
		$token         = self::get_user_token( $user_id );
		$page_id       = absint( get_option( 'hpr_referral_account_page_id' ) );
		$target_url    = $page_id ? get_permalink( $page_id ) : home_url( '/' );
		$share_url     = $token ? add_query_arg( 'hpr_ref', $token, $target_url ) : '';
		$click_count   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::get_events_table() . ' WHERE referrer_user_id = %d AND event_type = %s', $user_id, 'click' ) );
		$registered_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::get_referrals_table() . ' WHERE referrer_user_id = %d', $user_id ) );
		$referral_rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::get_referrals_table() . ' WHERE referrer_user_id = %d ORDER BY registered_at DESC LIMIT 100', $user_id ) );
		foreach ( $referral_rows as $pending_referral ) {
			if ( 'pending_issuance' === $pending_referral->referrer_coupon_status ) {
				self::maybe_issue_referrer_coupon( absint( $pending_referral->referred_user_id ) );
			}
		}
		$referral_rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::get_referrals_table() . ' WHERE referrer_user_id = %d ORDER BY registered_at DESC LIMIT 100', $user_id ) );
		$approved_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::get_referrals_table() . ' WHERE referrer_user_id = %d AND account_status = %s', $user_id, 'approved' ) );
		$personal_referral = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::get_referrals_table() . ' WHERE referred_user_id = %d', $user_id ) );
		$friend_coupon     = $personal_referral && $personal_referral->friend_coupon_id && class_exists( 'WC_Coupon' ) ? new WC_Coupon( absint( $personal_referral->friend_coupon_id ) ) : false;
		$friend_coupon_code = $friend_coupon && $friend_coupon->get_id() ? $friend_coupon->get_code() : '';
		$friend_coupon_email_sent = $personal_referral && $personal_referral->friend_coupon_id && absint( get_user_meta( $user_id, 'hpr_friend_coupon_email_sent', true ) ) === absint( $personal_referral->friend_coupon_id );
		$widget_id         = wp_unique_id( 'hpr-account-link-' );
		$message           = trim( self::get_settings()['message'] . "\n\n" . $share_url );
		$email_url         = $share_url ? 'mailto:?subject=' . rawurlencode( 'An invitation to HPR' ) . '&body=' . rawurlencode( $message ) : '';
		$sms_url           = $share_url ? 'sms:?body=' . rawurlencode( $message ) : '';

		ob_start();
		?>
		<div class="hpr-account">
			<header class="hpr-account__header"><p class="hpr-referral__eyebrow">HPR COMMUNITY</p><h2>Your referral dashboard</h2><p>Share your invite and follow its progress.</p></header>
			<section class="hpr-account__section hpr-account__share">
				<h3>Your personal invite link</h3>
				<?php if ( $share_url ) : ?>
					<div class="hpr-referral__link-field"><label for="<?php echo esc_attr( $widget_id ); ?>">Invitation link</label><div class="hpr-referral__link-row"><input id="<?php echo esc_attr( $widget_id ); ?>" type="url" value="<?php echo esc_attr( $share_url ); ?>" readonly /><button class="hpr-referral__copy-link" type="button" data-hpr-copy="<?php echo esc_attr( $share_url ); ?>">Copy link</button></div></div>
					<div class="hpr-referral__actions" aria-label="Share this invitation">
						<button class="hpr-referral__action" type="button" data-hpr-share data-hpr-share-title="An invitation to HPR" data-hpr-share-text="<?php echo esc_attr( self::get_settings()['message'] ); ?>" data-hpr-share-url="<?php echo esc_attr( $share_url ); ?>" hidden><span>Share invite</span></button>
						<a class="hpr-referral__action" data-hpr-share-fallback href="<?php echo esc_url( $email_url ); ?>"><span>Send by email</span></a>
						<a class="hpr-referral__action" data-hpr-share-fallback href="<?php echo esc_attr( $sms_url ); ?>"><span>Text message</span></a>
					</div>
				<?php else : ?>
					<p>Your invite link could not be created right now. Please try again later.</p>
				<?php endif; ?>
				<p class="hpr-referral__status" role="status" aria-live="polite"></p>
			</section>
			<div class="hpr-account__summary"><div class="hpr-account__metric"><span>Link clicks</span><strong><?php echo esc_html( number_format_i18n( $click_count ) ); ?></strong></div><div class="hpr-account__metric"><span>Registered friends</span><strong><?php echo esc_html( number_format_i18n( $registered_count ) ); ?></strong></div><div class="hpr-account__metric"><span>Approved accounts</span><strong><?php echo esc_html( number_format_i18n( $approved_count ) ); ?></strong></div></div>
			<?php if ( $personal_referral ) : ?>
				<section class="hpr-account__section hpr-account__own-status"><h3>Your invitation status</h3><p>This account was registered through a friend’s invitation. Account status: <strong><?php echo esc_html( self::get_status_label( $personal_referral->account_status ) ); ?></strong></p><div class="hpr-account__reward-grid"><div><span>Your friend coupon</span><strong><?php echo esc_html( self::get_coupon_status_label( $personal_referral->friend_coupon_status, 'friend' ) ); ?></strong><?php if ( $friend_coupon_code ) : ?><p><code><?php echo esc_html( $friend_coupon_code ); ?></code></p><p><?php echo $friend_coupon_email_sent ? 'We also sent this code to your account email.' : 'Email delivery is pending. Your code is available here.'; ?></p><?php endif; ?></div><div><span>Inviter reward progress</span><strong><?php echo esc_html( self::get_coupon_status_label( $personal_referral->referrer_coupon_status, 'referrer' ) ); ?></strong></div></div></section>
			<?php else : ?>
				<section class="hpr-account__section hpr-account__own-status"><h3>Your invitation status</h3><p>This account was not registered through an invitation link.</p></section>
			<?php endif; ?>
			<section class="hpr-account__section"><div class="hpr-account__section-heading"><div><h3>People you invited</h3><p>Only referral activity linked to your personal invitation is shown here. The table lists your 100 most recent registrations.</p></div></div>
				<div class="hpr-account__table-wrap"><table><thead><tr><th>Member</th><th>Registered</th><th>Account status</th><th>Friend coupon</th><th>Qualifying order</th><th>Your reward</th></tr></thead><tbody>
				<?php if ( $referral_rows ) : ?>
					<?php foreach ( $referral_rows as $referral_row ) : ?>
						<?php $reward_coupon = absint( $referral_row->referrer_coupon_id ) && class_exists( 'WC_Coupon' ) ? new WC_Coupon( absint( $referral_row->referrer_coupon_id ) ) : false; ?>
						<?php $reward_order = absint( $referral_row->order_id ) && function_exists( 'wc_get_order' ) ? wc_get_order( absint( $referral_row->order_id ) ) : false; ?>
						<tr><td>Referred member</td><td><?php echo esc_html( get_date_from_gmt( $referral_row->registered_at, 'Y-m-d' ) ); ?></td><td><?php echo esc_html( self::get_status_label( $referral_row->account_status ) ); ?></td><td><?php echo esc_html( self::get_coupon_status_label( $referral_row->friend_coupon_status, 'friend' ) ); ?></td><td><?php if ( $reward_order ) : ?>#<?php echo esc_html( $reward_order->get_order_number() ); ?> · <?php echo esc_html( wc_get_order_status_name( $reward_order->get_status() ) ); ?><?php else : ?><?php echo esc_html( self::get_coupon_status_label( $referral_row->referrer_coupon_status, 'referrer' ) ); ?><?php endif; ?></td><td><?php echo esc_html( self::get_coupon_status_label( $referral_row->referrer_coupon_status, 'referrer' ) ); ?><?php if ( $reward_coupon && $reward_coupon->get_id() ) : ?><br /><code><?php echo esc_html( $reward_coupon->get_code() ); ?></code><?php endif; ?></td></tr>
					<?php endforeach; ?>
				<?php else : ?>
					<tr><td colspan="6" class="hpr-account__empty">No friends have registered through your link yet.</td></tr>
				<?php endif; ?>
				</tbody></table></div>
			</section>
			<p class="hpr-account__note">Your unique friend coupon is issued after your account is approved. Your inviter earns a separate coupon when your order reaches the configured status. If that order is canceled or refunded, an unused inviter coupon is revoked.</p>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Format an account approval state for the dashboard.
	 *
	 * @param string $status Stored status.
	 * @return string
	 */
	private static function get_status_label( $status ) {
		$labels = array(
			'approved'                    => 'Approved',
			'awaiting_admin_review'       => 'Pending approval',
			'awaiting_email_confirmation' => 'Email confirmation pending',
			'checkmail'                   => 'Email confirmation pending',
			'pending'                     => 'Pending approval',
			'rejected'                    => 'Rejected',
			'inactive'                    => 'Inactive',
		);
		return isset( $labels[ $status ] ) ? $labels[ $status ] : 'Registered';
	}

	/**
	 * Format a current reward state without implying a code has been issued.
	 *
	 * @param string $status Reward state.
	 * @param string $type   Friend or referrer reward.
	 * @return string
	 */
	private static function get_coupon_status_label( $status, $type ) {
		if ( 'issued' === $status ) {
			return 'Issued';
		}
		if ( 'pending_approval' === $status ) {
			return 'Pending account approval';
		}
		if ( 'pending_first_order' === $status ) {
			return 'Pending first eligible order';
		}
		if ( 'cancelled' === $status ) {
			return 'Not eligible';
		}
		if ( 'pending_issuance' === $status ) {
			return 'friend' === $type ? 'Pending first-order coupon setup' : 'Pending next-order coupon setup';
		}
		if ( 'revoked_used' === $status ) {
			return 'Reward revoked after use';
		}
		return 'Pending';
	}

	/**
	 * Render the sharing interface from the shortcode.
	 *
	 * @param array $attributes Shortcode attributes.
	 * @return string
	 */
	public static function render_shortcode( $attributes = array() ) {
		$settings   = self::get_settings();
		$attributes = shortcode_atts( array( 'button_text' => $settings['button_text'] ), $attributes, 'hpr_referral_button' );

		return self::render_widget( $attributes['button_text'], get_permalink() );
	}

	/**
	 * Render on selected WooCommerce product pages.
	 *
	 * @return void
	 */
	public static function render_for_product() {
		if ( ! is_product() ) {
			return;
		}

		$product_id = (int) get_the_ID();
		$settings   = self::get_settings();

		if ( ! in_array( $product_id, $settings['product_ids'], true ) ) {
			return;
		}

		echo self::render_widget( $settings['button_text'], get_permalink( $product_id ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Build one accessible share widget.
	 *
	 * @param string $button_text Button label.
	 * @param string $share_url   Page URL to include in the message.
	 * @return string
	 */
	private static function render_widget( $button_text, $share_url ) {
		$settings  = self::get_settings();
		$widget_id = wp_unique_id( 'hpr-referral-' );
		$is_member = is_user_logged_in();
		$token     = $is_member ? self::get_user_token( get_current_user_id() ) : '';
		$share_url = $token ? add_query_arg( 'hpr_ref', $token, $share_url ) : '';
		$message   = trim( $settings['message'] . "\n\n" . $share_url );
		$subject   = 'An invitation to HPR';
		wp_enqueue_style( 'hpr-referral', HPR_REFERRAL_URL . 'assets/css/frontend.css', array(), HPR_REFERRAL_VERSION );
		wp_enqueue_script( 'hpr-referral', HPR_REFERRAL_URL . 'assets/js/frontend.js', array(), HPR_REFERRAL_VERSION, true );
		$email_url = $share_url ? 'mailto:?subject=' . rawurlencode( $subject ) . '&body=' . rawurlencode( $message ) : '';
		$sms_url   = $share_url ? 'sms:?body=' . rawurlencode( $message ) : '';

		ob_start();
		?>
		<div class="hpr-referral" data-hpr-referral>
			<button class="hpr-referral__trigger" type="button" aria-expanded="false" aria-controls="<?php echo esc_attr( $widget_id ); ?>">
				<span><?php echo esc_html( $button_text ); ?></span>
				<svg class="hpr-referral__trigger-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 10l5 5 5-5" /></svg>
			</button>
			<div class="hpr-referral__panel" id="<?php echo esc_attr( $widget_id ); ?>" hidden>
				<div class="hpr-referral__eyebrow">HPR COMMUNITY</div>
				<h2 class="hpr-referral__title"><?php echo esc_html( $settings['heading'] ); ?></h2>
				<p class="hpr-referral__message"><?php echo nl2br( esc_html( $settings['message'] ) ); ?></p>
				<?php if ( $share_url ) : ?>
					<div class="hpr-referral__link-field">
						<label for="<?php echo esc_attr( $widget_id ); ?>-link">Your personal invite link</label>
						<div class="hpr-referral__link-row">
							<input id="<?php echo esc_attr( $widget_id ); ?>-link" type="url" value="<?php echo esc_attr( $share_url ); ?>" readonly />
							<button class="hpr-referral__copy-link" type="button" data-hpr-copy="<?php echo esc_attr( $share_url ); ?>">Copy link</button>
						</div>
					</div>
					<div class="hpr-referral__actions" aria-label="Share this invitation">
						<button class="hpr-referral__action" type="button" data-hpr-share data-hpr-share-title="An invitation to HPR" data-hpr-share-text="<?php echo esc_attr( $settings['message'] ); ?>" data-hpr-share-url="<?php echo esc_attr( $share_url ); ?>" hidden><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><circle cx="18" cy="5" r="2.25"/><circle cx="6" cy="12" r="2.25"/><circle cx="18" cy="19" r="2.25"/><path d="m8 11 7.8-4.6M8 13l7.8 4.6"/></svg><span>Share invite</span></button>
						<a class="hpr-referral__action" data-hpr-share-fallback href="<?php echo esc_url( $email_url ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3.75 6.75h16.5v10.5H3.75zM4.5 7.5l7.5 5.25 7.5-5.25" /></svg><span>Send by email</span></a>
						<a class="hpr-referral__action" data-hpr-share-fallback href="<?php echo esc_attr( $sms_url ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20.25 11.25a7.5 7.5 0 0 1-7.5 7.5H6l-2.25 2.25V11.25a7.5 7.5 0 1 1 16.5 0Z" /><path d="M8.25 11.25h.01m3.74 0h.01m3.74 0h.01" /></svg><span>Text message</span></a>
					</div>
				<?php elseif ( $is_member ) : ?>
					<div class="hpr-referral__member-prompt"><p>Your invite link could not be created right now. Please try again in a moment.</p></div>
				<?php else : ?>
					<div class="hpr-referral__member-prompt">
						<p>Sign in or create a researcher account to get your personal invite link and earn a reward for eligible referrals.</p>
						<div class="hpr-referral__member-actions"><a href="<?php echo esc_url( self::get_login_url() ); ?>">Sign in</a><a href="<?php echo esc_url( self::get_registration_url() ); ?>">Create an account</a></div>
					</div>
				<?php endif; ?>
				<p class="hpr-referral__status" role="status" aria-live="polite"></p>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get saved settings merged with defaults.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$defaults = array(
			'button_text' => 'Share the invite',
			'heading'     => 'Give 15%. Get 15%.',
			'message'     => 'Invite a friend to HPR. Once their researcher account is approved, they’ll get 15% off their first order. After they complete that order, you’ll get 15% off your next one.',
			'product_ids' => array(),
			'registration_url' => '',
			'coupon_prefix' => 'HPR-FRIEND-',
			'coupon_discount' => 15,
			'coupon_usage' => 'single',
			'coupon_expiry_days' => 30,
			'coupon_minimum_spend' => 0,
			'coupon_individual_use' => 1,
			'coupon_email_subject' => 'Your HPR referral coupon',
			'coupon_email_body' => "Hi {first_name},\n\nYour HPR researcher account has been approved.\n\nUse coupon code {coupon_code} for {discount_percentage}% off {coupon_usage}.\n{coupon_expiry_line}\nYour coupon is also available in your Referrals & Rewards account:\n{account_url}\n",
			'referrer_coupon_prefix' => 'HPR-REFERRER-',
			'reward_order_status' => 'processing',
			'referrer_email_subject' => 'Your HPR referral reward is ready',
			'referrer_email_body' => "Hi {first_name},\n\nYour invited friend has placed a qualifying order (#{order_number}).\n\nUse coupon code {coupon_code} for {discount_percentage}% off {coupon_usage}.\n{coupon_expiry_line}\nYour reward is also available in your Referrals & Rewards account:\n{account_url}\n",
		);
		$saved = get_option( 'hpr_referral_settings', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}

	/**
	 * Return available WooCommerce order statuses without the wc- prefix.
	 *
	 * @return array
	 */
	public static function get_order_status_options() {
		$registered = function_exists( 'wc_get_order_statuses' ) ? wc_get_order_statuses() : array( 'wc-processing' => 'Processing' );
		$options    = array();
		foreach ( $registered as $status => $label ) {
			$slug = preg_replace( '/^wc-/', '', sanitize_key( $status ) );
			if ( '' !== $slug && ! in_array( $slug, array( 'cancelled', 'refunded', 'failed', 'trash' ), true ) ) {
				$options[ $slug ] = wp_strip_all_tags( $label );
			}
		}
		return $options;
	}

	/**
	 * Find the configured or detected account registration page.
	 *
	 * @return string
	 */
	private static function get_registration_url() {
		$settings = self::get_settings();
		if ( ! empty( $settings['registration_url'] ) ) {
			return $settings['registration_url'];
		}

		if ( function_exists( 'um_get_core_page' ) ) {
			$page = um_get_core_page( 'register' );
			if ( is_numeric( $page ) && get_permalink( (int) $page ) ) {
				return get_permalink( (int) $page );
			}
			if ( is_string( $page ) && wp_http_validate_url( $page ) ) {
				return $page;
			}
		}

		if ( function_exists( 'wc_get_page_permalink' ) ) {
			$account_url = wc_get_page_permalink( 'myaccount' );
			if ( $account_url ) {
				return $account_url;
			}
		}

		return wp_registration_url();
	}

	/**
	 * Find the membership login page or WordPress login form.
	 *
	 * @return string
	 */
	private static function get_login_url() {
		if ( function_exists( 'um_get_core_page' ) ) {
			$page = um_get_core_page( 'login' );
			if ( is_numeric( $page ) && get_permalink( (int) $page ) ) {
				return get_permalink( (int) $page );
			}
			if ( is_string( $page ) && wp_http_validate_url( $page ) ) {
				return $page;
			}
		}

		return wp_login_url( get_permalink() );
	}
}
