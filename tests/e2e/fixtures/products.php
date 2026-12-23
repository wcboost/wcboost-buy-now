<?php
/**
 * Store settings, products and a customer account. Args: <wp dir> <port> <ids.json path>
 */
require __DIR__ . '/bootstrap.php';

update_option( 'woocommerce_coming_soon', 'no' );
update_option( 'woocommerce_store_address', '1 Main St' );
update_option( 'woocommerce_default_country', 'US:CA' );
update_option( 'woocommerce_cod_settings', array( 'enabled' => 'yes', 'title' => 'Cash on delivery' ) );

/**
 * Create a simple product.
 */
function e2e_simple( $name, $price, $props = array() ) {
	$product = new WC_Product_Simple();
	$product->set_name( $name );
	$product->set_regular_price( $price );
	$product->set_props( $props );
	return $product->save();
}

$ids = array(
	'a' => e2e_simple( 'Alpha', 10 ),
	'b' => e2e_simple( 'Bravo', 20 ),
	'c' => e2e_simple( 'Charlie', 30, array( 'sold_individually' => true ) ),
);

$attribute = new WC_Product_Attribute();
$attribute->set_name( 'Size' );
$attribute->set_options( array( 'S', 'L' ) );
$attribute->set_visible( true );
$attribute->set_variation( true );

$variable = new WC_Product_Variable();
$variable->set_name( 'Shirt' );
$variable->set_attributes( array( $attribute ) );
$ids['v'] = $variable->save();

foreach ( array( 'S' => 15, 'L' => 17 ) as $size => $price ) {
	$variation = new WC_Product_Variation();
	$variation->set_parent_id( $ids['v'] );
	$variation->set_attributes( array( 'size' => $size ) );
	$variation->set_regular_price( $price );
	$ids[ 'v' . strtolower( $size ) ] = $variation->save();
}

// A variation with "Any Color" and a fixed size.
$color = new WC_Product_Attribute();
$color->set_name( 'Color' );
$color->set_options( array( 'Red', 'Blue' ) );
$color->set_visible( true );
$color->set_variation( true );

$cap = new WC_Product_Variable();
$cap->set_name( 'Cap' );
$cap->set_attributes( array( $attribute, $color ) );
$ids['cap'] = $cap->save();

$variation = new WC_Product_Variation();
$variation->set_parent_id( $ids['cap'] );
$variation->set_attributes( array( 'size' => 'L', 'color' => '' ) );
$variation->set_regular_price( 12 );
$ids['capany'] = $variation->save();

$grouped = new WC_Product_Grouped();
$grouped->set_name( 'Group' );
$grouped->set_children( array( $ids['a'], $ids['b'] ) );
$ids['g'] = $grouped->save();

$external = new WC_Product_External();
$external->set_name( 'External' );
$external->set_product_url( 'https://example.com' );
$external->set_regular_price( 9 );
$ids['e'] = $external->save();

wp_insert_user( array( 'user_login' => 'customer', 'user_pass' => 'password', 'user_email' => 'customer@example.com', 'role' => 'customer' ) );

$ids['checkout'] = wc_get_page_id( 'checkout' );
$ids['cart']     = wc_get_page_id( 'cart' );

file_put_contents( $argv[3], wp_json_encode( $ids ) );
echo "Fixtures created.\n";
