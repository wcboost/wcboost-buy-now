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
		add_action( 'wcboost_buy_now_product_panel', array( $this, 'output_link_field' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'output_variation_link_field' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ), 20 );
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

	/**
	 * Buy Now link of the product, with a Copy button.
	 *
	 * @param \WC_Product|null $product Product being edited.
	 */
	public function output_link_field( $product ) {
		echo '<div class="options_group">';

		if ( ! $product || ! $product->get_id() || 'publish' !== $product->get_status() ) {
			printf(
				'<p class="form-field">%s</p>',
				esc_html__( 'Publish the product to get its Buy Now link.', 'wcboost-buy-now' )
			);
		} else {
			$url = Helper::get_buy_now_url( $product );

			if ( $url ) {
				$this->link_field( $url, 'wcboost_buy_now_link', 'form-field show_if_simple' );
			}

			printf(
				'<p class="form-field show_if_variable">%s</p>',
				esc_html__( 'Each variation has its own Buy Now link in the Variations tab.', 'wcboost-buy-now' )
			);
		}

		printf(
			'<p class="form-field">%s <code>[wcboost_buy_now id="%d"]</code></p>',
			esc_html__( 'Shortcode:', 'wcboost-buy-now' ),
			$product ? absint( $product->get_id() ) : 0
		);

		echo '</div>';
	}

	/**
	 * Buy Now link of a variation, in its panel in the Variations tab.
	 *
	 * @param int      $loop           Variation index.
	 * @param array    $variation_data Variation data.
	 * @param \WP_Post $variation      Variation post.
	 */
	public function output_variation_link_field( $loop, $variation_data, $variation ) {
		$product = wc_get_product( $variation->ID );

		if ( ! $product || 'publish' !== get_post_status( $product->get_parent_id() ) || ! Helper::is_product_supported( $product ) ) {
			return;
		}

		$url = Helper::get_buy_now_url( $product );

		if ( ! $url ) {
			printf(
				'<p class="form-row form-row-full wcboost-buy-now-variation-link">%s</p>',
				esc_html__( 'Buy Now link: give every attribute of this variation a value to get a direct link.', 'wcboost-buy-now' )
			);
			return;
		}

		$this->link_field( $url, 'wcboost_buy_now_link_' . $loop, 'form-row form-row-full wcboost-buy-now-variation-link' );
	}

	/**
	 * Read-only link field with a Copy button. It has no name, so it is never saved.
	 *
	 * @param string $url   Buy Now link.
	 * @param string $id    Field ID.
	 * @param string $classes Wrapper classes.
	 */
	protected function link_field( $url, $id, $classes ) {
		?>
		<p class="<?php echo esc_attr( $classes ); ?>">
			<label for="<?php echo esc_attr( $id ); ?>"><?php esc_html_e( 'Buy Now link', 'wcboost-buy-now' ); ?></label>
			<span class="wcboost-buy-now-link-wrap">
				<input type="text" id="<?php echo esc_attr( $id ); ?>" class="wcboost-buy-now-link" value="<?php echo esc_url( $url ); ?>" readonly />
				<button type="button" class="button wcboost-buy-now-copy-link" data-copied="<?php esc_attr_e( 'Copied', 'wcboost-buy-now' ); ?>"><?php esc_html_e( 'Copy', 'wcboost-buy-now' ); ?></button>
			</span>
			<span class="description"><?php esc_html_e( 'Opening this link saves the customer\'s cart and goes straight to the checkout with this product. Add &quantity=2 to buy more than one.', 'wcboost-buy-now' ); ?></span>
		</p>
		<?php
	}

	/**
	 * Script for the Copy buttons on the product edit screen.
	 */
	public function enqueue_scripts() {
		$screen = get_current_screen();

		if ( ! $screen || 'product' !== $screen->id ) {
			return;
		}

		wp_add_inline_style(
			'woocommerce_admin_styles',
			'#woocommerce-product-data ul.wc-tabs li.wcboost_buy_now_options a::before { content: "\\f174"; }
			.wcboost-buy-now-link-wrap { display: flex; gap: 6px; max-width: 600px; }
			.wcboost-buy-now-link-wrap input.wcboost-buy-now-link { flex: 1; width: auto; float: none; margin: 0; }
			.woocommerce_options_panel .form-field .wcboost-buy-now-link-wrap + .description { display: block; clear: both; margin: 6px 0 0; }
			.wcboost-buy-now-variation-link .description { display: block; margin-top: 4px; }'
		);

		wp_add_inline_script(
			'jquery-core',
			"jQuery( function ( $ ) {
				$( document ).on( 'click', '.wcboost-buy-now-copy-link', function () {
					var \$button = $( this );
					var input = \$button.siblings( 'input.wcboost-buy-now-link' ).get( 0 );
					var label = \$button.data( 'label' ) || \$button.text();
					var done = function () {
						\$button.data( 'label', label ).text( \$button.data( 'copied' ) );
						setTimeout( function () { \$button.text( label ); }, 2000 );
					};
					input.select();
					if ( navigator.clipboard && window.isSecureContext ) {
						navigator.clipboard.writeText( input.value ).then( done );
					} else {
						document.execCommand( 'copy' );
						done();
					}
				} );
			} );"
		);
	}
}
