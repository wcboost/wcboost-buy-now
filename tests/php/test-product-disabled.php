<?php
/**
 * Tests for the per-product "Disable Buy Now" option.
 *
 * @package WCBoost\BuyNow\Tests
 */

use WCBoost\BuyNow\Helper;

/**
 * Disable Buy Now tests.
 */
class Test_Product_Disabled extends WP_UnitTestCase {

	/**
	 * Remove the posted field after each test.
	 */
	public function tear_down() {
		unset( $_POST[ Helper::DISABLED_META ] );
		parent::tear_down();
	}

	/**
	 * Create a saved simple product.
	 *
	 * @param bool $disabled Whether Buy Now is turned off for it.
	 * @return WC_Product_Simple
	 */
	private function create_product( $disabled = false ) {
		$product = new WC_Product_Simple();
		$product->set_regular_price( '10' );

		if ( $disabled ) {
			$product->update_meta_data( Helper::DISABLED_META, 'yes' );
		}

		$product->save();

		return $product;
	}

	/**
	 * A product with the meta is disabled and no longer supported.
	 */
	public function test_disabled_product_is_not_supported() {
		$enabled  = $this->create_product();
		$disabled = $this->create_product( true );

		$this->assertFalse( Helper::is_product_disabled( $enabled ) );
		$this->assertTrue( Helper::is_product_supported( $enabled ) );

		$this->assertTrue( Helper::is_product_disabled( $disabled ) );
		$this->assertFalse( Helper::is_product_supported( $disabled ) );
	}

	/**
	 * Variations follow their parent product.
	 */
	public function test_variation_follows_parent() {
		$parent = new WC_Product_Variable();
		$parent->update_meta_data( Helper::DISABLED_META, 'yes' );
		$parent->save();

		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->save();

		$this->assertTrue( Helper::is_product_disabled( wc_get_product( $variation->get_id() ) ) );
		$this->assertFalse( Helper::is_product_supported( wc_get_product( $variation->get_id() ) ) );
	}

	/**
	 * The result can be filtered, and anything that is not a product is not disabled.
	 */
	public function test_filter_and_non_product() {
		$product = $this->create_product( true );

		add_filter( 'wcboost_buy_now_is_product_disabled', '__return_false' );
		$this->assertFalse( Helper::is_product_disabled( $product ) );
		$this->assertTrue( Helper::is_product_supported( $product ) );
		remove_filter( 'wcboost_buy_now_is_product_disabled', '__return_false' );

		$this->assertFalse( Helper::is_product_disabled( null ) );
	}

	/**
	 * The product edit screen saves the checkbox and removes the meta when it is unchecked.
	 */
	public function test_admin_save() {
		require_once dirname( __DIR__, 2 ) . '/includes/admin/product.php';

		$admin   = new WCBoost\BuyNow\Admin\Product();
		$product = $this->create_product();

		$_POST[ Helper::DISABLED_META ] = 'yes';
		$admin->save( $product );
		$product->save();
		$this->assertSame( 'yes', wc_get_product( $product->get_id() )->get_meta( Helper::DISABLED_META ) );

		unset( $_POST[ Helper::DISABLED_META ] );
		$admin->save( $product );
		$product->save();
		$this->assertSame( '', wc_get_product( $product->get_id() )->get_meta( Helper::DISABLED_META ) );
	}

	/**
	 * The checkbox is rendered with the saved value.
	 */
	public function test_admin_field() {
		require_once dirname( __DIR__, 2 ) . '/includes/admin/product.php';
		require_once WC_ABSPATH . 'includes/admin/wc-meta-box-functions.php';

		global $product_object;
		$product_object = $this->create_product( true ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		ob_start();
		( new WCBoost\BuyNow\Admin\Product() )->disable_field();
		$html = ob_get_clean();

		$this->assertStringContainsString( 'name="' . Helper::DISABLED_META . '"', $html );
		$this->assertStringContainsString( 'checked', $html );
		$this->assertStringContainsString( 'hide_if_external', $html );

		$product_object = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}
}
