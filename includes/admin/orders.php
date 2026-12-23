<?php
/**
 * "Buy Now orders" filter on the Orders screen.
 *
 * @package WCBoost\BuyNow
 */

namespace WCBoost\BuyNow\Admin;

use WCBoost\BuyNow\Handler;

defined( 'ABSPATH' ) || exit;

/**
 * Orders screen class. Works with both HPOS and the legacy posts storage.
 */
class Orders {

	/**
	 * Query argument of the filter.
	 */
	const QUERY_ARG = 'wcboost_buy_now';

	/**
	 * Constructor.
	 */
	public function __construct() {
		// HPOS.
		add_action( 'woocommerce_order_list_table_restrict_manage_orders', array( $this, 'output_hpos_filter' ), 20, 2 );
		add_filter( 'woocommerce_order_list_table_prepare_items_query_args', array( $this, 'filter_hpos_query' ) );

		// Legacy posts storage.
		add_action( 'restrict_manage_posts', array( $this, 'output_legacy_filter' ), 20, 2 );
		add_filter( 'request', array( $this, 'filter_legacy_query' ) );
	}

	/**
	 * Filter dropdown on the HPOS orders screen.
	 *
	 * @param string $order_type Order type.
	 * @param string $which      Top or bottom.
	 */
	public function output_hpos_filter( $order_type, $which = 'top' ) {
		if ( 'shop_order' === $order_type && 'top' === $which ) {
			$this->output_filter();
		}
	}

	/**
	 * Filter dropdown on the legacy orders screen.
	 *
	 * @param string $post_type Post type.
	 * @param string $which     Top or bottom.
	 */
	public function output_legacy_filter( $post_type, $which = 'top' ) {
		if ( 'shop_order' === $post_type && 'top' === $which ) {
			$this->output_filter();
		}
	}

	/**
	 * Output the filter dropdown.
	 */
	protected function output_filter() {
		$current = $this->is_filtering();
		?>
		<select name="<?php echo esc_attr( self::QUERY_ARG ); ?>" id="filter-by-wcboost-buy-now">
			<option value=""><?php esc_html_e( 'All orders', 'wcboost-buy-now' ); ?></option>
			<option value="yes" <?php selected( $current ); ?>><?php esc_html_e( 'Buy Now orders', 'wcboost-buy-now' ); ?></option>
		</select>
		<?php
	}

	/**
	 * Limit the HPOS orders list to Buy Now orders.
	 *
	 * @param array $args Order query arguments.
	 * @return array
	 */
	public function filter_hpos_query( $args ) {
		if ( $this->is_filtering() ) {
			$args['meta_query']   = isset( $args['meta_query'] ) ? (array) $args['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$args['meta_query'][] = $this->meta_query();
		}

		return $args;
	}

	/**
	 * Limit the legacy orders list to Buy Now orders.
	 *
	 * @param array $query_vars Query variables.
	 * @return array
	 */
	public function filter_legacy_query( $query_vars ) {
		global $typenow;

		if ( 'shop_order' === $typenow && is_admin() && $this->is_filtering() ) {
			$query_vars['meta_query']   = isset( $query_vars['meta_query'] ) ? (array) $query_vars['meta_query'] : array(); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			$query_vars['meta_query'][] = $this->meta_query();
		}

		return $query_vars;
	}

	/**
	 * Meta query clause for Buy Now orders.
	 *
	 * @return array
	 */
	protected function meta_query() {
		return array(
			'key'   => Handler::ORDER_META,
			'value' => 'yes',
		);
	}

	/**
	 * Whether the list is being filtered to Buy Now orders.
	 *
	 * @return bool
	 */
	protected function is_filtering() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
		return isset( $_GET[ self::QUERY_ARG ] ) && 'yes' === sanitize_key( wp_unslash( $_GET[ self::QUERY_ARG ] ) );
	}
}
