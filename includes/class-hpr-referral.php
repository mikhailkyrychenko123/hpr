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
		self::maybe_upgrade_schema();
		add_action( 'init', array( __CLASS__, 'capture_referral' ), 1 );
		add_shortcode( 'hpr_referral_button', array( __CLASS__, 'render_shortcode' ) );

		if ( class_exists( 'WooCommerce' ) ) {
			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_for_product' ), 35 );
		}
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

		dbDelta( $tokens_sql );
		dbDelta( $events_sql );
		update_option( 'hpr_referral_db_version', '0.2.0' );
	}

	/**
	 * Upgrade storage when the plugin is updated while active.
	 *
	 * @return void
	 */
	private static function maybe_upgrade_schema() {
		if ( '0.2.0' !== get_option( 'hpr_referral_db_version' ) ) {
			self::install();
		}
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
		$clean_url = remove_query_arg( 'hpr_ref' );
		wp_safe_redirect( $clean_url ? $clean_url : home_url( '/' ), 302, 'HPR Refer a Friend' );
		exit;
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
