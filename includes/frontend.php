<?php
/**
 * Frontend output.
 *
 * @package WCBoost\BuyNow
 */

namespace WCBoost\BuyNow;

defined( 'ABSPATH' ) || exit;

/**
 * Frontend class.
 */
class Frontend {

	/**
	 * Constructor.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_assets' ), 5 );
		add_action( 'wp', array( $this, 'register_button_hooks' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_filter( 'body_class', array( $this, 'body_class' ) );

		add_action( 'woocommerce_before_checkout_form', array( $this, 'checkout_notice' ), 5 );
		add_filter( 'render_block_woocommerce/checkout', array( $this, 'checkout_block_notice' ) );
	}

	/**
	 * Hook the buttons into the product templates.
	 */
	public function register_button_hooks() {
		if ( wc_string_to_bool( Helper::get_option( 'single_enable' ) ) ) {
			$replace  = 'replace' === Helper::get_option( 'button_mode' );
			$position = ( ! $replace && 'before' === Helper::get_option( 'button_position' ) ) ? 'before' : 'after';

			add_action( "woocommerce_{$position}_add_to_cart_button", array( $this, 'single_button' ), 20 );
		}

		if ( wc_string_to_bool( Helper::get_option( 'loop_enable' ) ) ) {
			add_action( 'woocommerce_after_shop_loop_item', array( $this, 'loop_button' ), 15 );
		}
	}

	/**
	 * Output the button inside the add-to-cart form of the single product page.
	 */
	public function single_button() {
		global $product;

		if ( ! Helper::is_product_supported( $product ) ) {
			return;
		}

		// The Buy Now Button block is placed in the template, let it handle the button.
		if ( apply_filters( 'wcboost_buy_now_template_has_block', Blocks::current_template_has_block() ) ) {
			return;
		}

		$classes = array( 'wcboost-buy-now-button', 'button', 'alt' );

		if ( function_exists( 'wc_wp_theme_get_element_class_name' ) && wc_wp_theme_get_element_class_name( 'button' ) ) {
			$classes[] = wc_wp_theme_get_element_class_name( 'button' );
		}

		$classes = apply_filters( 'wcboost_buy_now_button_classes', $classes, $product, 'single' );

		$html = sprintf(
			'<button type="submit" name="%s" value="%d" class="%s">%s</button>',
			esc_attr( Handler::REQUEST_KEY ),
			esc_attr( $product->get_id() ),
			esc_attr( implode( ' ', array_filter( $classes ) ) ),
			esc_html( Helper::get_button_text( $product ) )
		);

		echo apply_filters( 'wcboost_buy_now_single_button_html', $html, $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Output the button on shop/archive pages. Only simple products can be bought without options.
	 */
	public function loop_button() {
		global $product;

		$show = Helper::is_product_supported( $product )
			&& $product->is_type( 'simple' )
			&& $product->is_purchasable()
			&& $product->is_in_stock();

		if ( ! apply_filters( 'wcboost_buy_now_show_loop_button', $show, $product ) ) {
			return;
		}

		$classes = apply_filters( 'wcboost_buy_now_button_classes', array( 'wcboost-buy-now-button', 'wcboost-buy-now-button--loop', 'button' ), $product, 'loop' );

		$html = sprintf(
			'<a href="%s" class="%s" rel="nofollow">%s</a>',
			esc_url( add_query_arg( Handler::REQUEST_KEY, $product->get_id(), $product->get_permalink() ) ),
			esc_attr( implode( ' ', array_filter( $classes ) ) ),
			esc_html( Helper::get_button_text( $product ) )
		);

		echo apply_filters( 'wcboost_buy_now_loop_button_html', $html, $product ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Register assets. The Buy Now Button block uses them too.
	 */
	public function register_assets() {
		$plugin = wcboost_buy_now();

		wp_register_style( 'wcboost-buy-now', $plugin->plugin_url( 'assets/css/buy-now.css' ), array(), WCBOOST_BUY_NOW_VERSION );
		wp_register_script( 'wcboost-buy-now', $plugin->plugin_url( 'assets/js/buy-now.js' ), array( 'jquery' ), WCBOOST_BUY_NOW_VERSION, true );
		wp_localize_script(
			'wcboost-buy-now',
			'wcboost_buy_now_params',
			array(
				'i18n_make_a_selection_text' => __( 'Please select some product options before buying this product.', 'wcboost-buy-now' ),
				'i18n_unavailable_text'      => __( 'Sorry, this product is unavailable. Please choose a different combination.', 'wcboost-buy-now' ),
			)
		);
	}

	/**
	 * Load assets.
	 */
	public function enqueue_scripts() {
		$single = wc_string_to_bool( Helper::get_option( 'single_enable' ) );
		$loop   = wc_string_to_bool( Helper::get_option( 'loop_enable' ) );

		if ( $single || $loop ) {
			wp_enqueue_style( 'wcboost-buy-now' );
		}

		if ( $single ) {
			wp_enqueue_script( 'wcboost-buy-now' );
		}
	}

	/**
	 * Body class for the "replace" button mode.
	 *
	 * @param array $classes Body classes.
	 * @return array
	 */
	public function body_class( $classes ) {
		if ( is_product() && wc_string_to_bool( Helper::get_option( 'single_enable' ) ) && 'replace' === Helper::get_option( 'button_mode' ) ) {
			$classes[] = 'wcboost-buy-now--replace';
		}

		return $classes;
	}

	/**
	 * Notice message on the checkout page during Buy Now.
	 *
	 * @return string
	 */
	protected function get_checkout_notice() {
		if ( ! wc_string_to_bool( Helper::get_option( 'checkout_notice' ) ) ) {
			return '';
		}

		$handler = wcboost_buy_now()->handler;

		if ( ! $handler->is_active() ) {
			return '';
		}

		$count = array_sum( wp_list_pluck( $handler->saved_cart()->get_saved_items(), 'quantity' ) );

		if ( ! $count ) {
			return '';
		}

		$message = sprintf(
			/* translators: %d: number of saved cart items */
			_n(
				'You are checking out with Buy Now. The other %d item in your cart is saved and will be waiting for you in the cart.',
				'You are checking out with Buy Now. The other %d items in your cart are saved and will be waiting for you in the cart.',
				$count,
				'wcboost-buy-now'
			),
			$count
		);

		return apply_filters( 'wcboost_buy_now_checkout_notice', $message, $count );
	}

	/**
	 * Notice on the classic checkout page.
	 */
	public function checkout_notice() {
		$message = $this->get_checkout_notice();

		if ( $message ) {
			wc_print_notice( esc_html( $message ), 'notice' );
		}
	}

	/**
	 * Notice on the Checkout block.
	 *
	 * @param string $content Block content.
	 * @return string
	 */
	public function checkout_block_notice( $content ) {
		$message = $this->get_checkout_notice();

		if ( ! $message ) {
			return $content;
		}

		$notice = sprintf(
			'<div class="wc-block-components-notice-banner is-info wcboost-buy-now-notice" role="status"><div class="wc-block-components-notice-banner__content">%s</div></div>',
			esc_html( $message )
		);

		return $notice . $content;
	}
}
