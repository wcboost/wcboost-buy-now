<?php
/**
 * Tests that the plugin loads and hooks in.
 *
 * @package WCBoost\BuyNow\Tests
 */

use WCBoost\BuyNow\Saved_Cart;

/**
 * Plugin tests.
 */
class Test_Plugin extends WP_UnitTestCase {

	/**
	 * The plugin starts once WooCommerce is loaded.
	 */
	public function test_plugin_is_initialized() {
		$plugin = wcboost_buy_now();

		$this->assertInstanceOf( 'WCBoost\BuyNow\Handler', $plugin->handler );
		$this->assertInstanceOf( 'WCBoost\BuyNow\Frontend', $plugin->frontend );
		$this->assertInstanceOf( 'WCBoost\BuyNow\Blocks', $plugin->blocks );
	}

	/**
	 * The checkout notice is hooked into the classic checkout.
	 */
	public function test_checkout_notice_is_hooked() {
		$this->assertSame( 5, has_action( 'woocommerce_before_checkout_form', array( wcboost_buy_now()->frontend, 'checkout_notice' ) ) );
	}

	/**
	 * The Buy Now Button block is registered.
	 */
	public function test_block_is_registered() {
		$this->assertTrue( WP_Block_Type_Registry::get_instance()->is_registered( 'wcboost/buy-now-button' ) );
	}

	/**
	 * Saved items merge by cart item key and add up quantities.
	 */
	public function test_merge_items() {
		$merged = Saved_Cart::merge_items(
			array(
				'a' => array( 'quantity' => 1 ),
				'b' => array( 'quantity' => 2 ),
			),
			array(
				'b' => array( 'quantity' => 3 ),
				'c' => array( 'quantity' => 1 ),
			)
		);

		$this->assertSame( 1, $merged['a']['quantity'] );
		$this->assertSame( 5, $merged['b']['quantity'] );
		$this->assertSame( 1, $merged['c']['quantity'] );
	}
}
