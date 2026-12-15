<?php
/**
 * Blocks.
 *
 * @package WCBoost\BuyNow
 */

namespace WCBoost\BuyNow;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and renders the Buy Now Button block.
 *
 * The block renders differently depending on where it is used:
 * - On the page of its product (single product template, product description): a button that submits
 *   the product's add-to-cart form, so the selected quantity and variation are used.
 * - Anywhere else (Product Collection, posts, pages): a link that buys the product directly
 *   (simple products), or that opens the product page (products that need options).
 */
class Blocks {

	/**
	 * Block name.
	 */
	const BUTTON = 'wcboost/buy-now-button';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register blocks.
	 */
	public function register() {
		$block = register_block_type(
			dirname( WCBOOST_BUY_NOW_FILE ) . '/blocks/buy-now-button',
			array(
				'render_callback' => array( $this, 'render_button' ),
			)
		);

		if ( ! $block ) {
			return;
		}

		$handle = generate_block_asset_handle( self::BUTTON, 'editorScript' );

		wp_add_inline_script(
			$handle,
			'window.wcboostBuyNowBlock = ' . wp_json_encode(
				array(
					'defaultText' => Helper::get_option( 'button_text' ),
				)
			) . ';',
			'before'
		);

		wp_set_script_translations( $handle, 'wcboost-buy-now', dirname( WCBOOST_BUY_NOW_FILE ) . '/languages' );
	}

	/**
	 * Render the Buy Now Button block.
	 *
	 * @param array     $attributes Block attributes.
	 * @param string    $content    Block content.
	 * @param \WP_Block $block      Block instance.
	 * @return string
	 */
	public function render_button( $attributes, $content, $block ) {
		$product = $this->get_block_product( $attributes, $block );

		if ( ! $product instanceof \WC_Product ) {
			return '';
		}

		$classes = array( 'wcboost-buy-now-button', 'wcboost-buy-now-button--block', 'wp-element-button' );

		if ( ! empty( $attributes['isFullWidth'] ) ) {
			$classes[] = 'is-full-width';
		}

		$html = Button::render(
			$product,
			array(
				'text'       => ! empty( $attributes['text'] ) ? $attributes['text'] : '',
				'classes'    => apply_filters( 'wcboost_buy_now_button_classes', $classes, $product, 'block' ),
				'attributes' => function ( $html_attributes ) {
					return get_block_wrapper_attributes( $html_attributes );
				},
			)
		);

		if ( '' === $html ) {
			return '';
		}

		return apply_filters( 'wcboost_buy_now_block_button_html', $html, $product, $attributes, Button::is_on_product_page( $product ) );
	}

	/**
	 * Get the product of the block: the selected product, the product of the block context
	 * (single product template, Product Collection), or the global product.
	 *
	 * @param array     $attributes Block attributes.
	 * @param \WP_Block $block      Block instance.
	 * @return \WC_Product|false
	 */
	protected function get_block_product( $attributes, $block ) {
		if ( ! empty( $attributes['productId'] ) ) {
			return wc_get_product( $attributes['productId'] );
		}

		if ( ! empty( $block->context['postId'] ) && 'product' === get_post_type( $block->context['postId'] ) ) {
			return wc_get_product( $block->context['postId'] );
		}

		global $product;

		if ( $product instanceof \WC_Product ) {
			return $product;
		}

		return 'product' === get_post_type() ? wc_get_product( get_the_ID() ) : false;
	}

	/**
	 * Whether the block template of the current request contains the Buy Now Button block.
	 *
	 * @return bool
	 */
	public static function current_template_has_block() {
		global $_wp_current_template_content;

		return is_string( $_wp_current_template_content ) && has_block( self::BUTTON, $_wp_current_template_content );
	}
}
