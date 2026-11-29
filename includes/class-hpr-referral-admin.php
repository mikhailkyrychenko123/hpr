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
		add_filter( 'plugin_row_meta', array( __CLASS__, 'add_plugin_row_meta' ), 10, 2 );
	}

	/**
	 * Add the HPR site link to this plugin's row in the Plugins screen.
	 *
	 * @param array  $links Existing plugin row links.
	 * @param string $file  Plugin basename.
	 * @return array
	 */
	public static function add_plugin_row_meta( $links, $file ) {
		$plugin_file = plugin_basename( HPR_REFERRAL_PATH . 'hpr-referral.php' );
		if ( $plugin_file !== $file ) {
			return $links;
		}

		$links[] = sprintf(
			'<a href="%1$s" target="_blank" rel="noopener noreferrer">%2$s</a>',
			esc_url( 'https://basturma.kiev.ua/' ),
			esc_html( 'basturma.kiev.ua' )
		);

		return $links;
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
		$prefix   = isset( $input['coupon_prefix'] ) ? strtoupper( preg_replace( '/[^A-Z0-9_-]/i', '', sanitize_text_field( $input['coupon_prefix'] ) ) ) : $defaults['coupon_prefix'];
		$referrer_prefix = isset( $input['referrer_coupon_prefix'] ) ? strtoupper( preg_replace( '/[^A-Z0-9_-]/i', '', sanitize_text_field( $input['referrer_coupon_prefix'] ) ) ) : $defaults['referrer_coupon_prefix'];
		$discount = isset( $input['coupon_discount'] ) ? (float) $input['coupon_discount'] : (float) $defaults['coupon_discount'];
		$usage    = isset( $input['coupon_usage'] ) ? sanitize_key( $input['coupon_usage'] ) : $defaults['coupon_usage'];
		$expiry   = isset( $input['coupon_expiry_days'] ) ? absint( $input['coupon_expiry_days'] ) : absint( $defaults['coupon_expiry_days'] );
		$minimum  = isset( $input['coupon_minimum_spend'] ) ? max( 0, (float) $input['coupon_minimum_spend'] ) : (float) $defaults['coupon_minimum_spend'];
		$usage    = in_array( $usage, array( 'single', 'unlimited' ), true ) ? $usage : 'single';
		$order_status = isset( $input['reward_order_status'] ) ? sanitize_key( $input['reward_order_status'] ) : $defaults['reward_order_status'];
		$order_statuses = array_keys( HPR_Referral::get_order_status_options() );
		if ( ! in_array( $order_status, $order_statuses, true ) ) {
			$order_status = 'processing';
		}

		return array(
			'button_text' => isset( $input['button_text'] ) ? sanitize_text_field( $input['button_text'] ) : $defaults['button_text'],
			'heading'     => isset( $input['heading'] ) ? sanitize_text_field( $input['heading'] ) : $defaults['heading'],
			'message'     => isset( $input['message'] ) ? sanitize_textarea_field( $input['message'] ) : $defaults['message'],
			'product_ids' => $ids,
			'registration_url' => isset( $input['registration_url'] ) ? esc_url_raw( $input['registration_url'] ) : $defaults['registration_url'],
			'coupon_prefix' => '' !== $prefix ? substr( $prefix, 0, 30 ) : $defaults['coupon_prefix'],
			'coupon_discount' => min( 100, max( 1, $discount ) ),
			'coupon_usage' => $usage,
			'coupon_expiry_days' => min( 3650, $expiry ),
			'coupon_minimum_spend' => function_exists( 'wc_format_decimal' ) ? wc_format_decimal( $minimum ) : (string) $minimum,
			'coupon_individual_use' => isset( $input['coupon_individual_use'] ) ? 1 : 0,
			'coupon_email_subject' => isset( $input['coupon_email_subject'] ) && '' !== trim( sanitize_text_field( $input['coupon_email_subject'] ) ) ? substr( sanitize_text_field( $input['coupon_email_subject'] ), 0, 200 ) : $defaults['coupon_email_subject'],
			'coupon_email_body' => isset( $input['coupon_email_body'] ) && '' !== trim( sanitize_textarea_field( $input['coupon_email_body'] ) ) ? substr( sanitize_textarea_field( $input['coupon_email_body'] ), 0, 5000 ) : $defaults['coupon_email_body'],
			'referrer_coupon_prefix' => '' !== $referrer_prefix ? substr( $referrer_prefix, 0, 30 ) : $defaults['referrer_coupon_prefix'],
			'reward_order_status' => $order_status,
			'referrer_email_subject' => isset( $input['referrer_email_subject'] ) && '' !== trim( sanitize_text_field( $input['referrer_email_subject'] ) ) ? substr( sanitize_text_field( $input['referrer_email_subject'] ), 0, 200 ) : $defaults['referrer_email_subject'],
			'referrer_email_body' => isset( $input['referrer_email_body'] ) && '' !== trim( sanitize_textarea_field( $input['referrer_email_body'] ) ) ? substr( sanitize_textarea_field( $input['referrer_email_body'] ), 0, 5000 ) : $defaults['referrer_email_body'],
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
		$dependencies = array();
		if ( 'hpr-referral-settings' === $page && class_exists( 'WooCommerce' ) ) {
			wp_enqueue_script( 'wc-enhanced-select' );
			wp_enqueue_style( 'woocommerce_admin_styles' );
			$dependencies[] = 'wc-enhanced-select';
		}
		if ( 'hpr-referral-settings' === $page ) {
			wp_enqueue_script( 'hpr-referral-admin', HPR_REFERRAL_URL . 'assets/js/admin.js', $dependencies, HPR_REFERRAL_VERSION, true );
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
		$account_page_id  = absint( get_option( 'hpr_referral_account_page_id' ) );
		$account_page_url = $account_page_id ? get_permalink( $account_page_id ) : '';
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
				</section>
				<section class="hpr-admin-card">
					<div class="hpr-admin-card__heading"><span class="hpr-admin-step">02</span><div><h2>Friend coupon</h2><p>Issue a unique first-order coupon after Ultimate Member approves an invited account.</p></div></div>
					<?php if ( class_exists( 'WooCommerce' ) ) : ?>
						<?php if ( ! function_exists( 'UM' ) ) : ?><p class="description">Activate Ultimate Member to approve referred accounts and trigger coupon issuance.</p><?php endif; ?>
						<div class="hpr-admin-field"><label for="hpr-referral-coupon-prefix">Coupon code prefix</label><input class="regular-text" id="hpr-referral-coupon-prefix" type="text" name="hpr_referral_settings[coupon_prefix]" value="<?php echo esc_attr( $settings['coupon_prefix'] ); ?>" maxlength="30" /><p class="description">A random code is added after this prefix for every approved referred member. Default: HPR-FRIEND-.</p></div>
						<div class="hpr-admin-field"><label for="hpr-referral-coupon-discount">Discount percentage</label><input id="hpr-referral-coupon-discount" type="number" name="hpr_referral_settings[coupon_discount]" value="<?php echo esc_attr( $settings['coupon_discount'] ); ?>" min="1" max="100" step="0.1" /><p class="description">Default: 15% off the first eligible paid order.</p></div>
						<div class="hpr-admin-field"><label for="hpr-referral-coupon-usage">Coupon usage</label><select id="hpr-referral-coupon-usage" name="hpr_referral_settings[coupon_usage]"><option value="single" <?php selected( $settings['coupon_usage'], 'single' ); ?>>One use total</option><option value="unlimited" <?php selected( $settings['coupon_usage'], 'unlimited' ); ?>>Multiple uses</option></select><p class="description">Default: one use, restricted to the first paid order. Multiple-use mode allows the referred member to reuse the code on later orders.</p></div>
						<div class="hpr-admin-field"><label for="hpr-referral-coupon-expiry">Expires after (days)</label><input id="hpr-referral-coupon-expiry" type="number" name="hpr_referral_settings[coupon_expiry_days]" value="<?php echo esc_attr( $settings['coupon_expiry_days'] ); ?>" min="0" max="3650" step="1" /><p class="description">Default: 30 days after approval. Enter 0 for no expiry.</p></div>
						<div class="hpr-admin-field"><label for="hpr-referral-coupon-minimum">Minimum order subtotal</label><input id="hpr-referral-coupon-minimum" type="number" name="hpr_referral_settings[coupon_minimum_spend]" value="<?php echo esc_attr( $settings['coupon_minimum_spend'] ); ?>" min="0" step="0.01" /><p class="description">Default: 0, so there is no minimum spend.</p></div>
						<div class="hpr-admin-field"><label><input type="checkbox" name="hpr_referral_settings[coupon_individual_use]" value="1" <?php checked( ! empty( $settings['coupon_individual_use'] ) ); ?> /> Prevent combining this coupon with other coupons</label><p class="description">Enabled by default.</p></div>
						<div class="hpr-admin-field"><label for="hpr-referral-coupon-email-subject">Coupon email subject</label><input class="regular-text" id="hpr-referral-coupon-email-subject" type="text" name="hpr_referral_settings[coupon_email_subject]" value="<?php echo esc_attr( $settings['coupon_email_subject'] ); ?>" maxlength="200" /><p class="description">Available placeholders work in both the subject and message.</p></div>
						<div class="hpr-admin-field"><label for="hpr-referral-coupon-email-body">Coupon email message</label><textarea class="large-text" id="hpr-referral-coupon-email-body" name="hpr_referral_settings[coupon_email_body]" rows="10" maxlength="5000"><?php echo esc_textarea( $settings['coupon_email_body'] ); ?></textarea><p class="description">Personalize the plain-text email sent after approval. Available placeholders: <code>{first_name}</code>, <code>{coupon_code}</code>, <code>{discount_percentage}</code>, <code>{coupon_usage}</code>, <code>{coupon_expiry_line}</code>, <code>{account_url}</code>, and <code>{site_name}</code>. If there is no expiry, <code>{coupon_expiry_line}</code> is blank. The email uses WordPress mail, so an active SMTP plugin configured for WordPress will handle delivery automatically.</p></div>
						<p class="description">Friend coupons are tied to the invited member’s email and shown in their Referrals &amp; Rewards dashboard. The percentage, usage, expiry, minimum subtotal, and combine-coupon rules below apply to both reward coupons.</p>
						<h3 class="hpr-admin-subheading">Referrer reward</h3>
						<div class="hpr-admin-field"><label for="hpr-referral-reward-order-status">Issue the referrer coupon when the invited order reaches</label><select id="hpr-referral-reward-order-status" name="hpr_referral_settings[reward_order_status]"><?php foreach ( HPR_Referral::get_order_status_options() as $status => $label ) : ?><option value="<?php echo esc_attr( $status ); ?>" <?php selected( $settings['reward_order_status'], $status ); ?>><?php echo esc_html( $label ); ?></option><?php endforeach; ?></select><p class="description">Default: Processing. Moving the same order back into this status will not issue a second reward. A cancellation or refund revokes an unused reward; a later separate eligible order can qualify.</p></div>
						<div class="hpr-admin-field"><label for="hpr-referral-referrer-prefix">Referrer coupon code prefix</label><input class="regular-text" id="hpr-referral-referrer-prefix" type="text" name="hpr_referral_settings[referrer_coupon_prefix]" value="<?php echo esc_attr( $settings['referrer_coupon_prefix'] ); ?>" maxlength="30" /><p class="description">A unique code is created for the inviting member. Default: HPR-REFERRER-.</p></div>
						<div class="hpr-admin-field"><label for="hpr-referral-referrer-email-subject">Referrer reward email subject</label><input class="regular-text" id="hpr-referral-referrer-email-subject" type="text" name="hpr_referral_settings[referrer_email_subject]" value="<?php echo esc_attr( $settings['referrer_email_subject'] ); ?>" maxlength="200" /><p class="description">Available placeholders work in the subject and message.</p></div>
						<div class="hpr-admin-field"><label for="hpr-referral-referrer-email-body">Referrer reward email message</label><textarea class="large-text" id="hpr-referral-referrer-email-body" name="hpr_referral_settings[referrer_email_body]" rows="8" maxlength="5000"><?php echo esc_textarea( $settings['referrer_email_body'] ); ?></textarea><p class="description">Available placeholders: <code>{first_name}</code>, <code>{friend_name}</code>, <code>{order_number}</code>, <code>{coupon_code}</code>, <code>{discount_percentage}</code>, <code>{coupon_usage}</code>, <code>{coupon_expiry_line}</code>, <code>{account_url}</code>, and <code>{site_name}</code>. Email uses WordPress mail and any configured SMTP plugin.</p></div>
					<?php else : ?>
						<p class="description">Install and activate WooCommerce to configure and issue referral coupons.</p>
					<?php endif; ?>
				</section>
				<?php if ( class_exists( 'WooCommerce' ) ) : ?>
					<section class="hpr-admin-card">
						<div class="hpr-admin-card__heading"><span class="hpr-admin-step">03</span><div><h2>Product placement</h2><p>Choose the products where WooCommerce should display the button.</p></div></div>
						<div class="hpr-admin-field"><label for="hpr-referral-products">Show on products</label><select class="wc-product-search" id="hpr-referral-products" name="hpr_referral_settings[product_ids][]" multiple="multiple" style="width:100%;" data-placeholder="Search for products…" data-action="woocommerce_json_search_products_and_variations" data-allow_clear="true">
							<?php foreach ( $settings['product_ids'] as $product_id ) : ?>
								<?php $product = wc_get_product( $product_id ); ?>
								<?php if ( $product ) : ?><option value="<?php echo esc_attr( $product_id ); ?>" selected="selected"><?php echo esc_html( $product->get_formatted_name() ); ?></option><?php endif; ?>
							<?php endforeach; ?>
						</select><p class="description">The button is added to each selected product page. The shortcode can also place it anywhere.</p></div>
					</section>
				<?php else : ?>
					<section class="hpr-admin-card hpr-admin-card--muted"><div class="hpr-admin-card__heading"><span class="hpr-admin-step">03</span><div><h2>Product placement</h2><p>Install and activate WooCommerce to select products for automatic placement. The shortcode remains available.</p></div></div></section>
				<?php endif; ?>
				<section class="hpr-admin-card hpr-admin-card--shortcode"><div class="hpr-admin-card__heading"><span class="hpr-admin-step">04</span><div><h2>Sharing button</h2><p>Add the share button to any page, post, or shortcode block.</p></div></div><code>[hpr_referral_button]</code></section>
				<section class="hpr-admin-card hpr-admin-card--shortcode"><div class="hpr-admin-card__heading"><span class="hpr-admin-step">05</span><div><h2>Member referral page</h2><p>The plugin creates this page automatically for signed-in members. It shows the personal link, referral clicks, registered friends, account approval, and reward status.</p></div></div><p><strong>Page:</strong> <?php if ( $account_page_url ) : ?><a href="<?php echo esc_url( $account_page_url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $account_page_url ); ?></a><?php else : ?>Created automatically when the plugin is activated or updated.<?php endif; ?></p><p><strong>Shortcode:</strong> <code>[hpr_referrals_account]</code></p><p class="description">Use this shortcode to display the same member page on another page. Friend coupons are emailed after Ultimate Member approval; referrer coupons are issued after the selected order status.</p></section>
				<?php submit_button( __( 'Save settings', 'hpr-referral' ), 'primary hpr-save-button' ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the referral statistics page.
	 *
	 * @return void
	 */
	public static function render_statistics_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		$events_table     = $wpdb->prefix . 'hpr_referral_events';
		$referrals_table  = $wpdb->prefix . 'hpr_referrals';
		$total_clicks     = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$events_table} WHERE event_type = 'click'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$click_rows       = $wpdb->get_results( "SELECT referrer_user_id, COUNT(*) AS click_count, COUNT(DISTINCT NULLIF(visitor_hash, '')) AS visitor_count, MAX(created_at) AS last_click FROM {$events_table} WHERE event_type = 'click' GROUP BY referrer_user_id ORDER BY last_click DESC LIMIT 25" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$registered_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$referrals_table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$approved_count   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$referrals_table} WHERE account_status = 'approved'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$eligible_orders  = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$events_table} WHERE event_type = 'qualifying_order'" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$friend_coupons   = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$referrals_table} WHERE friend_coupon_id IS NOT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$referrer_coupons = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$referrals_table} WHERE referrer_coupon_id IS NOT NULL" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$journey_rows     = $wpdb->get_results( "SELECT * FROM {$referrals_table} ORDER BY registered_at DESC LIMIT 100" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		?>
		<div class="wrap hpr-referral-admin">
			<div class="hpr-admin-header"><div class="hpr-admin-mark"><span class="dashicons dashicons-chart-area" aria-hidden="true"></span></div><div><p class="hpr-admin-kicker">HPR REFER A FRIEND</p><h1>Statistics</h1><p>A clear view of each referral, from invitation to reward.</p></div></div>
			<?php self::render_status_notice(); ?>
			<div class="hpr-admin-stats-grid" aria-label="Referral program overview">
				<div class="hpr-stat-card"><span class="hpr-stat-card__label">Invite link clicks</span><strong><?php echo esc_html( number_format_i18n( $total_clicks ) ); ?></strong><span>Repeated visits are included</span></div>
				<div class="hpr-stat-card"><span class="hpr-stat-card__label">Registered friends</span><strong><?php echo esc_html( number_format_i18n( $registered_count ) ); ?></strong><span><?php echo esc_html( number_format_i18n( $approved_count ) ); ?> approved accounts</span></div>
				<div class="hpr-stat-card"><span class="hpr-stat-card__label">Eligible orders</span><strong><?php echo esc_html( number_format_i18n( $eligible_orders ) ); ?></strong><span>Reached the configured trigger status</span></div>
				<div class="hpr-stat-card"><span class="hpr-stat-card__label">Friend coupons</span><strong><?php echo esc_html( number_format_i18n( $friend_coupons ) ); ?></strong><span>Issued after account approval</span></div>
				<div class="hpr-stat-card"><span class="hpr-stat-card__label">Referrer coupons</span><strong><?php echo esc_html( number_format_i18n( $referrer_coupons ) ); ?></strong><span>Issued after an eligible order</span></div>
			</div>
			<section class="hpr-admin-card hpr-admin-table-card"><div class="hpr-admin-card__heading"><div><h2>Link activity</h2><p>Click totals include repeat visits. Known browser IDs are anonymous random cookies, not device fingerprints.</p></div></div><div class="hpr-admin-table-wrap"><table class="widefat striped"><thead><tr><th>Referring account</th><th>Clicks</th><th>Known browsers</th><th>Registered friends</th><th>Approved friends</th><th>Last click (UTC)</th></tr></thead><tbody>
				<?php if ( $click_rows ) : ?>
					<?php foreach ( $click_rows as $click_row ) : ?>
						<?php $referrer = get_userdata( $click_row->referrer_user_id ); ?>
						<?php $user_registered_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$referrals_table} WHERE referrer_user_id = %d", $click_row->referrer_user_id ) ); ?>
						<?php $user_approved_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$referrals_table} WHERE referrer_user_id = %d AND account_status = 'approved'", $click_row->referrer_user_id ) ); ?>
						<tr><td><?php echo esc_html( $referrer ? $referrer->display_name : sprintf( 'Deleted user #%d', $click_row->referrer_user_id ) ); ?></td><td><?php echo esc_html( number_format_i18n( $click_row->click_count ) ); ?></td><td><?php echo esc_html( number_format_i18n( $click_row->visitor_count ) ); ?></td><td><?php echo esc_html( number_format_i18n( $user_registered_count ) ); ?></td><td><?php echo esc_html( number_format_i18n( $user_approved_count ) ); ?></td><td><?php echo esc_html( $click_row->last_click ); ?></td></tr>
					<?php endforeach; ?>
				<?php else : ?>
					<tr><td colspan="6" class="hpr-empty-state">No referral link clicks yet.</td></tr>
				<?php endif; ?>
				</tbody></table></div></section>
			<section class="hpr-admin-card hpr-admin-table-card"><div class="hpr-admin-card__heading"><div><h2>Referral journeys</h2><p>The first-touch link is stored in a 30-day first-party browser cookie. Browsers or devices cannot be linked unless the invite link is opened there too; no fingerprinting is used.</p></div></div><div class="hpr-admin-table-wrap"><table class="widefat striped"><thead><tr><th>Referrer</th><th>Friend</th><th>Clicks on signup browser</th><th>Registered</th><th>Approval</th><th>Qualifying order</th><th>Friend coupon</th><th>Referrer reward</th><th>Event history</th></tr></thead><tbody>
				<?php if ( $journey_rows ) : ?>
					<?php foreach ( $journey_rows as $journey ) : ?>
						<?php
						$referrer = get_userdata( absint( $journey->referrer_user_id ) );
						$friend = get_userdata( absint( $journey->referred_user_id ) );
						$registration_event = $wpdb->get_row( $wpdb->prepare( "SELECT visitor_hash FROM {$events_table} WHERE referred_user_id = %d AND event_type = 'registration' ORDER BY id ASC LIMIT 1", $journey->referred_user_id ) );
						$browser_clicks = $registration_event && $registration_event->visitor_hash ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$events_table} WHERE token_hash = %s AND visitor_hash = %s AND event_type = 'click'", $journey->token_hash, $registration_event->visitor_hash ) ) : null;
						$order = absint( $journey->order_id ) && function_exists( 'wc_get_order' ) ? wc_get_order( absint( $journey->order_id ) ) : false;
						$friend_coupon = absint( $journey->friend_coupon_id ) && class_exists( 'WC_Coupon' ) ? new WC_Coupon( absint( $journey->friend_coupon_id ) ) : false;
						$referrer_coupon = absint( $journey->referrer_coupon_id ) && class_exists( 'WC_Coupon' ) ? new WC_Coupon( absint( $journey->referrer_coupon_id ) ) : false;
						$history = $registration_event && $registration_event->visitor_hash ? $wpdb->get_results( $wpdb->prepare( "SELECT event_type, object_id, event_details, created_at FROM {$events_table} WHERE referred_user_id = %d OR (event_type = 'click' AND token_hash = %s AND visitor_hash = %s) ORDER BY created_at ASC, id ASC", $journey->referred_user_id, $journey->token_hash, $registration_event->visitor_hash ) ) : $wpdb->get_results( $wpdb->prepare( "SELECT event_type, object_id, event_details, created_at FROM {$events_table} WHERE referred_user_id = %d ORDER BY created_at ASC, id ASC", $journey->referred_user_id ) );
						?>
						<tr>
							<td><?php echo esc_html( $referrer ? $referrer->display_name : sprintf( 'Deleted #%d', $journey->referrer_user_id ) ); ?></td>
							<td><?php echo esc_html( $friend ? $friend->display_name : sprintf( 'Deleted #%d', $journey->referred_user_id ) ); ?></td>
							<td><?php echo null === $browser_clicks ? 'Not linked' : esc_html( number_format_i18n( $browser_clicks ) ); ?></td>
							<td><?php echo esc_html( get_date_from_gmt( $journey->registered_at, 'Y-m-d H:i' ) ); ?></td>
							<td><?php echo esc_html( $journey->account_status ); ?><?php if ( $journey->approved_at ) : ?><br /><small><?php echo esc_html( get_date_from_gmt( $journey->approved_at, 'Y-m-d H:i' ) ); ?></small><?php endif; ?></td>
							<td><?php if ( $order ) : ?>#<?php echo esc_html( $order->get_order_number() ); ?><br /><small><?php echo esc_html( wc_get_order_status_name( $order->get_status() ) ); ?></small><?php else : ?><?php echo esc_html( 'pending_first_order' === $journey->referrer_coupon_status ? 'No active qualifying order' : '—' ); ?><?php endif; ?></td>
							<td><?php echo esc_html( $journey->friend_coupon_status ); ?><?php if ( $friend_coupon && $friend_coupon->get_id() ) : ?><br /><code><?php echo esc_html( $friend_coupon->get_code() ); ?></code><?php endif; ?></td>
							<td><?php echo esc_html( $journey->referrer_coupon_status ); ?><?php if ( $referrer_coupon && $referrer_coupon->get_id() ) : ?><br /><code><?php echo esc_html( $referrer_coupon->get_code() ); ?></code><?php endif; ?></td>
							<td><?php if ( $history ) : ?><details class="hpr-event-history"><summary><?php echo esc_html( sprintf( '%d events', count( $history ) ) ); ?></summary><ol><?php foreach ( $history as $event ) : ?><li><time><?php echo esc_html( get_date_from_gmt( $event->created_at, 'Y-m-d H:i' ) ); ?></time> — <?php echo esc_html( self::format_event( $event ) ); ?></li><?php endforeach; ?></ol></details><?php else : ?>—<?php endif; ?></td>
						</tr>
					<?php endforeach; ?>
				<?php else : ?>
					<tr><td colspan="9" class="hpr-empty-state">No referral registrations yet.</td></tr>
				<?php endif; ?>
				</tbody></table></div></section>
		</div>
		<?php
	}

	/**
	 * Format an event for the referral journey history.
	 *
	 * @param object $event Event database row.
	 * @return string
	 */
	private static function format_event( $event ) {
		$details = $event->event_details ? json_decode( $event->event_details, true ) : array();
		$details = is_array( $details ) ? $details : array();
		$labels  = array(
			'registration'            => 'Registered',
			'account_status_changed'  => 'Account status changed: ' . ( isset( $details['from'] ) ? $details['from'] : '—' ) . ' → ' . ( isset( $details['to'] ) ? $details['to'] : '—' ),
			'account_approved'        => 'Account approved',
			'order_status_changed'    => 'Order status: ' . ( isset( $details['from'] ) ? $details['from'] : '—' ) . ' → ' . ( isset( $details['to'] ) ? $details['to'] : '—' ),
			'qualifying_order'        => 'Qualifying order ' . ( isset( $details['order_number'] ) ? '#' . $details['order_number'] : '#' . $event->object_id ),
			'order_refunded'          => 'Order refunded: #' . ( isset( $details['order_id'] ) ? $details['order_id'] : '—' ),
			'friend_coupon_issued'    => 'Friend coupon issued: ' . ( isset( $details['coupon_code'] ) ? $details['coupon_code'] : '' ),
			'referrer_coupon_issued'  => 'Referrer coupon issued: ' . ( isset( $details['coupon_code'] ) ? $details['coupon_code'] : '' ),
			'coupon_redeemed'         => 'Coupon used: ' . ( isset( $details['coupon_code'] ) ? $details['coupon_code'] : '' ),
			'coupon_usage_released'   => 'Coupon use restored after refund: ' . ( isset( $details['coupon_code'] ) ? $details['coupon_code'] : '' ),
			'referrer_reward_revoked' => 'Referrer reward revoked (' . ( isset( $details['reason'] ) ? $details['reason'] : 'order update' ) . '): ' . ( isset( $details['result'] ) ? $details['result'] : '' ),
			'coupon_email_accepted'   => 'Coupon email accepted by WordPress mail',
			'coupon_email_failed'     => 'Coupon email was not accepted by WordPress mail',
		);
		return isset( $labels[ $event->event_type ] ) ? $labels[ $event->event_type ] : ucwords( str_replace( '_', ' ', $event->event_type ) );
	}

	/**
	 * Explain which features are available in this release.
	 *
	 * @return void
	 */
	private static function render_status_notice() {
		?><div class="notice notice-info hpr-release-notice"><p><strong>Version 0.5 — complete referral rewards.</strong> Friend coupons follow account approval; referrer coupons follow the selected WooCommerce order status. Canceled or refunded orders revoke unused rewards.</p></div><?php
	}
}

HPR_Referral_Admin::init();
