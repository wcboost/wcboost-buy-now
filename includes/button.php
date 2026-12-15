<?php
/**
 * Buy Now button shared by the block and the shortcode.
 *
 * @package WCBoost\BuyNow
 */

namespace WCBoost\BuyNow;

defined( 'ABSPATH' ) || exit;

/**
 * Renders a standalone Buy Now button for a product.
 *
 * - On the page of its own product: a button that submits the product's add-to-cart form,
 *   so the selected quantity and options are used.
 * - Anywhere else: a link that buys the product directly (simple products and variations),
 *   or that opens the product page (products that need options).
 */
class Button {

	/**
	 * Build the button HTML.
	 *
	 * @param \WC_Product $product Product.
	 * @param array       $args {
	 *     Optional. Button arguments.
	 *
	 *     @type string   $text       Button text. Default: the text from the settings.
	 *     @type string[] $classes    CSS classes.
	 *     @type int      $quantity   Quantity for direct Buy Now links. Default 1.
	 *     @type callable $attributes Turns an array of HTML attributes into a string. Default: escape each one.
	 * }
	 * @return string Empty when the product can't be bought with Buy Now.
	 */
	public static function render( $product, $args = array() ) {
		if ( ! Helper::is_product_supported( $product ) || ! $product->is_in_stock() ) {
			return '';
		}

		$args = wp_parse_args(
			$args,
			array(
				'text'       => '',
				'classes'    => array(),
				'quantity'   => 1,
				'attributes' => array( __CLASS__, 'attributes' ),
			)
		);

		$direct_url = Helper::get_buy_now_url( $product, $args['quantity'] );

		if ( $product->is_type( array( 'simple', 'variation' ) ) && ! $product->is_purchasable() ) {
			return '';
		}

		$text       = '' !== $args['text'] ? $args['text'] : Helper::get_button_text( $product );
		$classes    = implode( ' ', array_filter( (array) $args['classes'] ) );
		$is_variant = $product->is_type( 'variation' );

		if ( ! $is_variant && self::is_on_product_page( $product ) ) {
			// The script finds the product's add-to-cart form and submits it, or follows the fallback URL.
			return sprintf(
				'<button type="button" name="%s" value="%d" %s>%s</button>',
				esc_attr( Handler::REQUEST_KEY ),
				esc_attr( $product->get_id() ),
				call_user_func(
					$args['attributes'],
					array(
						'class'             => $classes,
						'data-product-id'   => $product->get_id(),
						'data-fallback-url' => $direct_url ? $direct_url : $product->get_permalink(),
					)
				),
				wp_kses_post( $text )
			);
		}

		return sprintf(
			'<a href="%s" rel="nofollow" %s>%s</a>',
			esc_url( $direct_url ? $direct_url : $product->get_permalink() ),
			call_user_func( $args['attributes'], array( 'class' => $classes ) ),
			wp_kses_post( $text )
		);
	}

	/**
	 * Whether the current request is the page of this product.
	 *
	 * @param \WC_Product $product Product.
	 * @return bool
	 */
	public static function is_on_product_page( $product ) {
		return is_product() && get_queried_object_id() === $product->get_id();
	}

	/**
	 * Default attribute builder.
	 *
	 * @param array $attributes HTML attributes.
	 * @return string
	 */
	public static function attributes( $attributes ) {
		$html = array();

		foreach ( $attributes as $name => $value ) {
			$html[] = sprintf( '%s="%s"', esc_attr( $name ), esc_attr( $value ) );
		}

		return implode( ' ', $html );
	}
}
