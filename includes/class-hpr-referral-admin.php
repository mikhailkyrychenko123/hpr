<?php
/**
 * Administration pages and settings.
 *
 * @package HPR_Referral
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class HPR_Referral_Admin {
	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'add_menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
	}

	/**
	 * Add Statistics and Settings pages.
	 *
	 * @return void
	 */
	public static function add_menu() {
		add_menu_page( __( 'HPR Referrals', 'hpr-referral' ), __( 'HPR Referrals', 'hpr-referral' ), 'manage_options', 'hpr-referral', array( __CLASS__, 'render_statistics_page' ), 'dashicons-share', 58 );
		add_submenu_page( 'hpr-referral', __( 'Statistics', 'hpr-referral' ), __( 'Statistics', 'hpr-referral' ), 'manage_options', 'hpr-referral', array( __CLASS__, 'render_statistics_page' ) );
		add_submenu_page( 'hpr-referral', __( 'Settings', 'hpr-referral' ), __( 'Settings', 'hpr-referral' ), 'manage_options', 'hpr-referral-settings', array( __CLASS__, 'render_settings_page' ) );
	}

	/**
	 * Register the plugin settings.
	 *
	 * @return void
	 */
	public static function register_settings() {
		register_setting(
			'hpr_referral_settings_group',
			'hpr_referral_settings',
			array(
				'type'              => 'array',
				'sanitize_callback' => array( __CLASS__, 'sanitize_settings' ),
				'default'           => HPR_Referral::get_settings(),
			)
		);
	}

	/**
	 * Sanitize submitted option values.
	 *
	 * @param mixed $input Submitted value.
	 * @return array
	 */
	public static function sanitize_settings( $input ) {
		$input    = is_array( $input ) ? $input : array();
		$defaults = HPR_Referral::get_settings();
		$ids      = isset( $input['product_ids'] ) && is_array( $input['product_ids'] ) ? array_map( 'absint', $input['product_ids'] ) : array();
		$ids      = array_values( array_unique( array_filter( $ids ) ) );

		return array(
			'button_text' => isset( $input['button_text'] ) ? sanitize_text_field( $input['button_text'] ) : $defaults['button_text'],
			'heading'     => isset( $input['heading'] ) ? sanitize_text_field( $input['heading'] ) : $defaults['heading'],
			'message'     => isset( $input['message'] ) ? sanitize_textarea_field( $input['message'] ) : $defaults['message'],
			'product_ids' => $ids,
			'registration_url' => isset( $input['registration_url'] ) ? esc_url_raw( $input['registration_url'] ) : $defaults['registration_url'],
		);
	}

	/**
	 * Load admin styles and WooCommerce product search assets.
	 *
	 * @param string $hook Current admin page hook.
	 * @return void
	 */
	public static function enqueue_assets( $hook ) {
		if ( false === strpos( $hook, 'hpr-referral' ) ) {
			return;
		}

		wp_enqueue_style( 'hpr-referral-admin', HPR_REFERRAL_URL . 'assets/css/admin.css', array(), HPR_REFERRAL_VERSION );
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'hpr-referral-settings' === $page && class_exists( 'WooCommerce' ) ) {
			wp_enqueue_script( 'wc-enhanced-select' );
			wp_enqueue_style( 'woocommerce_admin_styles' );
		}
	}

	/**
	 * Render the settings page.
	 *
	 * @return void
	 */
	public static function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$settings = HPR_Referral::get_settings();
		?>
		<div class="wrap hpr-referral-admin">
			<div class="hpr-admin-header"><div class="hpr-admin-mark"><span class="dashicons dashicons-share" aria-hidden="true"></span></div><div><p class="hpr-admin-kicker">HPR REFER A FRIEND</p><h1>Settings</h1><p>Customize your invitation and choose where it appears.</p></div></div>
			<?php self::render_status_notice(); ?>
			<form action="options.php" method="post" class="hpr-admin-form">
				<?php settings_fields( 'hpr_referral_settings_group' ); ?>
				<section class="hpr-admin-card">
					<div class="hpr-admin-card__heading"><span class="hpr-admin-step">01</span><div><h2>Button and invitation</h2><p>Use clear, friendly wording that fits your store.</p></div></div>
					<div class="hpr-admin-field"><label for="hpr-referral-button-text">Button text</label><input class="regular-text" id="hpr-referral-button-text" type="text" name="hpr_referral_settings[button_text]" value="<?php echo esc_attr( $settings['button_text'] ); ?>" maxlength="80" /><p class="description">Shown on the referral button. Default: “Share the invite”.</p></div>
					<div class="hpr-admin-field"><label for="hpr-referral-heading">Panel heading</label><input class="regular-text" id="hpr-referral-heading" type="text" name="hpr_referral_settings[heading]" value="<?php echo esc_attr( $settings['heading'] ); ?>" maxlength="120" /><p class="description">The headline shown above your invitation.</p></div>
					<div class="hpr-admin-field"><label for="hpr-referral-message">Invitation text</label><textarea class="large-text" id="hpr-referral-message" name="hpr_referral_settings[message]" rows="5" maxlength="1000"><?php echo esc_textarea( $settings['message'] ); ?></textarea><p class="description">Shown in the panel and prefilled when a customer shares by email or text.</p></div>
					<div class="hpr-admin-field"><label for="hpr-referral-registration-url">Registration page URL <span class="description">(optional)</span></label><input class="regular-text" id="hpr-referral-registration-url" type="url" name="hpr_referral_settings[registration_url]" value="<?php echo esc_attr( $settings['registration_url'] ); ?>" placeholder="Auto-detect from Ultimate Member or WooCommerce" /><p class="description">Used for guests who want a personal referral link. Leave blank to detect the Ultimate Member registration page, then WooCommerce My account.</p></div>
				</section>
				<?php if ( class_exists( 'WooCommerce' ) ) : ?>
					<section class="hpr-admin-card">
						<div class="hpr-admin-card__heading"><span class="hpr-admin-step">02</span><div><h2>Product placement</h2><p>Choose the products where WooCommerce should display the button.</p></div></div>
						<div class="hpr-admin-field"><label for="hpr-referral-products">Show on products</label><select class="wc-product-search" id="hpr-referral-products" name="hpr_referral_settings[product_ids][]" multiple="multiple" style="width:100%;" data-placeholder="Search for products…" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true">
							<?php foreach ( $settings['product_ids'] as $product_id ) : ?>
								<?php $product = wc_get_product( $product_id ); ?>
								<?php if ( $product ) : ?><option value="<?php echo esc_attr( $product_id ); ?>" selected="selected"><?php echo esc_html( $product->get_formatted_name() ); ?></option><?php endif; ?>
							<?php endforeach; ?>
						</select><p class="description">The button is added to each selected product page. The shortcode can also place it anywhere.</p></div>
					</section>
				<?php else : ?>
					<section class="hpr-admin-card hpr-admin-card--muted"><div class="hpr-admin-card__heading"><span class="hpr-admin-step">02</span><div><h2>Product placement</h2><p>Install and activate WooCommerce to select products for automatic placement. The shortcode remains available.</p></div></div></section>
				<?php endif; ?>
				<section class="hpr-admin-card hpr-admin-card--shortcode"><div class="hpr-admin-card__heading"><span class="hpr-admin-step">03</span><div><h2>Place it anywhere</h2><p>Add this shortcode to a page, post, or shortcode block.</p></div></div><code>[hpr_referral_button]</code></section>
				<?php submit_button( __( 'Save settings', 'hpr-referral' ), 'primary hpr-save-button' ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the first-release statistics page.
	 *
	 * @return void
	 */
	public static function render_statistics_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		$events_table = $wpdb->prefix . 'hpr_referral_events';
		$total_clicks = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$events_table} WHERE event_type = 'click'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$click_rows   = $wpdb->get_results( "SELECT referrer_user_id, COUNT(*) AS click_count, MAX(created_at) AS last_click FROM {$events_table} WHERE event_type = 'click' GROUP BY referrer_user_id ORDER BY last_click DESC LIMIT 25" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		?>
		<div class="wrap hpr-referral-admin">
			<div class="hpr-admin-header"><div class="hpr-admin-mark"><span class="dashicons dashicons-chart-area" aria-hidden="true"></span></div><div><p class="hpr-admin-kicker">HPR REFER A FRIEND</p><h1>Statistics</h1><p>A clear view of each referral, from invitation to reward.</p></div></div>
			<?php self::render_status_notice(); ?>
			<div class="hpr-admin-stats-grid" aria-label="Referral program overview">
				<div class="hpr-stat-card"><span class="hpr-stat-card__label">Invite link clicks</span><strong><?php echo esc_html( number_format_i18n( $total_clicks ) ); ?></strong><span>Tracked referral link visits</span></div>
				<div class="hpr-stat-card"><span class="hpr-stat-card__label">Approved accounts</span><strong>—</strong><span>Ultimate Member integration planned</span></div>
				<div class="hpr-stat-card"><span class="hpr-stat-card__label">Eligible orders</span><strong>—</strong><span>WooCommerce rewards planned</span></div>
			</div>
			<section class="hpr-admin-card hpr-admin-table-card"><div class="hpr-admin-card__heading"><div><h2>Referral activity</h2><p>Clicks are counted when a valid personal referral link is opened. Account and order events will be added in a later release.</p></div></div><div class="hpr-admin-table-wrap"><table class="widefat striped"><thead><tr><th>Referring account</th><th>Link clicks</th><th>Last click (UTC)</th><th>Approved friends</th><th>Eligible orders</th></tr></thead><tbody>
				<?php if ( $click_rows ) : ?>
					<?php foreach ( $click_rows as $click_row ) : ?>
						<?php $referrer = get_userdata( $click_row->referrer_user_id ); ?>
						<tr><td><?php echo esc_html( $referrer ? $referrer->display_name : sprintf( 'Deleted user #%d', $click_row->referrer_user_id ) ); ?></td><td><?php echo esc_html( number_format_i18n( $click_row->click_count ) ); ?></td><td><?php echo esc_html( get_date_from_gmt( $click_row->last_click, 'Y-m-d H:i' ) ); ?></td><td>—</td><td>—</td></tr>
					<?php endforeach; ?>
				<?php else : ?>
					<tr><td colspan="5" class="hpr-empty-state">No referral link clicks yet.</td></tr>
				<?php endif; ?>
				</tbody></table></div></section>
		</div>
		<?php
	}

	/**
	 * Explain which features are available in this release.
	 *
	 * @return void
	 */
	private static function render_status_notice() {
		?><div class="notice notice-info hpr-release-notice"><p><strong>Version 0.2 — referral links and click tracking.</strong> Signed-in customers get a personal invite link; clicks are recorded and the URL is cleaned after first arrival. Account approval syncing and automatic coupon creation are planned for a later release; discounts are not issued by this version.</p></div><?php
	}
}

HPR_Referral_Admin::init();
