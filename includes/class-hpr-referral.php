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
		add_shortcode( 'hpr_referral_button', array( __CLASS__, 'render_shortcode' ) );
		add_shortcode( 'hpr_referrals_account', array( __CLASS__, 'render_account_shortcode' ) );
		add_filter( 'woocommerce_account_menu_items', array( __CLASS__, 'add_woocommerce_account_menu_item' ), 40 );
		add_action( 'woocommerce_account_hpr-referrals_endpoint', array( __CLASS__, 'render_account_endpoint' ) );
		add_filter( 'um_account_page_default_tabs_hook', array( __CLASS__, 'add_ultimate_member_account_tab' ), 100 );
		add_filter( 'um_account_content_hook_hpr_referrals', array( __CLASS__, 'render_ultimate_member_account_tab' ), 20 );

		if ( class_exists( 'WooCommerce' ) ) {
			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_for_product' ), 35 );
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
			token_hash char(64) NOT NULL,
			event_type varchar(32) NOT NULL DEFAULT 'click',
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY referrer_user_id (referrer_user_id),
			KEY token_hash (token_hash),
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
			$wpdb->insert(
				self::get_events_table(),
				array(
					'referrer_user_id' => $referrer_id,
					'token_hash'       => $token_hash,
					'event_type'       => 'click',
					'created_at'       => current_time( 'mysql', true ),
				),
				array( '%d', '%s', '%s', '%s' )
			);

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

		$wpdb->insert(
			self::get_events_table(),
			array(
				'referrer_user_id' => $referrer_id,
				'token_hash'       => $token_hash,
				'event_type'       => 'registration',
				'created_at'       => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s' )
		);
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
	 * Update stored referral progress from the member account state.
	 *
	 * @param int $user_id Referred user ID.
	 * @return void
	 */
	private static function update_referral_account_status( $user_id ) {
		global $wpdb;

		$user_id        = absint( $user_id );
		$account_status = self::get_user_account_status( $user_id );
		$friend_coupon  = 'approved' === $account_status ? 'pending_issuance' : ( in_array( $account_status, array( 'rejected', 'inactive' ), true ) ? 'cancelled' : 'pending_approval' );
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
		if ( 'approved' === $account_status ) {
			$data['approved_at'] = current_time( 'mysql', true );
			$format[]            = '%s';
		}

		$wpdb->update( self::get_referrals_table(), $data, array( 'referred_user_id' => $user_id ), $format, array( '%d' ) );
	}

	/**
	 * Resolve an account's approval state from Ultimate Member when available.
	 *
	 * @param int $user_id User ID.
	 * @return string
	 */
	private static function get_user_account_status( $user_id ) {
		if ( function_exists( 'um_get_core_page' ) ) {
			$status = get_user_meta( $user_id, 'account_status', true );
			return $status ? sanitize_key( $status ) : 'approved';
		}

		return 'approved';
	}

	/**
	 * Render a private referral dashboard for the signed-in account.
	 *
	 * @return string
	 */
	public static function render_account_shortcode() {
		if ( ! is_user_logged_in() ) {
			ob_start();
			?>
			<div class="hpr-account hpr-account--guest"><h2>Referrals &amp; Rewards</h2><p>Sign in to see your invitation link and referral activity.</p><div class="hpr-referral__member-actions"><a href="<?php echo esc_url( self::get_login_url() ); ?>">Sign in</a><a href="<?php echo esc_url( self::get_registration_url() ); ?>">Create an account</a></div></div>
			<?php
			return ob_get_clean();
		}

		global $wpdb;
		$user_id       = get_current_user_id();
		$token         = self::get_user_token( $user_id );
		$page_id       = absint( get_option( 'hpr_referral_account_page_id' ) );
		$target_url    = $page_id ? get_permalink( $page_id ) : home_url( '/' );
		$share_url     = $token ? add_query_arg( 'hpr_ref', $token, $target_url ) : '';
		$click_count   = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::get_events_table() . ' WHERE referrer_user_id = %d AND event_type = %s', $user_id, 'click' ) );
		$registered_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::get_referrals_table() . ' WHERE referrer_user_id = %d', $user_id ) );
		$referral_rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::get_referrals_table() . ' WHERE referrer_user_id = %d ORDER BY registered_at DESC LIMIT 100', $user_id ) );
		$approved_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . self::get_referrals_table() . ' WHERE referrer_user_id = %d AND account_status = %s', $user_id, 'approved' ) );
		$personal_referral = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::get_referrals_table() . ' WHERE referred_user_id = %d', $user_id ) );
		$widget_id         = wp_unique_id( 'hpr-account-link-' );
		$message           = trim( self::get_settings()['message'] . "\n\n" . $share_url );
		$email_url         = $share_url ? 'mailto:?subject=' . rawurlencode( 'An invitation to HPR' ) . '&body=' . rawurlencode( $message ) : '';
		$sms_url           = $share_url ? 'sms:?body=' . rawurlencode( $message ) : '';

		wp_enqueue_style( 'hpr-referral', HPR_REFERRAL_URL . 'assets/css/frontend.css', array(), HPR_REFERRAL_VERSION );
		wp_enqueue_script( 'hpr-referral', HPR_REFERRAL_URL . 'assets/js/frontend.js', array(), HPR_REFERRAL_VERSION, true );

		ob_start();
		?>
		<div class="hpr-account">
			<header class="hpr-account__header"><p class="hpr-referral__eyebrow">HPR COMMUNITY</p><h2>Your referral dashboard</h2><p>Share your invite and follow its progress.</p></header>
			<section class="hpr-account__section hpr-account__share">
				<h3>Your personal invite link</h3>
				<?php if ( $share_url ) : ?>
					<div class="hpr-referral__link-field"><label for="<?php echo esc_attr( $widget_id ); ?>">Invitation link</label><div class="hpr-referral__link-row"><input id="<?php echo esc_attr( $widget_id ); ?>" type="url" value="<?php echo esc_attr( $share_url ); ?>" readonly /><button class="hpr-referral__copy-link" type="button" data-hpr-copy="<?php echo esc_attr( $share_url ); ?>">Copy link</button></div></div>
					<div class="hpr-referral__actions" aria-label="Share this invitation"><a class="hpr-referral__action" href="<?php echo esc_url( $email_url ); ?>"><span>Send by email</span></a><a class="hpr-referral__action" href="<?php echo esc_attr( $sms_url ); ?>"><span>Send by text</span></a></div>
				<?php else : ?>
					<p>Your invite link could not be created right now. Please try again later.</p>
				<?php endif; ?>
				<p class="hpr-referral__status" role="status" aria-live="polite"></p>
			</section>
			<div class="hpr-account__summary"><div class="hpr-account__metric"><span>Link clicks</span><strong><?php echo esc_html( number_format_i18n( $click_count ) ); ?></strong></div><div class="hpr-account__metric"><span>Registered friends</span><strong><?php echo esc_html( number_format_i18n( $registered_count ) ); ?></strong></div><div class="hpr-account__metric"><span>Approved accounts</span><strong><?php echo esc_html( number_format_i18n( $approved_count ) ); ?></strong></div></div>
			<?php if ( $personal_referral ) : ?>
				<section class="hpr-account__section hpr-account__own-status"><h3>Your invitation status</h3><p>This account was registered through a friend’s invitation. Account status: <strong><?php echo esc_html( self::get_status_label( $personal_referral->account_status ) ); ?></strong></p><div class="hpr-account__reward-grid"><div><span>Your first-order coupon</span><strong><?php echo esc_html( self::get_coupon_status_label( $personal_referral->friend_coupon_status, 'friend' ) ); ?></strong></div><div><span>Your referrer’s reward</span><strong><?php echo esc_html( self::get_coupon_status_label( $personal_referral->referrer_coupon_status, 'referrer' ) ); ?></strong></div></div></section>
			<?php else : ?>
				<section class="hpr-account__section hpr-account__own-status"><h3>Your invitation status</h3><p>This account was not registered through an invitation link.</p></section>
			<?php endif; ?>
			<section class="hpr-account__section"><div class="hpr-account__section-heading"><div><h3>People you invited</h3><p>Only referral activity linked to your personal invitation is shown here. The table lists your 100 most recent registrations.</p></div></div>
				<div class="hpr-account__table-wrap"><table><thead><tr><th>Member</th><th>Registered</th><th>Account status</th><th>Friend coupon</th><th>Your reward</th></tr></thead><tbody>
				<?php if ( $referral_rows ) : ?>
					<?php foreach ( $referral_rows as $referral_row ) : ?>
						<tr><td>Referred member</td><td><?php echo esc_html( get_date_from_gmt( $referral_row->registered_at, 'Y-m-d' ) ); ?></td><td><?php echo esc_html( self::get_status_label( $referral_row->account_status ) ); ?></td><td><?php echo esc_html( self::get_coupon_status_label( $referral_row->friend_coupon_status, 'friend' ) ); ?></td><td><?php echo esc_html( self::get_coupon_status_label( $referral_row->referrer_coupon_status, 'referrer' ) ); ?></td></tr>
					<?php endforeach; ?>
				<?php else : ?>
					<tr><td colspan="5" class="hpr-account__empty">No friends have registered through your link yet.</td></tr>
				<?php endif; ?>
				</tbody></table></div>
			</section>
			<p class="hpr-account__note">Referral clicks and registrations are tracked. Automatic discount-code creation and order verification are not enabled yet, so coupon statuses are informational and no discount codes are issued in this release.</p>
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
						<a class="hpr-referral__action" href="<?php echo esc_url( $email_url ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3.75 6.75h16.5v10.5H3.75zM4.5 7.5l7.5 5.25 7.5-5.25" /></svg><span>Send by email</span></a>
						<a class="hpr-referral__action" href="<?php echo esc_attr( $sms_url ); ?>"><svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20.25 11.25a7.5 7.5 0 0 1-7.5 7.5H6l-2.25 2.25V11.25a7.5 7.5 0 1 1 16.5 0Z" /><path d="M8.25 11.25h.01m3.74 0h.01m3.74 0h.01" /></svg><span>Send by text</span></a>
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
		);
		$saved = get_option( 'hpr_referral_settings', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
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
