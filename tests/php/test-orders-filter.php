<?php
/**
 * Tests for the "Buy Now orders" filter on the Orders screen.
 *
 * @package WCBoost\BuyNow\Tests
 */

use WCBoost\BuyNow\Handler;
use WCBoost\BuyNow\Admin\Orders;

/**
 * Orders filter tests.
 */
class Test_Orders_Filter extends WP_UnitTestCase {

	/**
	 * Orders screen handler.
	 *
	 * @var Orders
	 */
	protected $orders;

	/**
	 * Load the admin class.
	 */
	public function set_up() {
		parent::set_up();
		require_once dirname( __DIR__, 2 ) . '/includes/admin/orders.php';
		$this->orders = new Orders();
	}

	/**
	 * Clear the request after each test.
	 */
	public function tear_down() {
		unset( $_GET[ Orders::QUERY_ARG ] );
		$GLOBALS['typenow'] = ''; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		parent::tear_down();
	}

	/**
	 * Meta query clause the filter adds.
	 *
	 * @return array
	 */
	private function clause() {
		return array(
			'key'   => Handler::ORDER_META,
			'value' => 'yes',
		);
	}

	/**
	 * Without the query argument the HPOS query is unchanged.
	 */
	public function test_hpos_query_unchanged_without_filter() {
		$args = array( 'status' => 'any' );

		$this->assertSame( $args, $this->orders->filter_hpos_query( $args ) );
	}

	/**
	 * With the query argument the HPOS query gets the meta clause and keeps other clauses.
	 */
	public function test_hpos_query_filtered() {
		$_GET[ Orders::QUERY_ARG ] = 'yes';

		$other = array(
			'key'   => 'other',
			'value' => '1',
		);
		$args  = $this->orders->filter_hpos_query( array( 'meta_query' => array( $other ) ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query

		$this->assertSame( array( $other, $this->clause() ), $args['meta_query'] );
	}

	/**
	 * The legacy query is filtered only on the orders screen.
	 */
	public function test_legacy_query() {
		set_current_screen( 'edit-shop_order' );
		$_GET[ Orders::QUERY_ARG ] = 'yes';

		$GLOBALS['typenow'] = 'product'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$this->assertSame( array(), $this->orders->filter_legacy_query( array() ) );

		$GLOBALS['typenow'] = 'shop_order'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$vars               = $this->orders->filter_legacy_query( array() );
		$this->assertSame( array( $this->clause() ), $vars['meta_query'] );

		set_current_screen( 'front' );
	}

	/**
	 * The dropdown is shown on the top of the orders list only, with the current choice selected.
	 */
	public function test_dropdown() {
		ob_start();
		$this->orders->output_hpos_filter( 'shop_order', 'bottom' );
		$this->orders->output_hpos_filter( 'shop_order_refund', 'top' );
		$this->assertSame( '', ob_get_clean() );

		$_GET[ Orders::QUERY_ARG ] = 'yes';

		ob_start();
		$this->orders->output_legacy_filter( 'shop_order', 'top' );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'id="filter-by-wcboost-buy-now"', $html );
		$this->assertMatchesRegularExpression( '/<option value="yes"\s+selected/', $html );
	}

	/**
	 * A Buy Now order is found by the meta query, a normal order is not. The test site uses the
	 * legacy posts storage, so this runs the query the legacy Orders screen runs. The e2e tests
	 * check the HPOS screen.
	 */
	public function test_meta_query_finds_buy_now_orders() {
		if ( \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ) {
			$this->markTestSkipped( 'Needs the legacy posts storage.' );
		}

		$buy_now = wc_create_order();
		$buy_now->update_meta_data( Handler::ORDER_META, 'yes' );
		$buy_now->save();

		$normal = wc_create_order();

		set_current_screen( 'edit-shop_order' );
		$GLOBALS['typenow']        = 'shop_order'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		$_GET[ Orders::QUERY_ARG ] = 'yes';

		$query = new WP_Query(
			$this->orders->filter_legacy_query(
				array(
					'post_type'      => 'shop_order',
					'post_status'    => 'any',
					'fields'         => 'ids',
					'posts_per_page' => -1,
				)
			)
		);

		set_current_screen( 'front' );

		$this->assertContains( $buy_now->get_id(), $query->posts );
		$this->assertNotContains( $normal->get_id(), $query->posts );
	}
}
