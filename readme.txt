=== HPR Refer a Friend ===
Contributors: mikhailkyrychenko
Tags: referrals, woocommerce, sharing, coupons
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.5.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A responsive referral program for HPR with personal invite links, referral click and registration tracking, a member dashboard, configurable invitation copy, and optional WooCommerce product placement.

== Description ==

HPR Refer a Friend adds a button that opens an invitation panel with a visible personal referral link, email, text message, and copy-link actions. The plugin creates a Referrals & Rewards page on activation and provides `[hpr_referrals_account]` for displaying the same member dashboard on any page. When WooCommerce is active, the dashboard is also available in My Account. When Ultimate Member is active, it is added as an account tab there too.

Signed-in customers receive a stable random invite link. Valid clicks are recorded, first-touch attribution is retained in a secure, HTTP-only first-party cookie for 30 days, and the browser is redirected to the same page without the referral parameter. When an invited person registers, the referral is linked to their account. Ultimate Member approval states are synchronized when Ultimate Member is active.

Version 0.5.0 creates a unique WooCommerce coupon for the referred member after Ultimate Member approves the account, and a separate coupon for the referrer when the invited member's order reaches the configured WooCommerce status (Processing by default). The referrer's coupon is tied to their account email and sent by email. Canceled or refunded qualifying orders revoke an unused referrer coupon; if that coupon was already used, it is expired and marked revoked, and no replacement is issued for that referral. A later separate eligible order can qualify only when the earlier reward was unused. The same order cannot issue a second coupon if its status changes away from and back to the trigger status. The admin statistics page shows referral journeys, link clicks, approval, order status changes, coupons, coupon redemptions, and refund activity.

Version 0.5.1 adds the device share sheet where supported, keeps email and text links as a fallback, and fixes the copy-link feedback handler in the referral dashboard.

Version 0.5.2 styles the guest referral page, removes duplicate headings and presents one clear account-registration button.

Version 0.5.3 adds a clickable basturma.kiev.ua link to the plugin row in the WordPress Plugins screen.

Coupon defaults are a 15% discount, the `HPR-FRIEND-` prefix for friends and `HPR-REFERRER-` prefix for inviters, one total use, 30 days validity, no minimum spend, and no combining with other coupons. These shared coupon limits can instead allow repeat use. Friend coupons are limited to the invited member's first paid order in one-use mode; referrer coupons are limited to that member's next eligible order. The coupon email subjects and plain-text bodies are editable. Email delivery uses WordPress mail, so configured SMTP plugins can process it normally. Anonymous click tracking uses a random first-party browser cookie for 30 days and does not fingerprint devices; cross-device activity cannot be joined unless the invitation is opened on that device before registration.

Plugin author: Mikhail Kyrychenko (mikhail.kyrychenko@gmail.com).

== Installation ==

1. Upload the `hpr-referral` folder to the `/wp-content/plugins/` directory.
2. Activate the plugin through the Plugins screen in WordPress.
3. Open HPR Referrals > Settings to customize invitation copy, both coupon emails, the qualifying WooCommerce order status, and coupon rules.
4. Add `[hpr_referral_button]` to a page or post, or select WooCommerce products for automatic placement.
5. The `[hpr_referrals_account]` page is created on activation. The same dashboard appears in WooCommerce My Account and Ultimate Member accounts when those plugins are active. Use the shortcode on another page if desired.

== Frequently Asked Questions ==

= Does this version issue discount coupons? =

Yes. The friend receives a unique coupon after Ultimate Member approves their account. The referrer receives a separate coupon when the friend's order reaches the selected status, Processing by default. The email subjects and messages can be customized in HPR Referrals > Settings. A canceled or refunded order expires an unused referrer coupon. If the coupon was already used, it is expired but the previously applied discount is not reversed from another order.

= Is WooCommerce required? =

The sharing shortcode works without WooCommerce. Coupon creation, qualifying order tracking, product selection, and automatic product-page placement require WooCommerce.
