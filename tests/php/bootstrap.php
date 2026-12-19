<?php
/**
 * PHPUnit bootstrap: loads the WordPress test library (wp-phpunit), WooCommerce and this plugin.
 *
 * Environment variables:
 * - WP_CORE_DIR: WordPress copy, with WooCommerce in wp-content/plugins/woocommerce.
 * - WP_DB_NAME, WP_DB_USER, WP_DB_PASSWORD, WP_DB_HOST: test database.
 *
 * Run it with tests/bin/phpunit-docker.sh.
 *
 * @package WCBoost\BuyNow\Tests
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals, WordPress.Security.EscapeOutput.OutputNotEscaped

$wcboost_root = dirname( __DIR__, 2 );

require_once $wcboost_root . '/vendor/autoload.php';

putenv( 'WP_PHPUNIT__TESTS_CONFIG=' . __DIR__ . '/wp-tests-config.php' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_putenv

$wcboost_tests_dir = getenv( 'WP_PHPUNIT__DIR' );

if ( ! $wcboost_tests_dir || ! file_exists( $wcboost_tests_dir . '/includes/functions.php' ) ) {
	echo 'Could not find the WordPress test library. Run "composer install" first.' . PHP_EOL;
	exit( 1 );
}

require_once $wcboost_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	function () use ( $wcboost_root ) {
		$wc_file = rtrim( getenv( 'WP_CORE_DIR' ) ? getenv( 'WP_CORE_DIR' ) : '/tmp/wordpress', '/\\' ) . '/wp-content/plugins/woocommerce/woocommerce.php';

		if ( ! file_exists( $wc_file ) ) {
			echo 'WooCommerce not found at ' . $wc_file . PHP_EOL;
			exit( 1 );
		}

		require_once $wc_file;
		require_once $wcboost_root . '/wcboost-buy-now.php';
	}
);

tests_add_filter(
	'setup_theme',
	function () {
		// Create the WooCommerce tables, roles and pages in the test database.
		WC_Install::install();

		// Reload capabilities after WooCommerce added its roles.
		$GLOBALS['wp_roles'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		wp_roles();

		echo 'WordPress ' . get_bloginfo( 'version' ) . ', WooCommerce ' . WC()->version . ', PHP ' . PHP_VERSION . PHP_EOL;
	}
);

require $wcboost_tests_dir . '/includes/bootstrap.php';
