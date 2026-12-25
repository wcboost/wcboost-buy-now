<?php
/**
 * Change test site state. Args: <wp dir> <port> <command> [value]
 *
 * Commands:
 *   checkout-mode classic|blocks   Switch the cart & checkout pages between shortcodes and blocks.
 *   reset-customer                 Empty the cart and sessions of the "customer" account.
 *   product-meta "<id> <key> [v]"  Print a product meta value, after setting it when a value is given.
 *   product-meta-delete "<id> <key>"  Delete a product meta value.
 *   product-category "<id> <name>"  Add a product to a category, created when missing. Prints the category ID.
 *   product-category-delete <category id>  Delete a product category.
 *   excluded-categories "[id] [id]"  Set the "Excluded categories" setting. No value: back to the default.
 *   block-template on|off          Add the Buy Now Button block to the single product template (or remove the override).
 *   block-template new-form        Single product template with the newer Add to Cart + Options block instead of the classic form.
 *   block-template new-form-block  Same, with the Buy Now Button block under it.
 *   block-page <content>           Create a page with the given block content, prints its ID.
 *   buy-now-url "<id> [qty]"       Print Helper::get_buy_now_url() for a product or variation.
 *   order-meta <order id>          Print the _wcboost_buy_now meta of an order (empty if not set).
 *   order-storage hpos|legacy      Switch the order storage (orders aren't synced, each storage keeps its own).
 *   <option_name> <value>          Update an option.
 */
require __DIR__ . '/bootstrap.php';

$command = $argv[3];
$value   = isset( $argv[4] ) ? $argv[4] : '';

if ( 'checkout-mode' === $command ) {
	if ( 'blocks' === $value ) {
		$checkout = new ReflectionMethod( 'WC_Install', 'get_checkout_block_content' );
		$cart     = new ReflectionMethod( 'WC_Install', 'get_cart_block_content' );
		$checkout->setAccessible( true );
		$cart->setAccessible( true );
		$checkout_content = $checkout->invoke( null );
		$cart_content     = $cart->invoke( null );
	} else {
		$checkout_content = '<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->';
		$cart_content     = '<!-- wp:shortcode -->[woocommerce_cart]<!-- /wp:shortcode -->';
	}

	wp_update_post( array( 'ID' => wc_get_page_id( 'checkout' ), 'post_content' => $checkout_content ) );
	wp_update_post( array( 'ID' => wc_get_page_id( 'cart' ), 'post_content' => $cart_content ) );
	exit( 0 );
}

if ( 'reset-customer' === $command ) {
	global $wpdb;
	$user = get_user_by( 'login', 'customer' );
	delete_user_meta( $user->ID, '_woocommerce_persistent_cart_' . get_current_blog_id() );
	delete_user_meta( $user->ID, '_woocommerce_load_saved_cart_after_login' );
	delete_user_meta( $user->ID, '_wcboost_buy_now_state_' . get_current_blog_id() );
	$wpdb->delete( $wpdb->prefix . 'woocommerce_sessions', array( 'session_key' => (string) $user->ID ) );
	exit( 0 );
}

if ( 'product-meta' === $command || 'product-meta-delete' === $command ) {
	$args    = explode( ' ', $value, 3 );
	$product = wc_get_product( absint( $args[0] ) );
	if ( 'product-meta-delete' === $command ) {
		$product->delete_meta_data( $args[1] );
		$product->save();
	} elseif ( isset( $args[2] ) ) {
		$product->update_meta_data( $args[1], $args[2] );
		$product->save();
	}
	echo (string) wc_get_product( absint( $args[0] ) )->get_meta( $args[1] );
	exit( 0 );
}

if ( 'product-category' === $command ) {
	$args     = explode( ' ', $value, 2 );
	$category = term_exists( $args[1], 'product_cat' );
	$category = $category ? $category : wp_insert_term( $args[1], 'product_cat' );
	$product  = wc_get_product( absint( $args[0] ) );
	$product->set_category_ids( array_merge( $product->get_category_ids(), array( (int) $category['term_id'] ) ) );
	$product->save();
	echo (int) $category['term_id'];
	exit( 0 );
}

if ( 'product-category-delete' === $command ) {
	wp_delete_term( absint( $value ), 'product_cat' );
	exit( 0 );
}

if ( 'excluded-categories' === $command ) {
	if ( '' === $value ) {
		delete_option( 'wcboost_buy_now_excluded_categories' );
	} else {
		// Strings, like the settings screen saves them.
		update_option( 'wcboost_buy_now_excluded_categories', explode( ' ', $value ) );
	}
	exit( 0 );
}

if ( 'block-template' === $command ) {
	$existing = get_posts( array( 'post_type' => 'wp_template', 'name' => 'single-product', 'post_status' => 'any', 'numberposts' => -1 ) );
	foreach ( $existing as $template ) {
		wp_delete_post( $template->ID, true );
	}

	if ( 'off' !== $value ) {
		$form    = in_array( $value, array( 'new-form', 'new-form-block' ), true ) ? '<!-- wp:woocommerce/add-to-cart-with-options /-->' : '<!-- wp:woocommerce/add-to-cart-form /-->';
		$block   = in_array( $value, array( 'on', 'new-form-block' ), true ) ? "\n" . '<!-- wp:wcboost/buy-now-button {"isFullWidth":true} /-->' : '';
		$content = file_get_contents( WP_PLUGIN_DIR . '/woocommerce/templates/templates/blockified/single-product.html' );
		$content = str_replace( '<!-- wp:woocommerce/add-to-cart-form /-->', $form . $block, $content );
		$post_id = wp_insert_post(
			array(
				'post_type'    => 'wp_template',
				'post_name'    => 'single-product',
				'post_title'   => 'Single Product',
				'post_status'  => 'publish',
				'post_content' => $content,
			)
		);
		wp_set_post_terms( $post_id, get_stylesheet(), 'wp_theme' );
	}
	exit( 0 );
}

if ( 'buy-now-url' === $command ) {
	$args = explode( ' ', $value );
	echo \WCBoost\BuyNow\Helper::get_buy_now_url( wc_get_product( absint( $args[0] ) ), isset( $args[1] ) ? absint( $args[1] ) : 1 );
	exit( 0 );
}

if ( 'block-page' === $command ) {
	echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Block page', 'post_content' => $value ) );
	exit( 0 );
}

if ( 'order-storage' === $command ) {
	add_filter( 'wc_allow_changing_orders_storage_while_sync_is_pending', '__return_true' );
	update_option( 'woocommerce_custom_orders_table_enabled', 'hpos' === $value ? 'yes' : 'no' );
	exit( 0 );
}

if ( 'order-meta' === $command ) {
	$order = wc_get_order( absint( $value ) );
	echo $order ? $order->get_meta( '_wcboost_buy_now' ) : '';
	exit( 0 );
}

update_option( $command, $value );
