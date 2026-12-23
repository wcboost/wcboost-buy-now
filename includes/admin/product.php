<?php
/**
 * Product edit screen.
 *
 * @package WCBoost\BuyNow
 */

namespace WCBoost\BuyNow\Admin;

use WCBoost\BuyNow\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Buy Now options on the product edit screen:
 * - a "Disable Buy Now" checkbox in the General tab;
 * - the product's Buy Now link, with a Copy button, in the General tab for simple products
 *   and in each variation's panel.
 */
class Product {

	/**
	 * Handle of the inline copy script and styles.
	 */
	const SCRIPT = 'wcboost-buy-now-admin-product';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'woocommerce_product_data_tabs', array( $this, 'show_general_tab_for_grouped' ) );
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'disable_field' ), 5 );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save' ) );
		add_action( 'woocommerce_product_options_general_product_data', array( $this, 'product_link_field' ) );
		add_action( 'woocommerce_variation_options_pricing', array( $this, 'variation_link_field' ), 10, 3 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * WooCommerce hides the General tab for grouped products, because they have no price of their own.
	 * Show it, so "Disable Buy Now" can be reached for them too. The other fields of the tab stay hidden.
	 *
	 * @param array $tabs Product data tabs.
	 * @return array
	 */
	public function show_general_tab_for_grouped( $tabs ) {
		if ( isset( $tabs['general']['class'] ) ) {
			$tabs['general']['class'] = array_values( array_diff( (array) $tabs['general']['class'], array( 'hide_if_grouped' ) ) );
		}

		return $tabs;
	}

	/**
	 * "Disable Buy Now" checkbox in the General tab. External products never have Buy Now, so the
	 * checkbox is hidden for them (hide_if_external).
	 */
	public function disable_field() {
		global $product_object;

		echo '<div class="options_group hide_if_external wcboost-buy-now-product-options">';

		woocommerce_wp_checkbox(
			array(
				'id'          => Helper::DISABLED_META,
				'value'       => $product_object instanceof \WC_Product ? $product_object->get_meta( Helper::DISABLED_META ) : '',
				'cbvalue'     => 'yes',
				'label'       => __( 'Disable Buy Now', 'wcboost-buy-now' ),
				'description' => __( 'Hide the Buy Now button for this product and ignore Buy Now links to it.', 'wcboost-buy-now' ),
			)
		);

		echo '</div>';
	}

	/**
	 * Save the "Disable Buy Now" option. WooCommerce checks the nonce and the user's capability
	 * before this action runs.
	 *
	 * @param \WC_Product $product Product being saved.
	 */
	public function save( $product ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Checked by WooCommerce before woocommerce_admin_process_product_object.
		if ( isset( $_POST[ Helper::DISABLED_META ] ) && 'yes' === sanitize_text_field( wp_unslash( $_POST[ Helper::DISABLED_META ] ) ) ) {
			$product->update_meta_data( Helper::DISABLED_META, 'yes' );
		} else {
			$product->delete_meta_data( Helper::DISABLED_META );
		}
	}

	/**
	 * Buy Now link of a simple product, in the General tab.
	 * The field is shown only while the product type is "Simple product" (show_if_simple).
	 */
	public function product_link_field() {
		global $product_object;

		if ( ! $product_object instanceof \WC_Product || ! $this->has_link( $product_object ) ) {
			return;
		}

		$this->field_html( Helper::get_buy_now_url( $product_object ), 'form-field show_if_simple' );
	}

	/**
	 * Buy Now link of a variation, in the variation's panel.
	 *
	 * @param int      $loop           Position of the variation in the list.
	 * @param array    $variation_data Variation data.
	 * @param \WP_Post $variation      Variation post.
	 */
	public function variation_link_field( $loop, $variation_data, $variation ) {
		$product = $variation instanceof \WP_Post ? wc_get_product( $variation->ID ) : false;

		if ( ! $product instanceof \WC_Product_Variation || ! $this->has_link( $product ) ) {
			return;
		}

		$this->field_html( Helper::get_buy_now_url( $product ), 'form-row form-row-full', $this->any_attributes_hint( $product ) );
	}

	/**
	 * Hint for a variation with "Any …" attributes: a link can't choose them, so the customer does.
	 *
	 * @param \WC_Product_Variation $variation Variation.
	 * @return string Empty when the variation sets every attribute.
	 */
	protected function any_attributes_hint( $variation ) {
		$labels = array();

		foreach ( $variation->get_variation_attributes( false ) as $name => $value ) {
			if ( '' === $value ) {
				$labels[] = wc_attribute_label( $name, $variation );
			}
		}

		if ( ! $labels ) {
			return '';
		}

		/* translators: %s: list of attribute names, for example "Size and Color". */
		return sprintf( __( 'Customers choose these on the product page: %s.', 'wcboost-buy-now' ), wc_format_list_of_items( $labels ) );
	}

	/**
	 * Whether the product gets a Buy Now link field.
	 *
	 * @param \WC_Product $product Product or variation.
	 * @return bool
	 */
	protected function has_link( $product ) {
		// New products have no ID or permalink yet.
		if ( ! $product->get_id() || 'auto-draft' === $product->get_status() ) {
			return false;
		}

		return Helper::is_product_supported( $product );
	}

	/**
	 * Output the read-only link field with its Copy button.
	 *
	 * @param string $url     Buy Now link.
	 * @param string $classes Classes of the field wrapper.
	 * @param string $hint    Optional. Text shown under the field.
	 */
	protected function field_html( $url, $classes, $hint = '' ) {
		if ( ! $url ) {
			return;
		}

		?>
		<p class="<?php echo esc_attr( $classes ); ?> wcboost-buy-now-link-field">
			<label><?php esc_html_e( 'Buy Now link', 'wcboost-buy-now' ); ?></label>
			<span class="wcboost-buy-now-link">
				<input type="text" class="short wcboost-buy-now-link__url" readonly value="<?php echo esc_url( $url ); ?>" title="<?php esc_attr_e( 'Customers who open this link go straight to the checkout with this product.', 'wcboost-buy-now' ); ?>" aria-label="<?php esc_attr_e( 'Buy Now link', 'wcboost-buy-now' ); ?>" />
				<button type="button" class="button wcboost-buy-now-link__copy"><?php esc_html_e( 'Copy', 'wcboost-buy-now' ); ?></button>
			</span>
			<?php if ( $hint ) : ?>
				<span class="description wcboost-buy-now-link__hint"><?php echo esc_html( $hint ); ?></span>
			<?php endif; ?>
		</p>
		<?php
	}

	/**
	 * Inline copy script and styles on the product edit screen. Variation panels are loaded with AJAX,
	 * so the click handler is delegated.
	 *
	 * @param string $hook_suffix Admin page.
	 */
	public function enqueue_scripts( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) || 'product' !== get_post_type() ) {
			return;
		}

		wp_register_script( self::SCRIPT, false, array( 'jquery' ), WCBOOST_BUY_NOW_VERSION, true );
		wp_enqueue_script( self::SCRIPT );

		wp_register_style( self::SCRIPT, false, array(), WCBOOST_BUY_NOW_VERSION );
		wp_enqueue_style( self::SCRIPT );
		wp_add_inline_style( self::SCRIPT, '.wcboost-buy-now-link{display:inline-flex;gap:4px;align-items:center;max-width:100%}.wcboost-buy-now-link input.wcboost-buy-now-link__url{float:none;margin:0;background:#f6f7f7}.woocommerce_options_panel .wcboost-buy-now-link input.wcboost-buy-now-link__url{width:auto;min-width:20em}.woocommerce_variation .wcboost-buy-now-link{display:flex;width:100%}.woocommerce_variation .wcboost-buy-now-link input.wcboost-buy-now-link__url{flex:1;width:auto;min-width:0}.wcboost-buy-now-link .button{flex:none;margin:0}' );

		$script = "jQuery( function ( $ ) {
			var copiedText = %s;

			function fallbackCopy( input ) {
				input.focus();
				input.select();
				try {
					return document.execCommand( 'copy' );
				} catch ( e ) {
					return false;
				}
			}

			$( document.body ).on( 'click', '.wcboost-buy-now-link__copy', function () {
				var \$button = $( this );
				var input = \$button.siblings( '.wcboost-buy-now-link__url' ).get( 0 );
				var label = \$button.data( 'label' ) || \$button.text();

				function done() {
					\$button.data( 'label', label ).text( copiedText );
					setTimeout( function () {
						\$button.text( label );
					}, 1500 );
				}

				if ( ! input ) {
					return;
				}

				if ( navigator.clipboard && window.isSecureContext ) {
					navigator.clipboard.writeText( input.value ).then( done, function () {
						if ( fallbackCopy( input ) ) {
							done();
						}
					} );
				} else if ( fallbackCopy( input ) ) {
					done();
				}
			} );

			$( document.body ).on( 'focus', '.wcboost-buy-now-link__url', function () {
				this.select();
			} );
		} );";

		wp_add_inline_script( self::SCRIPT, sprintf( $script, wp_json_encode( __( 'Copied', 'wcboost-buy-now' ) ) ) );
	}
}
