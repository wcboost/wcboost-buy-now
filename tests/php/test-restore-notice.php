<?php
/**
 * Tests for the "Your saved items are back" notice.
 *
 * @package WCBoost\BuyNow\Tests
 */

use WCBoost\BuyNow\Saved_Cart;

/**
 * Restore notice tests.
 */
class Test_Restore_Notice extends WP_UnitTestCase {

	/**
	 * Start a cart and session for each test.
	 */
	public function set_up() {
		parent::set_up();

		WC()->frontend_includes();
		WC()->initialize_session();
		WC()->initialize_cart();
		WC()->cart->empty_cart();
		wc_clear_notices();
	}

	/**
	 * Clean up.
	 */
	public function tear_down() {
		wc_clear_notices();
		WC()->cart->empty_cart();
		wcboost_buy_now()->handler->saved_cart()->clear();
		parent::tear_down();
	}

	/**
	 * Create a purchasable simple product.
	 *
	 * @return WC_Product_Simple
	 */
	private function create_product() {
		$product = new WC_Product_Simple();
		$product->set_regular_price( '10' );
		$product->save();

		return $product;
	}

	/**
	 * Put two saved items aside, add a Buy Now product and finish.
	 *
	 * @param string $reason Either "completed" or "abandoned".
	 * @param bool   $notice Whether resolve() may add the notice.
	 */
	private function buy_now_and_resolve( $reason = 'completed', $notice = true ) {
		WC()->cart->add_to_cart( $this->create_product()->get_id(), 2 );

		$handler = wcboost_buy_now()->handler;
		$handler->saved_cart()->start();

		WC()->cart->add_to_cart( $this->create_product()->get_id(), 1 );

		$handler->resolve( $reason, $notice );
	}

	/**
	 * Only saved items that are back in the cart are counted.
	 */
	public function test_count_restored_items() {
		$saved = array(
			'a' => array( 'quantity' => 2 ),
			'b' => array( 'quantity' => 1 ),
			'c' => array( 'quantity' => 3 ),
		);
		$cart  = array(
			'a'       => array( 'quantity' => 2 ),
			'c'       => array( 'quantity' => 1 ),
			'buy-now' => array( 'quantity' => 5 ),
		);

		$this->assertSame( 3, Saved_Cart::count_restored_items( $saved, $cart ) );
		$this->assertSame( 0, Saved_Cart::count_restored_items( array(), $cart ) );
	}

	/**
	 * The notice is added with the number of saved items and a cart link.
	 */
	public function test_notice_after_restore() {
		$this->buy_now_and_resolve();

		$notices = wc_get_notices( 'notice' );

		$this->assertCount( 1, $notices );
		$this->assertStringContainsString( 'Your 2 saved items are back in your cart.', $notices[0]['notice'] );
		$this->assertStringContainsString( wc_get_cart_url(), $notices[0]['notice'] );
	}

	/**
	 * No notice when the option is off, when resolve() is told not to, or when nothing was saved.
	 */
	public function test_no_notice() {
		update_option( 'wcboost_buy_now_restore_notice', 'no' );
		$this->buy_now_and_resolve();
		$this->assertCount( 0, wc_get_notices( 'notice' ) );
		delete_option( 'wcboost_buy_now_restore_notice' );

		$this->buy_now_and_resolve( 'abandoned', false );
		$this->assertCount( 0, wc_get_notices( 'notice' ) );

		WC()->cart->empty_cart();
		$handler = wcboost_buy_now()->handler;
		$handler->saved_cart()->start();
		WC()->cart->add_to_cart( $this->create_product()->get_id(), 1 );
		$handler->resolve( 'completed' );
		$this->assertCount( 0, wc_get_notices( 'notice' ) );
	}

	/**
	 * The filter can change or skip the message.
	 */
	public function test_filter() {
		$args = array();

		add_filter(
			'wcboost_buy_now_restore_notice',
			function ( $message, $count, $reason ) use ( &$args ) {
				$args = array( $count, $reason );
				return '';
			},
			10,
			3
		);

		$this->buy_now_and_resolve( 'abandoned' );

		$this->assertSame( array( 2, 'abandoned' ), $args );
		$this->assertCount( 0, wc_get_notices( 'notice' ) );
	}
}
