<?php
/**
 * Change test site state. Args: <wp dir> <port> <command> [value]
 *
 * Commands:
 *   checkout-mode classic|blocks   Switch the cart & checkout pages between shortcodes and blocks.
 *   reset-customer                 Empty the cart and sessions of the "customer" account.
 *   block-template on|off          Add the Buy Now Button block to the single product template (or remove the override).
 *   block-template new-form        Single product template with the newer Add to Cart + Options block instead of the classic form.
 *   block-template new-form-block  Same, with the Buy Now Button block under it.
 *   block-page <content>           Create a page with the given block content, prints its ID.
 *   product-meta "<id> <key> [v]"  Set a product meta value, or delete it when no value is given.
 *   product-meta-get "<id> <key>"  Print a product meta value.
 *   post-content "<id> <content>"  Replace the content of a post (e.g. a product description).
 *   order-meta-get "<id> <key>"    Print an order meta value.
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

if ( 'block-page' === $command ) {
	echo wp_insert_post( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Block page', 'post_content' => $value ) );
	exit( 0 );
}

if ( 'product-meta' === $command || 'product-meta-get' === $command ) {
	$args    = explode( ' ', $value, 3 );
	$product = wc_get_product( (int) $args[0] );
	if ( 'product-meta' === $command ) {
		if ( isset( $args[2] ) ) {
			$product->update_meta_data( $args[1], $args[2] );
		} else {
			$product->delete_meta_data( $args[1] );
		}
		$product->save();
	}
	echo (string) wc_get_product( (int) $args[0] )->get_meta( $args[1] );
	exit( 0 );
}

if ( 'post-content' === $command ) {
	$args = explode( ' ', $value, 2 );
	wp_update_post( array( 'ID' => (int) $args[0], 'post_content' => isset( $args[1] ) ? $args[1] : '' ) );
	exit( 0 );
}

if ( 'order-storage' === $command ) {
	add_filter( 'wc_allow_changing_orders_storage_while_sync_is_pending', '__return_true' );
	update_option( 'woocommerce_custom_orders_table_enabled', 'hpos' === $value ? 'yes' : 'no' );
	exit( 0 );
}

if ( 'order-meta-get' === $command ) {
	$args  = explode( ' ', $value, 2 );
	$order = wc_get_order( (int) $args[0] );
	echo $order ? (string) $order->get_meta( $args[1] ) : 'no-order';
	exit( 0 );
}

update_option( $command, $value );
