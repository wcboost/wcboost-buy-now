<?php
/**
 * The [wcboost_buy_now] shortcode.
 *
 * @package WCBoost\BuyNow
 */

namespace WCBoost\BuyNow;

defined( 'ABSPATH' ) || exit;

/**
 * Buy Now button for page builders and the classic editor.
 *
 * [wcboost_buy_now id="123" text="Buy it now" quantity="2" class="my-class"]
 *
 * - id:       product ID. Default: the current product.
 * - text:     button text. Default: the text from the settings.
 * - quantity: quantity for the direct Buy Now link of a simple product. Default 1.
 * - class:    extra CSS classes.
 *
 * The markup comes from Button::render(), the same renderer as the Buy Now Button block.
 */
class Shortcode {

	/**
	 * Shortcode tag.
	 */
	const TAG = 'wcboost_buy_now';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_shortcode( self::TAG, array( $this, 'render' ) );
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'       => 0,
				'text'     => '',
				'quantity' => 1,
				'class'    => '',
			),
			$atts,
			self::TAG
		);

		$product = $this->get_product( absint( $atts['id'] ) );

		if ( ! Button::can_render( $product ) ) {
			return '';
		}

		$classes = array( 'wcboost-buy-now-button', 'wcboost-buy-now-button--shortcode', 'button', 'alt' );

		if ( function_exists( 'wc_wp_theme_get_element_class_name' ) && wc_wp_theme_get_element_class_name( 'button' ) ) {
			$classes[] = wc_wp_theme_get_element_class_name( 'button' );
		}

		foreach ( preg_split( '/\s+/', (string) $atts['class'], -1, PREG_SPLIT_NO_EMPTY ) as $class ) {
			$classes[] = sanitize_html_class( $class );
		}

		$classes = apply_filters( 'wcboost_buy_now_button_classes', array_filter( $classes ), $product, 'shortcode' );

		$html = Button::render(
			$product,
			array(
				'text'     => sanitize_text_field( $atts['text'] ),
				'classes'  => $classes,
				'quantity' => absint( $atts['quantity'] ),
			)
		);

		wp_enqueue_style( 'wcboost-buy-now' );
		wp_enqueue_script( 'wcboost-buy-now' );

		// A block-level wrapper keeps the button inside the content width of block themes.
		$html = '<div class="wcboost-buy-now-shortcode">' . $html . '</div>';

		return apply_filters( 'wcboost_buy_now_shortcode_html', $html, $product, $atts );
	}

	/**
	 * Product of the shortcode: the given ID, or the current product.
	 *
	 * @param int $id Product ID.
	 * @return \WC_Product|false
	 */
	protected function get_product( $id ) {
		if ( $id ) {
			return wc_get_product( $id );
		}

		global $product;

		if ( $product instanceof \WC_Product ) {
			return $product;
		}

		return 'product' === get_post_type() ? wc_get_product( get_the_ID() ) : false;
	}
}
