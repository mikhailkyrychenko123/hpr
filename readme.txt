=== HPR Refer a Friend ===
Contributors: mikhailkyrychenko
Tags: referrals, woocommerce, sharing, coupons
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A responsive referral sharing interface for HPR with individual referral links, click tracking, configurable invitation copy, and optional WooCommerce product placement.

== Description ==

HPR Refer a Friend adds a button that opens an invitation panel with a visible personal referral link, email, text message, and copy-link actions. Signed-in customers receive their own random link. The first valid link click is recorded, attribution is retained in a secure, HTTP-only first-party cookie for 30 days, and the browser is redirected to the same page without the referral parameter. Guests are invited to sign in or create an account to get a personal link.

Version 0.2.0 records referral link clicks. Ultimate Member approval integration and automatic coupon issuance are not included yet.

Plugin author: Mikhail Kyrychenko (mikhail.kyrychenko@gmail.com).

== Installation ==

1. Upload the `hpr-referral` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the Plugins screen in WordPress.
3. Open HPR Referrals > Settings to customize the button and invitation text.
4. Add `[hpr_referral_button]` to a page or post, or select WooCommerce products for automatic placement.

== Frequently Asked Questions ==

= Does this version issue discount coupons? =

No. This release provides the share interface. Referral tracking and automatic coupon issuance are planned for a later release.

= Is WooCommerce required? =

No. The shortcode works without WooCommerce. WooCommerce is only needed for product selection and automatic product-page placement.
