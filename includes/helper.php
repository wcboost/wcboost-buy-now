<?php
/**
 * Helper functions.
 *
 * @package WCBoost\BuyNow
 */

namespace WCBoost\BuyNow;

defined( 'ABSPATH' ) || exit;

/**
 * Static helpers.
 */
class Helper {

	/**
	 * Abandon behavior: put the original cart back and drop the Buy Now product.
	 */
	const ABANDON_RESTORE = 'restore';

	/**
	 * Abandon behavior: put the original cart back and keep the Buy Now product in it.
	 */
	const ABANDON_MERGE = 'merge';

	/**
	 * Product meta key that turns Buy Now off for a product.
	 */
	const DISABLED_META = '_wcboost_buy_now_disabled';

	/**
	 * Default option values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'wcboost_buy_now_single_enable'   => 'yes',
			'wcboost_buy_now_button_mode'     => 'add',
			'wcboost_buy_now_button_position' => 'after',
			'wcboost_buy_now_button_text'     => __( 'Buy now', 'wcboost-buy-now' ),
			'wcboost_buy_now_loop_enable'     => 'no',
			'wcboost_buy_now_abandon_action'  => self::ABANDON_RESTORE,
			'wcboost_buy_now_checkout_notice' => 'yes',
		);
	}

	/**
	 * Get a plugin option.
	 *
	 * @param string $name Option name without the "wcboost_buy_now_" prefix.
	 * @return mixed
	 */
	public static function get_option( $name ) {
		$key      = 'wcboost_buy_now_' . $name;
		$defaults = self::defaults();
		$default  = isset( $defaults[ $key ] ) ? $defaults[ $key ] : '';
		$value    = get_option( $key, $default );

		if ( '' === $value && 'button_text' === $name ) {
			$value = $default;
		}

		return apply_filters( 'wcboost_buy_now_option', $value, $name );
	}

	/**
	 * Get the button text.
	 *
	 * @param \WC_Product|null $product Product object.
	 * @return string
	 */
	public static function get_button_text( $product = null ) {
		return apply_filters( 'wcboost_buy_now_button_text', self::get_option( 'button_text' ), $product );
	}

	/**
	 * Whether Buy Now is available for a product.
	 *
	 * @param \WC_Product $product Product object.
	 * @return bool
	 */
	public static function is_product_supported( $product ) {
		if ( ! $product instanceof \WC_Product ) {
			return false;
		}

		$unsupported = apply_filters( 'wcboost_buy_now_unsupported_product_types', array( 'external' ) );
		$supported   = ! $product->is_type( $unsupported ) && ! self::is_product_disabled( $product );

		return (bool) apply_filters( 'wcboost_buy_now_is_product_supported', $supported, $product );
	}

	/**
	 * Whether Buy Now is turned off for a product on its edit screen.
	 * Variations follow their parent product.
	 *
	 * @param \WC_Product $product Product object.
	 * @return bool
	 */
	public static function is_product_disabled( $product ) {
		$parent = $product;

		if ( $product->is_type( 'variation' ) && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
		}

		$disabled = $parent instanceof \WC_Product && 'yes' === $parent->get_meta( self::DISABLED_META );

		return (bool) apply_filters( 'wcboost_buy_now_is_product_disabled', $disabled, $product );
	}
}
