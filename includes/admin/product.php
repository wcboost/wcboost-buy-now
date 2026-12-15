<?php
/**
 * Buy Now options on the product edit screen.
 *
 * @package WCBoost\BuyNow
 */

namespace WCBoost\BuyNow\Admin;

use WCBoost\BuyNow\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Product options class.
 */
class Product {

	/**
	 * Product data tab and panel ID.
	 */
	const TAB = 'wcboost_buy_now';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'add_tab' ) );
		add_action( 'woocommerce_product_data_panels', array( $this, 'output_panel' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save' ) );
	}

	/**
	 * Add the Buy Now tab to the product data box.
	 *
	 * @param array $tabs Product data tabs.
	 * @return array
	 */
	public function add_tab( $tabs ) {
		$tabs[ self::TAB ] = array(
			'label'    => __( 'Buy Now', 'wcboost-buy-now' ),
			'target'   => self::TAB . '_product_data',
			'class'    => array( 'hide_if_external' ),
			'priority' => 75,
		);

		return $tabs;
	}

	/**
	 * Output the Buy Now panel.
	 */
	public function output_panel() {
		global $product_object;

		$product = $product_object instanceof \WC_Product ? $product_object : null;
		?>
		<div id="<?php echo esc_attr( self::TAB . '_product_data' ); ?>" class="panel woocommerce_options_panel hidden">
			<div class="options_group">
				<?php
				woocommerce_wp_checkbox(
					array(
						'id'          => Helper::DISABLED_META,
						'value'       => $product ? $product->get_meta( Helper::DISABLED_META ) : '',
						'label'       => __( 'Disable Buy Now', 'wcboost-buy-now' ),
						'description' => __( 'Hide the Buy Now button for this product and ignore Buy Now links to it', 'wcboost-buy-now' ),
						'cbvalue'     => 'yes',
					)
				);
				?>
			</div>
			<?php
			/**
			 * Fires at the end of the Buy Now panel on the product edit screen.
			 *
			 * @param \WC_Product|null $product Product being edited.
			 */
			do_action( 'wcboost_buy_now_product_panel', $product );
			?>
		</div>
		<?php
	}

	/**
	 * Save the Buy Now options. WooCommerce has checked the nonce before this runs.
	 *
	 * @param \WC_Product $product Product being saved.
	 */
	public function save( $product ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		if ( ! empty( $_POST[ Helper::DISABLED_META ] ) ) {
			$product->update_meta_data( Helper::DISABLED_META, 'yes' );
		} else {
			$product->delete_meta_data( Helper::DISABLED_META );
		}
	}
}
