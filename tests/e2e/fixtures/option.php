<?php
/**
 * Change test site state. Args: <wp dir> <port> <command> [value]
 *
 * Commands:
 *   checkout-mode classic|blocks   Switch the cart & checkout pages between shortcodes and blocks.
 *   reset-customer                 Empty the cart and sessions of the "customer" account.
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

update_option( $command, $value );
