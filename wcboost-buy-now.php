<?php
/**
 * Plugin Name: WCBoost - Buy Now
 * Plugin URI: https://wcboost.com/plugin/buy-now/
 * Description: A true "Buy Now" button for WooCommerce. Customers check out a single product instantly while their existing cart is saved and restored afterwards.
 * Version: 1.0.0
 * Author: WCBoost
 * Author URI: https://wcboost.com/
 * License: GPLv3 or later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain: wcboost-buy-now
 * Domain Path: /languages/
 * Requires at least: 6.4
 * Requires PHP: 7.4
 * Requires Plugins: woocommerce
 * WC requires at least: 8.0
 * WC tested up to: 10.3
 *
 * @package WCBoost\BuyNow
 */

defined( 'ABSPATH' ) || exit;

define( 'WCBOOST_BUY_NOW_VERSION', '1.0.0' );
define( 'WCBOOST_BUY_NOW_FILE', __FILE__ );

require_once __DIR__ . '/includes/class-plugin.php';

/**
 * Get the plugin instance.
 *
 * @return \WCBoost\BuyNow\Plugin
 */
function wcboost_buy_now() {
	return \WCBoost\BuyNow\Plugin::instance();
}

add_action( 'plugins_loaded', 'wcboost_buy_now_init' );

/**
 * Initialize the plugin once all plugins are loaded.
 */
function wcboost_buy_now_init() {
	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action( 'admin_notices', 'wcboost_buy_now_missing_wc_notice' );
		return;
	}

	wcboost_buy_now()->init();
}

/**
 * Admin notice when WooCommerce is not active.
 */
function wcboost_buy_now_missing_wc_notice() {
	printf(
		'<div class="notice notice-error"><p>%s</p></div>',
		esc_html__( 'WCBoost - Buy Now requires WooCommerce to be installed and active.', 'wcboost-buy-now' )
	);
}

// Declare compatibility with WooCommerce features.
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);
