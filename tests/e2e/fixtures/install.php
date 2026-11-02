<?php
/**
 * Install WordPress, WooCommerce and the plugin. Args: <wp dir> <port>
 */
define( 'WP_INSTALLING', true );
require __DIR__ . '/bootstrap.php';
require_once ABSPATH . 'wp-admin/includes/upgrade.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

wp_install( 'E2E Shop', 'admin', 'admin@example.com', true, '', 'password' );

foreach ( array( 'woocommerce/woocommerce.php', 'wcboost-buy-now/wcboost-buy-now.php' ) as $plugin ) {
	$result = activate_plugin( $plugin );
	if ( is_wp_error( $result ) ) {
		fwrite( STDERR, $result->get_error_message() . "\n" );
		exit( 1 );
	}
}

WC_Install::install();
WC_Install::create_pages();

echo "Installed.\n";
