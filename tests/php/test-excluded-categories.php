<?php
/**
 * Tests for the "Excluded categories" setting.
 *
 * @package WCBoost\BuyNow\Tests
 */

use WCBoost\BuyNow\Helper;

/**
 * Excluded categories tests.
 */
class Test_Excluded_Categories extends WP_UnitTestCase {

	/**
	 * Create a product category.
	 *
	 * @param int $parent_id Parent category ID.
	 * @return int
	 */
	private function create_category( $parent_id = 0 ) {
		return self::factory()->term->create(
			array(
				'taxonomy' => 'product_cat',
				'parent'   => $parent_id,
			)
		);
	}

	/**
	 * Create a saved product in the given categories.
	 *
	 * @param int[]      $category_ids Category IDs.
	 * @param WC_Product $product      Optional. Product object, a simple product by default.
	 * @return WC_Product
	 */
	private function create_product( $category_ids, $product = null ) {
		$product = $product ? $product : new WC_Product_Simple();
		$product->set_category_ids( $category_ids );
		$product->save();

		return wc_get_product( $product->get_id() );
	}

	/**
	 * No category is excluded by default.
	 */
	public function test_default_excludes_nothing() {
		$this->assertSame( array(), Helper::get_option( 'excluded_categories' ) );
		$this->assertTrue( Helper::is_product_supported( $this->create_product( array( $this->create_category() ) ) ) );
	}

	/**
	 * Products in an excluded category or its subcategories have no Buy Now. Others keep it.
	 */
	public function test_excluded_category() {
		$parent   = $this->create_category();
		$excluded = $this->create_category( $parent );
		$child    = $this->create_category( $excluded );
		$other    = $this->create_category();

		// The settings screen saves the IDs as strings.
		update_option( 'wcboost_buy_now_excluded_categories', array( (string) $excluded ) );

		$this->assertFalse( Helper::is_product_supported( $this->create_product( array( $excluded ) ) ) );
		$this->assertFalse( Helper::is_product_supported( $this->create_product( array( $child ) ) ) );
		$this->assertFalse( Helper::is_product_supported( $this->create_product( array( $other, $excluded ) ) ) );
		$this->assertTrue( Helper::is_product_supported( $this->create_product( array( $other ) ) ) );
		$this->assertTrue( Helper::is_product_supported( $this->create_product( array( $parent ) ) ) );
	}

	/**
	 * Variations use the categories of their parent product.
	 */
	public function test_variation_follows_parent() {
		$excluded  = $this->create_category();
		$parent    = $this->create_product( array( $excluded ), new WC_Product_Variable() );
		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->save();
		$variation = wc_get_product( $variation->get_id() );

		$this->assertTrue( Helper::is_product_supported( $variation ) );

		update_option( 'wcboost_buy_now_excluded_categories', array( $excluded ) );
		$this->assertFalse( Helper::is_product_supported( $variation ) );
	}

	/**
	 * The filter can turn Buy Now back on, and an empty saved value excludes nothing.
	 */
	public function test_filter_and_empty_value() {
		$excluded = $this->create_category();
		$product  = $this->create_product( array( $excluded ) );

		update_option( 'wcboost_buy_now_excluded_categories', array( $excluded ) );
		$this->assertTrue( Helper::is_product_disabled( $product ) );

		add_filter( 'wcboost_buy_now_is_product_disabled', '__return_false' );
		$this->assertFalse( Helper::is_product_disabled( $product ) );
		remove_filter( 'wcboost_buy_now_is_product_disabled', '__return_false' );

		update_option( 'wcboost_buy_now_excluded_categories', '' );
		$this->assertFalse( Helper::is_product_disabled( $product ) );
	}

	/**
	 * The setting lists every product category, also the empty ones.
	 */
	public function test_settings_field() {
		require_once dirname( __DIR__, 2 ) . '/includes/admin/settings.php';

		$category = $this->create_category();
		$settings = ( new WCBoost\BuyNow\Admin\Settings() )->get_settings( array(), 'wcboost_buy_now' );
		$fields   = wp_list_filter( $settings, array( 'id' => 'wcboost_buy_now_excluded_categories' ) );
		$field    = reset( $fields );

		$this->assertSame( 'multiselect', $field['type'] );
		$this->assertSame( array(), $field['default'] );
		$this->assertArrayHasKey( $category, $field['options'] );
	}
}
