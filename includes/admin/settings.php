<?php
/**
 * Settings section in WooCommerce > Settings > Products > Buy Now.
 *
 * @package WCBoost\BuyNow
 */

namespace WCBoost\BuyNow\Admin;

use WCBoost\BuyNow\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Settings class.
 */
class Settings {

	/**
	 * Section ID.
	 */
	const SECTION = 'wcboost_buy_now';

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_filter( 'woocommerce_get_sections_products', array( $this, 'add_section' ) );
		add_filter( 'woocommerce_get_settings_products', array( $this, 'get_settings' ), 10, 2 );
	}

	/**
	 * Add the section.
	 *
	 * @param array $sections Sections.
	 * @return array
	 */
	public function add_section( $sections ) {
		$sections[ self::SECTION ] = __( 'Buy Now', 'wcboost-buy-now' );

		return $sections;
	}

	/**
	 * Settings fields.
	 *
	 * @param array  $settings Settings.
	 * @param string $section  Current section.
	 * @return array
	 */
	public function get_settings( $settings, $section = '' ) {
		if ( self::SECTION !== $section ) {
			return $settings;
		}

		$defaults = Helper::defaults();

		$settings = array(
			array(
				'id'    => 'wcboost_buy_now_button_options',
				'type'  => 'title',
				'title' => __( 'Buy Now button', 'wcboost-buy-now' ),
				'desc'  => __( 'The Buy Now button takes customers straight to the checkout with only the selected product. Their existing cart is saved and put back afterwards.', 'wcboost-buy-now' ),
			),
			array(
				'id'      => 'wcboost_buy_now_single_enable',
				'type'    => 'checkbox',
				'title'   => __( 'Product pages', 'wcboost-buy-now' ),
				'desc'    => __( 'Show the Buy Now button on product pages', 'wcboost-buy-now' ),
				'default' => $defaults['wcboost_buy_now_single_enable'],
			),
			array(
				'id'       => 'wcboost_buy_now_button_mode',
				'type'     => 'radio',
				'title'    => __( 'Button mode', 'wcboost-buy-now' ),
				'default'  => $defaults['wcboost_buy_now_button_mode'],
				'options'  => array(
					'add'     => __( 'Add the Buy Now button next to the Add to cart button', 'wcboost-buy-now' ),
					'replace' => __( 'Replace the Add to cart button with the Buy Now button', 'wcboost-buy-now' ),
				),
				'desc_tip' => __( 'Applies to product pages.', 'wcboost-buy-now' ),
			),
			array(
				'id'       => 'wcboost_buy_now_button_position',
				'type'     => 'select',
				'class'    => 'wc-enhanced-select',
				'title'    => __( 'Button position', 'wcboost-buy-now' ),
				'default'  => $defaults['wcboost_buy_now_button_position'],
				'options'  => array(
					'after'  => __( 'After the Add to cart button', 'wcboost-buy-now' ),
					'before' => __( 'Before the Add to cart button', 'wcboost-buy-now' ),
				),
				'desc_tip' => __( 'Only used when the button is added next to the Add to cart button.', 'wcboost-buy-now' ),
			),
			array(
				'id'          => 'wcboost_buy_now_button_text',
				'type'        => 'text',
				'title'       => __( 'Button text', 'wcboost-buy-now' ),
				'default'     => $defaults['wcboost_buy_now_button_text'],
				'placeholder' => $defaults['wcboost_buy_now_button_text'],
			),
			array(
				'id'      => 'wcboost_buy_now_loop_enable',
				'type'    => 'checkbox',
				'title'   => __( 'Shop pages', 'wcboost-buy-now' ),
				'desc'    => __( 'Show the Buy Now button on shop and archive pages', 'wcboost-buy-now' ),
				'default' => $defaults['wcboost_buy_now_loop_enable'],
				'desc_tip' => __( 'Only for simple products. Other product types need options selected on the product page.', 'wcboost-buy-now' ),
			),
			array(
				'id'   => 'wcboost_buy_now_button_options',
				'type' => 'sectionend',
			),
			array(
				'id'    => 'wcboost_buy_now_cart_options',
				'type'  => 'title',
				'title' => __( 'Saved cart', 'wcboost-buy-now' ),
				'desc'  => __( 'After a successful Buy Now order, the saved cart is always put back. Choose what happens when a customer leaves the checkout without placing the order.', 'wcboost-buy-now' ),
			),
			array(
				'id'      => 'wcboost_buy_now_abandon_action',
				'type'    => 'radio',
				'title'   => __( 'Abandoned checkout', 'wcboost-buy-now' ),
				'default' => $defaults['wcboost_buy_now_abandon_action'],
				'options' => array(
					Helper::ABANDON_RESTORE => __( 'Restore the saved cart and remove the Buy Now product', 'wcboost-buy-now' ),
					Helper::ABANDON_MERGE   => __( 'Restore the saved cart and keep the Buy Now product in it', 'wcboost-buy-now' ),
				),
			),
			array(
				'id'      => 'wcboost_buy_now_checkout_notice',
				'type'    => 'checkbox',
				'title'   => __( 'Checkout notice', 'wcboost-buy-now' ),
				'desc'    => __( 'Tell customers on the checkout page that their other cart items are saved', 'wcboost-buy-now' ),
				'default' => $defaults['wcboost_buy_now_checkout_notice'],
			),
			array(
				'id'      => 'wcboost_buy_now_restore_notice',
				'type'    => 'checkbox',
				'title'   => __( 'Cart restored notice', 'wcboost-buy-now' ),
				'desc'    => __( 'Tell customers when their saved items are back in the cart', 'wcboost-buy-now' ),
				'default' => $defaults['wcboost_buy_now_restore_notice'],
			),
			array(
				'id'   => 'wcboost_buy_now_cart_options',
				'type' => 'sectionend',
			),
		);

		return apply_filters( 'wcboost_buy_now_settings', $settings );
	}
}
