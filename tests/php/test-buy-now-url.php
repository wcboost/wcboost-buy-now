<?php
/**
 * Tests for Helper::get_buy_now_url().
 *
 * @package WCBoost\BuyNow\Tests
 */

use WCBoost\BuyNow\Helper;

/**
 * Buy Now URL tests.
 */
class Test_Buy_Now_Url extends WP_UnitTestCase {

	/**
	 * Read the query arguments of a URL.
	 *
	 * @param string $url URL.
	 * @return array
	 */
	private function query_args( $url ) {
		$args = array();
		wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );

		return $args;
	}

	/**
	 * Create a variable product with a color attribute (Red, Blue) and a size attribute.
	 *
	 * @param string $size Size of the variation, or '' for "Any size".
	 * @return WC_Product_Variation
	 */
	private function create_variation( $size ) {
		$color = new WC_Product_Attribute();
		$color->set_name( 'Color' );
		$color->set_options( array( 'Dark red', 'Blue' ) );
		$color->set_visible( true );
		$color->set_variation( true );

		$size_attribute = new WC_Product_Attribute();
		$size_attribute->set_name( 'Size' );
		$size_attribute->set_options( array( 'S', 'M' ) );
		$size_attribute->set_visible( true );
		$size_attribute->set_variation( true );

		$parent = new WC_Product_Variable();
		$parent->set_name( 'Shirt' );
		$parent->set_attributes( array( $color, $size_attribute ) );
		$parent->save();

		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '10' );
		$variation->set_attributes(
			array(
				'color' => 'Dark red',
				'size'  => $size,
			)
		);
		$variation->save();

		return wc_get_product( $variation->get_id() );
	}

	/**
	 * A simple product links to its own page with its ID.
	 */
	public function test_simple_product() {
		$product = new WC_Product_Simple();
		$product->set_regular_price( '10' );
		$product->save();

		$url  = Helper::get_buy_now_url( $product );
		$args = $this->query_args( $url );

		$this->assertSame( (string) $product->get_id(), $args['wcboost-buy-now'] );
		$this->assertArrayNotHasKey( 'quantity', $args );
		$this->assertStringStartsWith( strtok( $product->get_permalink(), '?' ), $url );
	}

	/**
	 * A quantity above 1 is added to the link.
	 */
	public function test_quantity() {
		$product = new WC_Product_Simple();
		$product->save();

		$this->assertSame( '3', $this->query_args( Helper::get_buy_now_url( $product, 3 ) )['quantity'] );
		$this->assertArrayNotHasKey( 'quantity', $this->query_args( Helper::get_buy_now_url( $product, 0 ) ) );
	}

	/**
	 * A variation links to its parent with the variation ID and its attributes.
	 */
	public function test_variation() {
		$variation = $this->create_variation( 'M' );
		$args      = $this->query_args( Helper::get_buy_now_url( $variation, 2 ) );

		$this->assertSame( (string) $variation->get_parent_id(), $args['wcboost-buy-now'] );
		$this->assertSame( (string) $variation->get_id(), $args['variation_id'] );
		$this->assertSame( 'Dark red', $args['attribute_color'] );
		$this->assertSame( 'M', $args['attribute_size'] );
		$this->assertSame( '2', $args['quantity'] );
	}

	/**
	 * An "Any …" attribute is left out of the link.
	 */
	public function test_variation_with_any_attribute() {
		$args = $this->query_args( Helper::get_buy_now_url( $this->create_variation( '' ) ) );

		$this->assertSame( 'Dark red', $args['attribute_color'] );
		$this->assertArrayNotHasKey( 'attribute_size', $args );
	}

	/**
	 * Anything that is not a product gives an empty link.
	 */
	public function test_not_a_product() {
		$this->assertSame( '', Helper::get_buy_now_url( null ) );
	}

	/**
	 * The link can be filtered.
	 */
	public function test_filter() {
		$product = new WC_Product_Simple();
		$product->save();

		add_filter(
			'wcboost_buy_now_url',
			function () {
				return 'https://example.com/buy';
			}
		);

		$this->assertSame( 'https://example.com/buy', Helper::get_buy_now_url( $product ) );
	}
}
