<?php
/**
 * Main plugin class.
 *
 * @package WCBoost\BuyNow
 */

namespace WCBoost\BuyNow;

defined( 'ABSPATH' ) || exit;

/**
 * Plugin bootstrap.
 */
final class Plugin {

	/**
	 * Plugin instance.
	 *
	 * @var Plugin
	 */
	private static $instance = null;

	/**
	 * Buy Now flow handler.
	 *
	 * @var Handler
	 */
	public $handler;

	/**
	 * Frontend output handler.
	 *
	 * @var Frontend
	 */
	public $frontend;

	/**
	 * Blocks.
	 *
	 * @var Blocks
	 */
	public $blocks;

	/**
	 * Shortcode.
	 *
	 * @var Shortcode
	 */
	public $shortcode;

	/**
	 * Get the instance.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Load files and start the plugin.
	 */
	public function init() {
		$this->includes();

		add_action( 'init', array( $this, 'load_textdomain' ) );

		$this->handler   = new Handler( new Saved_Cart() );
		$this->frontend  = new Frontend();
		$this->blocks    = new Blocks();
		$this->shortcode = new Shortcode();

		if ( is_admin() ) {
			new Admin\Settings();
			new Admin\Product();
			new Admin\Orders();

			add_filter( 'plugin_action_links_' . plugin_basename( WCBOOST_BUY_NOW_FILE ), array( $this, 'action_links' ) );
		}
	}

	/**
	 * Load translations.
	 */
	public function load_textdomain() {
		load_plugin_textdomain( 'wcboost-buy-now', false, dirname( plugin_basename( WCBOOST_BUY_NOW_FILE ) ) . '/languages/' );
	}

	/**
	 * Include required files.
	 */
	private function includes() {
		require_once __DIR__ . '/helper.php';
		require_once __DIR__ . '/saved-cart.php';
		require_once __DIR__ . '/handler.php';
		require_once __DIR__ . '/frontend.php';
		require_once __DIR__ . '/button.php';
		require_once __DIR__ . '/blocks.php';
		require_once __DIR__ . '/shortcode.php';

		if ( is_admin() ) {
			require_once __DIR__ . '/admin/settings.php';
			require_once __DIR__ . '/admin/product.php';
			require_once __DIR__ . '/admin/orders.php';
		}
	}

	/**
	 * Add a Settings link on the Plugins screen.
	 *
	 * @param array $links Action links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=wc-settings&tab=products&section=wcboost_buy_now' ) ),
				esc_html__( 'Settings', 'wcboost-buy-now' )
			)
		);

		return $links;
	}

	/**
	 * Plugin URL helper.
	 *
	 * @param string $path Relative path.
	 * @return string
	 */
	public function plugin_url( $path = '' ) {
		return plugins_url( $path, WCBOOST_BUY_NOW_FILE );
	}
}
