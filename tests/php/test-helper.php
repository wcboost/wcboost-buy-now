<?php
/**
 * Tests for the Helper class.
 *
 * @package WCBoost\BuyNow\Tests
 */

use WCBoost\BuyNow\Helper;

/**
 * Helper tests.
 */
class Test_Helper extends WP_UnitTestCase {

	/**
	 * Options fall back to the defaults.
	 */
	public function test_get_option_returns_default() {
		$this->assertSame( 'yes', Helper::get_option( 'single_enable' ) );
		$this->assertSame( Helper::ABANDON_RESTORE, Helper::get_option( 'abandon_action' ) );
	}

	/**
	 * A saved option wins over the default.
	 */
	public function test_get_option_returns_saved_value() {
		update_option( 'wcboost_buy_now_abandon_action', Helper::ABANDON_MERGE );

		$this->assertSame( Helper::ABANDON_MERGE, Helper::get_option( 'abandon_action' ) );
	}

	/**
	 * An empty button text falls back to the default text.
	 */
	public function test_empty_button_text_uses_default() {
		update_option( 'wcboost_buy_now_button_text', '' );

		$this->assertSame( 'Buy now', Helper::get_button_text() );
	}

	/**
	 * External products have no Buy Now button.
	 */
	public function test_product_support() {
		$simple   = new WC_Product_Simple();
		$external = new WC_Product_External();

		$this->assertTrue( Helper::is_product_supported( $simple ) );
		$this->assertFalse( Helper::is_product_supported( $external ) );
		$this->assertFalse( Helper::is_product_supported( null ) );
	}
}
