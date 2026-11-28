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
		add_shortcode( 'hpr_referral_button', array( __CLASS__, 'render_shortcode' ) );

		if ( class_exists( 'WooCommerce' ) ) {
			add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_for_product' ), 35 );
		}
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
		$message   = trim( $settings['message'] . "\n\n" . $share_url );
		$subject   = 'An invitation to HPR';
		wp_enqueue_style( 'hpr-referral', HPR_REFERRAL_URL . 'assets/css/frontend.css', array(), HPR_REFERRAL_VERSION );
		wp_enqueue_script( 'hpr-referral', HPR_REFERRAL_URL . 'assets/js/frontend.js', array(), HPR_REFERRAL_VERSION, true );
		$email_url = 'mailto:?subject=' . rawurlencode( $subject ) . '&body=' . rawurlencode( $message );
		$sms_url   = 'sms:?body=' . rawurlencode( $message );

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
				<div class="hpr-referral__actions" aria-label="Share this invitation">
					<a class="hpr-referral__action" href="<?php echo esc_url( $email_url ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3.75 6.75h16.5v10.5H3.75zM4.5 7.5l7.5 5.25 7.5-5.25" /></svg><span>Send by email</span>
					</a>
					<a class="hpr-referral__action" href="<?php echo esc_attr( $sms_url ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20.25 11.25a7.5 7.5 0 0 1-7.5 7.5H6l-2.25 2.25V11.25a7.5 7.5 0 1 1 16.5 0Z" /><path d="M8.25 11.25h.01m3.74 0h.01m3.74 0h.01" /></svg><span>Send by text</span>
					</a>
					<button class="hpr-referral__action hpr-referral__copy" type="button" data-hpr-copy="<?php echo esc_attr( $share_url ); ?>">
						<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="8" y="8" width="12" height="12" rx="2" /><path d="M16 8V6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v8a2 2 0 0 0 2 2h2" /></svg><span>Copy link</span>
					</button>
				</div>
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
		);
		$saved = get_option( 'hpr_referral_settings', array() );
		return wp_parse_args( is_array( $saved ) ? $saved : array(), $defaults );
	}
}
