<?php
/**
 * Plugin Name: HPR Refer a Friend
 * Description: Personal referral links and click tracking with configurable sharing copy and WooCommerce product placement.
 * Version: 0.5.2
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Author: Mikhail Kyrychenko
 * Author Email: mikhail.kyrychenko@gmail.com
 * Text Domain: hpr-referral
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'HPR_REFERRAL_VERSION', '0.5.2' );
define( 'HPR_REFERRAL_PATH', plugin_dir_path( __FILE__ ) );
define( 'HPR_REFERRAL_URL', plugin_dir_url( __FILE__ ) );

require_once HPR_REFERRAL_PATH . 'includes/class-hpr-referral.php';
require_once HPR_REFERRAL_PATH . 'includes/class-hpr-referral-admin.php';

register_activation_hook( __FILE__, array( 'HPR_Referral', 'install' ) );
add_action( 'plugins_loaded', array( 'HPR_Referral', 'init' ) );
