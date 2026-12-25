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
	 * Product meta that turns Buy Now off for one product (`yes` when turned off).
	 */
	const DISABLED_META = '_wcboost_buy_now_disabled';

	/**
	 * Default option values.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'wcboost_buy_now_single_enable'       => 'yes',
			'wcboost_buy_now_button_mode'         => 'add',
			'wcboost_buy_now_button_position'     => 'after',
			'wcboost_buy_now_button_text'         => __( 'Buy now', 'wcboost-buy-now' ),
			'wcboost_buy_now_loop_enable'         => 'no',
			'wcboost_buy_now_excluded_categories' => array(),
			'wcboost_buy_now_abandon_action'      => self::ABANDON_RESTORE,
			'wcboost_buy_now_checkout_notice'     => 'yes',
			'wcboost_buy_now_restore_notice'      => 'yes',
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
	 * Get the direct Buy Now URL of a product.
	 *
	 * Simple products: `?wcboost-buy-now=ID&quantity=N`.
	 * Variations: `?wcboost-buy-now=PARENT&variation_id=X&attribute_…=…&quantity=N`.
	 * WooCommerce's add-to-cart handler reads these arguments, so the Handler needs nothing more.
	 *
	 * @param \WC_Product $product Product or variation object.
	 * @param int         $qty     Quantity.
	 * @return string Unescaped URL, or an empty string for an invalid product.
	 */
	public static function get_buy_now_url( $product, $qty = 1 ) {
		if ( ! $product instanceof \WC_Product ) {
			return '';
		}

		$args = array();

		if ( $product->is_type( 'variation' ) ) {
			$parent_id = $product->get_parent_id();
			$parent    = wc_get_product( $parent_id );
			$base_url  = $parent ? $parent->get_permalink() : $product->get_permalink();

			$args[ Handler::REQUEST_KEY ] = $parent_id;
			$args['variation_id']         = $product->get_id();

			foreach ( $product->get_variation_attributes() as $name => $value ) {
				// An empty value means "Any …": the customer has to choose it on the product page.
				if ( '' !== $value ) {
					$args[ $name ] = $value;
				}
			}
		} else {
			$base_url = $product->get_permalink();

			$args[ Handler::REQUEST_KEY ] = $product->get_id();
		}

		$qty = absint( $qty );

		if ( $qty > 1 ) {
			$args['quantity'] = $qty;
		}

		$url = add_query_arg( array_map( 'rawurlencode', $args ), $base_url );

		return apply_filters( 'wcboost_buy_now_url', $url, $product, $qty );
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
	 * Whether Buy Now is turned off for a product, on its edit screen or by an excluded category.
	 * Variations follow their parent product.
	 *
	 * @param \WC_Product $product Product object.
	 * @return bool
	 */
	public static function is_product_disabled( $product ) {
		if ( ! $product instanceof \WC_Product ) {
			return false;
		}

		$parent = $product;

		if ( $product->is_type( 'variation' ) && $product->get_parent_id() ) {
			$parent = wc_get_product( $product->get_parent_id() );
		}

		$disabled = $parent instanceof \WC_Product
			&& ( 'yes' === $parent->get_meta( self::DISABLED_META ) || self::is_in_excluded_category( $parent ) );

		return (bool) apply_filters( 'wcboost_buy_now_is_product_disabled', $disabled, $product );
	}

	/**
	 * Whether a product is in one of the excluded categories, or in a subcategory of one
	 * (the same way WooCommerce matches the categories of a coupon).
	 *
	 * @param \WC_Product $product Product object. Variations have no categories: pass their parent.
	 * @return bool
	 */
	protected static function is_in_excluded_category( $product ) {
		$excluded = array_filter( array_map( 'absint', (array) self::get_option( 'excluded_categories' ) ) );

		if ( ! $excluded ) {
			return false;
		}

		foreach ( $product->get_category_ids() as $category_id ) {
			$category_ids   = get_ancestors( $category_id, 'product_cat', 'taxonomy' );
			$category_ids[] = $category_id;

			if ( array_intersect( $category_ids, $excluded ) ) {
				return true;
			}
		}

		return false;
	}
}
