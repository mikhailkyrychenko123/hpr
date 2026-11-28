=== HPR Refer a Friend ===
Contributors: mikhailkyrychenko
Tags: referrals, woocommerce, sharing, coupons
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.3.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A responsive referral program for HPR with personal invite links, referral click and registration tracking, a member dashboard, configurable invitation copy, and optional WooCommerce product placement.

== Description ==

HPR Refer a Friend adds a button that opens an invitation panel with a visible personal referral link, email, text message, and copy-link actions. The plugin creates a Referrals & Rewards page on activation and provides `[hpr_referrals_account]` for displaying the same member dashboard on any page. When WooCommerce is active, the dashboard is also available in My Account. When Ultimate Member is active, it is added as an account tab there too.

Signed-in customers receive a stable random invite link. Valid clicks are recorded, first-touch attribution is retained in a secure, HTTP-only first-party cookie for 30 days, and the browser is redirected to the same page without the referral parameter. When an invited person registers, the referral is linked to their account. Ultimate Member approval states are synchronized when Ultimate Member is active.

Version 0.3.1 displays referral dashboards inside WooCommerce My Account and Ultimate Member account tabs when those plugins are active. Version 0.3.0 displays link clicks, referred registrations, account approval, and pending reward states. Automatic discount-code creation and WooCommerce order verification are not enabled yet.

Plugin author: Mikhail Kyrychenko (mikhail.kyrychenko@gmail.com).

== Installation ==

1. Upload the `hpr-referral` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the Plugins screen in WordPress.
3. Open HPR Referrals > Settings to customize the button and invitation text and view the member dashboard shortcode.
4. Add `[hpr_referral_button]` to a page or post, or select WooCommerce products for automatic placement.
5. The `[hpr_referrals_account]` page is created on activation. The same dashboard appears in WooCommerce My Account and Ultimate Member accounts when those plugins are active. Use the shortcode on another page if desired.

== Frequently Asked Questions ==

= Does this version issue discount coupons? =

No. This release records clicks and referred registrations and displays reward progress. Real coupon creation and eligible-order checks are planned for a later release.

= Is WooCommerce required? =

No. The shortcode works without WooCommerce. WooCommerce is only needed for product selection and automatic product-page placement.
