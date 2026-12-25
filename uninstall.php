<?php
/**
 * Uninstall WCBoost - Buy Now.
 *
 * @package WCBoost\BuyNow
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$wcboost_buy_now_options = array(
	'wcboost_buy_now_single_enable',
	'wcboost_buy_now_button_mode',
	'wcboost_buy_now_button_position',
	'wcboost_buy_now_button_text',
	'wcboost_buy_now_loop_enable',
	'wcboost_buy_now_excluded_categories',
	'wcboost_buy_now_abandon_action',
	'wcboost_buy_now_checkout_notice',
	'wcboost_buy_now_restore_notice',
);

foreach ( $wcboost_buy_now_options as $wcboost_buy_now_option ) {
	delete_option( $wcboost_buy_now_option );
}

// Per-product "Disable Buy Now" option.
delete_post_meta_by_key( '_wcboost_buy_now_disabled' );

// Saved cart backups of logged-in customers.
global $wpdb;
$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '\_wcboost\_buy\_now\_state\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
