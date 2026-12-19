<?php
/**
 * Standalone Buy Now button.
 *
 * @package WCBoost\BuyNow
 */

namespace WCBoost\BuyNow;

defined( 'ABSPATH' ) || exit;

/**
 * Renders a standalone Buy Now button for a product, shared by the block and the shortcode
 * so their markup can't drift apart.
 *
 * - On the page of its own product: a button that submits the product's add-to-cart form,
 *   so the selected quantity and variation are used.
 * - Anywhere else: a link that buys the product directly (simple products),
 *   or that opens the product page (products that need options).
 */
class Button {

	/**
	 * Build the button HTML.
	 *
	 * @param \WC_Product|false $product Product.
	 * @param array             $args {
	 *     Optional. Button arguments.
	 *
	 *     @type string   $text       Button text. Default: the text from the settings.
	 *     @type string[] $classes    CSS classes, already filtered by the caller.
	 *     @type int      $quantity   Quantity for the direct Buy Now link of a simple product. Default 1.
	 *                                On the product's own page the form's quantity is used instead.
	 *     @type callable $attributes Turns an array of HTML attributes into a string.
	 *                                Default: Button::attributes().
	 * }
	 * @return string Empty when the product can't be bought with Buy Now.
	 */
	public static function render( $product, $args = array() ) {
		if ( ! self::can_render( $product ) ) {
			return '';
		}

		$is_simple = $product->is_type( 'simple' );

		$args = wp_parse_args(
			$args,
			array(
				'text'       => '',
				'classes'    => array(),
				'quantity'   => 1,
				'attributes' => array( __CLASS__, 'attributes' ),
			)
		);

		$text       = '' !== (string) $args['text'] ? $args['text'] : Helper::get_button_text( $product );
		$classes    = implode( ' ', (array) $args['classes'] );
		$direct_url = add_query_arg( Handler::REQUEST_KEY, $product->get_id(), $product->get_permalink() );
		$quantity   = absint( $args['quantity'] );

		if ( $quantity > 1 ) {
			$direct_url = add_query_arg( 'quantity', $quantity, $direct_url );
		}

		if ( self::is_on_product_page( $product ) ) {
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
						'data-fallback-url' => $is_simple ? $direct_url : $product->get_permalink(),
					)
				),
				wp_kses_post( $text )
			);
		}

		return sprintf(
			'<a href="%s" rel="nofollow" %s>%s</a>',
			esc_url( $is_simple ? $direct_url : $product->get_permalink() ),
			call_user_func( $args['attributes'], array( 'class' => $classes ) ),
			wp_kses_post( $text )
		);
	}

	/**
	 * Whether a Buy Now button can be shown for the product: supported, in stock,
	 * and purchasable when it is bought directly (simple products).
	 *
	 * @param \WC_Product|false $product Product.
	 * @return bool
	 */
	public static function can_render( $product ) {
		if ( ! Helper::is_product_supported( $product ) || ! $product->is_in_stock() ) {
			return false;
		}

		return ! ( $product->is_type( 'simple' ) && ! $product->is_purchasable() );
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
	 * Default attribute builder: escape each attribute.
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
