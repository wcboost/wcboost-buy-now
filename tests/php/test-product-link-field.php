<?php
/**
 * Tests for the Buy Now link field in a variation's panel.
 *
 * @package WCBoost\BuyNow
 */

use WCBoost\BuyNow\Admin\Product;

require_once dirname( __DIR__, 2 ) . '/includes/admin/product.php';

/**
 * Buy Now link field tests.
 */
class Test_Product_Link_Field extends WP_UnitTestCase {

	/**
	 * Field HTML of a variation.
	 *
	 * @param array $values Attribute values of the variation, '' for "Any".
	 * @return string
	 */
	private function render_field( $values ) {
		$attributes = array();

		foreach ( array( 'Size', 'Frame Color' ) as $name ) {
			$attribute = new WC_Product_Attribute();
			$attribute->set_name( $name );
			$attribute->set_options( array( 'A', 'B' ) );
			$attribute->set_variation( true );
			$attributes[] = $attribute;
		}

		$parent = new WC_Product_Variable();
		$parent->set_name( 'Cap' );
		$parent->set_attributes( $attributes );
		$parent->save();

		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '10' );
		$variation->set_attributes( $values );
		$variation->save();

		ob_start();
		( new Product() )->variation_link_field( 0, array(), get_post( $variation->get_id() ) );

		return ob_get_clean();
	}

	/**
	 * A variation that sets every attribute has the link and no hint.
	 */
	public function test_no_hint_without_any_attribute() {
		$html = $this->render_field(
			array(
				'size'        => 'A',
				'frame-color' => 'B',
			)
		);

		$this->assertStringContainsString( 'wcboost-buy-now-link__url', $html );
		$this->assertStringNotContainsString( 'wcboost-buy-now-link__hint', $html );
	}

	/**
	 * Only the "Any …" attributes are named in the hint.
	 */
	public function test_hint_names_any_attributes() {
		$html = $this->render_field(
			array(
				'size'        => 'A',
				'frame-color' => '',
			)
		);

		$this->assertStringContainsString( 'wcboost-buy-now-link__url', $html );
		$this->assertStringContainsString( 'Customers choose these on the product page: Frame Color.', $html );

		$html = $this->render_field(
			array(
				'size'        => '',
				'frame-color' => '',
			)
		);

		$this->assertStringContainsString( 'Size and Frame Color.', $html );
	}
}
