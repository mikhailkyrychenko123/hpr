=== HPR Refer a Friend ===
Contributors: mikhailkyrychenko
Tags: referrals, woocommerce, sharing, coupons
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.4.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A responsive referral program for HPR with personal invite links, referral click and registration tracking, a member dashboard, configurable invitation copy, and optional WooCommerce product placement.

== Description ==

HPR Refer a Friend adds a button that opens an invitation panel with a visible personal referral link, email, text message, and copy-link actions. The plugin creates a Referrals & Rewards page on activation and provides `[hpr_referrals_account]` for displaying the same member dashboard on any page. When WooCommerce is active, the dashboard is also available in My Account. When Ultimate Member is active, it is added as an account tab there too.

Signed-in customers receive a stable random invite link. Valid clicks are recorded, first-touch attribution is retained in a secure, HTTP-only first-party cookie for 30 days, and the browser is redirected to the same page without the referral parameter. When an invited person registers, the referral is linked to their account. Ultimate Member approval states are synchronized when Ultimate Member is active.

Version 0.4.3 creates a unique WooCommerce coupon for a referred member after Ultimate Member approves the account. By default, it is restricted to the member's first paid order. The coupon is tied to the member's email, shown in the Referrals & Rewards dashboard, and sent by email using an editable subject and message. Settings sections are displayed as collapsible accordions. The registration page URL is auto-detected and its manual setting is hidden for now. The referrer's reward after the friend's first eligible order is not enabled yet.

Coupon defaults are a 15% discount, the `HPR-FRIEND-` prefix, one total use, 30 days validity, no minimum spend, and no combining with other coupons. In the default one-use mode, the coupon is limited to the referred member's first paid order. The settings can instead allow repeat use. The coupon email subject and plain-text body are editable, with placeholders for the member name, coupon code, discount, usage, expiry, account link, and site name. Email delivery uses WordPress mail, so configured SMTP plugins can process it normally.

Plugin author: Mikhail Kyrychenko (mikhail.kyrychenko@gmail.com).

== Installation ==

1. Upload the `hpr-referral` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the Plugins screen in WordPress.
3. Open HPR Referrals > Settings to customize the button and invitation text, friend coupon email, and view the member dashboard shortcode.
4. Add `[hpr_referral_button]` to a page or post, or select WooCommerce products for automatic placement.
5. The `[hpr_referrals_account]` page is created on activation. The same dashboard appears in WooCommerce My Account and Ultimate Member accounts when those plugins are active. Use the shortcode on another page if desired.

== Frequently Asked Questions ==

= Does this version issue discount coupons? =

Yes. A unique 15% coupon is created and emailed to an invited member after Ultimate Member approves their account. The email subject and message can be customized in HPR Referrals > Settings with placeholders for the member name, coupon code, discount, usage, expiry, account link, and site name. By default, the coupon is restricted to that member's first paid order. The referrer's reward after the friend's first eligible order is planned for a later release.

= Is WooCommerce required? =

The sharing shortcode works without WooCommerce. Coupon creation, order eligibility checks, product selection, and automatic product-page placement require WooCommerce.
