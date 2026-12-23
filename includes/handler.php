<?php
/**
 * Buy Now flow handler.
 *
 * Lifecycle of a Buy Now checkout:
 *
 * 1. Start     - The customer clicks "Buy now". The current cart is saved and emptied, then WooCommerce adds
 *                the product using its regular add-to-cart handler and we redirect to the checkout page.
 * 2. Complete  - The order is placed. The saved cart is put back, the Buy Now product is gone (it was bought).
 * 3. Abandon   - The customer leaves the checkout (visits another page or adds another product to the cart).
 *                The saved cart is put back and, depending on the settings, the Buy Now product is
 *                dropped or kept in the cart.
 *
 * @package WCBoost\BuyNow
 */

namespace WCBoost\BuyNow;

defined( 'ABSPATH' ) || exit;

/**
 * Handler class.
 */
class Handler {

	/**
	 * Request parameter that triggers Buy Now.
	 */
	const REQUEST_KEY = 'wcboost-buy-now';

	/**
	 * Checkout form field holding the Buy Now token.
	 */
	const TOKEN_FIELD = 'wcboost_buy_now_token';

	/**
	 * Order meta key marking orders placed through Buy Now.
	 */
	const ORDER_META = '_wcboost_buy_now';

	/**
	 * Saved cart storage.
	 *
	 * @var Saved_Cart
	 */
	protected $saved_cart;

	/**
	 * Whether the Buy Now product is being added in this request.
	 *
	 * @var bool
	 */
	protected $processing = false;

	/**
	 * Cart item keys added during this Buy Now request.
	 *
	 * @var array
	 */
	protected $added_items = array();

	/**
	 * Constructor.
	 *
	 * @param Saved_Cart $saved_cart Saved cart storage.
	 */
	public function __construct( Saved_Cart $saved_cart ) {
		$this->saved_cart = $saved_cart;

		// Start Buy Now. WooCommerce handles add-to-cart requests at priority 20.
		add_action( 'wp_loaded', array( $this, 'handle_request' ), 15 );

		// Abandon Buy Now when another product is added to the cart.
		add_filter( 'woocommerce_add_to_cart_validation', array( $this, 'abandon_before_add_to_cart' ), 1 );
		add_action( 'woocommerce_store_api_validate_add_to_cart', array( $this, 'abandon_before_store_api_add_to_cart' ), 1 );

		// Keep the persistent cart out of the Buy Now checkout when the customer logs in.
		add_action( 'woocommerce_load_cart_from_session', array( $this, 'protect_from_saved_cart_merge' ), 1 );

		// Complete or abandon Buy Now on page views. Runs after WooCommerce clears the cart after payment.
		add_action( 'template_redirect', array( $this, 'maybe_resolve' ), 99 );

		// Track the order.
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'record_order' ) );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'record_order' ) );

		// Make sure the classic checkout form is placing the cart the customer is looking at.
		add_action( 'woocommerce_review_order_before_submit', array( $this, 'checkout_token_field' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_checkout_token' ), 10, 2 );
	}

	/**
	 * Get the saved cart storage.
	 *
	 * @return Saved_Cart
	 */
	public function saved_cart() {
		return $this->saved_cart;
	}

	/**
	 * Whether a Buy Now checkout is in progress.
	 *
	 * @return bool
	 */
	public function is_active() {
		return $this->saved_cart->is_active();
	}

	/**
	 * Handle Buy Now requests.
	 */
	public function handle_request() {
		if ( ! function_exists( 'WC' ) || ! WC()->session || ! WC()->cart ) {
			return;
		}

		$this->saved_cart->maybe_recover();

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Same as WooCommerce's add-to-cart requests. Only checked with is_numeric() here.
		if ( empty( $_REQUEST[ self::REQUEST_KEY ] ) || ! is_numeric( wp_unslash( $_REQUEST[ self::REQUEST_KEY ] ) ) ) {
			return;
		}

		$this->start( absint( wp_unslash( $_REQUEST[ self::REQUEST_KEY ] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Start a Buy Now checkout.
	 *
	 * @param int $product_id Product ID.
	 */
	protected function start( $product_id ) {
		$product = wc_get_product( $product_id );

		if ( ! Helper::is_product_supported( $product ) ) {
			return;
		}

		// Simple products send the product ID with the clicked button, which is our button now.
		// phpcs:disable WordPress.Security.NonceVerification.Recommended
		if ( empty( $_REQUEST['add-to-cart'] ) ) {
			$_REQUEST['add-to-cart'] = $product_id;
		}
		// phpcs:enable

		// A previous Buy Now was not finished (eg. the customer used the browser Back button).
		if ( $this->is_active() ) {
			// No "items are back" notice: the cart is saved again right away.
			$this->resolve( 'abandoned', false );
		}

		$this->saved_cart->start();
		$this->processing  = true;
		$this->added_items = array();

		add_action( 'woocommerce_add_to_cart', array( $this, 'track_added_item' ) );
		add_filter( 'woocommerce_add_to_cart_redirect', array( $this, 'redirect_url' ), 9999 );
		add_filter( 'wc_add_to_cart_message_html', '__return_empty_string', 9999 );
		add_action( 'wp_loaded', array( $this, 'after_add_to_cart' ), 21 );

		do_action( 'wcboost_buy_now_started', $product );
	}

	/**
	 * Track the cart items added by Buy Now.
	 *
	 * @param string $cart_item_key Cart item key.
	 */
	public function track_added_item( $cart_item_key ) {
		if ( ! $this->processing ) {
			return;
		}

		$this->added_items[] = $cart_item_key;
		$this->saved_cart->update( 'items', array_values( array_unique( $this->added_items ) ) );
	}

	/**
	 * Redirect to the checkout page after adding the Buy Now product.
	 *
	 * @return string
	 */
	public function redirect_url() {
		return apply_filters( 'wcboost_buy_now_redirect_url', wc_get_checkout_url() );
	}

	/**
	 * Runs after WooCommerce's add-to-cart handler when it didn't redirect.
	 */
	public function after_add_to_cart() {
		if ( ! $this->processing ) {
			return;
		}

		$this->processing = false;

		remove_filter( 'wc_add_to_cart_message_html', '__return_empty_string', 9999 );

		// Added, but WooCommerce didn't redirect (eg. a notice of another plugin). Go to checkout anyway.
		if ( ! empty( $this->added_items ) ) {
			wp_safe_redirect( $this->redirect_url() );
			exit;
		}

		// The product couldn't be added. Put the cart back, the error notice tells the customer why.
		$this->saved_cart->restore( false );

		do_action( 'wcboost_buy_now_failed' );
	}

	/**
	 * Abandon Buy Now before another product is added to the cart.
	 *
	 * @param bool $passed Validation result.
	 * @return bool
	 */
	public function abandon_before_add_to_cart( $passed ) {
		if ( ! $this->processing && $this->is_active() ) {
			$this->resolve( 'abandoned' );
		}

		return $passed;
	}

	/**
	 * Abandon Buy Now before a product is added via the Store API (block themes, product blocks).
	 */
	public function abandon_before_store_api_add_to_cart() {
		if ( ! $this->processing && $this->is_active() ) {
			$this->resolve( 'abandoned' );
		}
	}

	/**
	 * When a customer logs in, WooCommerce merges their persistent cart into the current cart.
	 * During Buy Now, move those items into the saved cart instead so the checkout only has the Buy Now product.
	 */
	public function protect_from_saved_cart_merge() {
		if ( ! is_user_logged_in() || ! $this->is_active() ) {
			return;
		}

		$user_id = get_current_user_id();

		if ( ! get_user_meta( $user_id, '_woocommerce_load_saved_cart_after_login', true ) ) {
			return;
		}

		$persistent = get_user_meta( $user_id, '_woocommerce_persistent_cart_' . get_current_blog_id(), true );
		$items      = isset( $persistent['cart'] ) && is_array( $persistent['cart'] ) ? $persistent['cart'] : array();
		$state      = $this->saved_cart->get_state();

		// The persistent cart may already contain the Buy Now product.
		$items = array_diff_key( $items, array_flip( $state['items'] ) );

		$this->saved_cart->add_to_saved( $items );

		delete_user_meta( $user_id, '_woocommerce_load_saved_cart_after_login' );
	}

	/**
	 * Complete or abandon Buy Now on page views.
	 */
	public function maybe_resolve() {
		$state = $this->saved_cart->get_state();

		if ( ! $state ) {
			return;
		}

		if ( is_order_received_page() ) {
			if ( $this->is_buy_now_order( $this->get_received_order(), $state ) ) {
				$this->resolve( 'completed' );
			}
			return;
		}

		// The order went through, but the customer didn't see the thank-you page.
		if ( $state['order_id'] && $this->is_order_placed( wc_get_order( $state['order_id'] ) ) ) {
			$this->resolve( 'completed' );
			return;
		}

		if ( is_checkout() || ! $this->is_abandon_request() ) {
			return;
		}

		$this->resolve( 'abandoned' );
	}

	/**
	 * Finish the Buy Now checkout and put the saved cart back.
	 *
	 * @param string $reason      Either "completed" or "abandoned".
	 * @param bool   $show_notice Whether to tell the customer that the saved items are back.
	 */
	public function resolve( $reason, $show_notice = true ) {
		$state = $this->saved_cart->get_state();

		if ( ! $state ) {
			return;
		}

		$keep_item = false;

		if ( 'abandoned' === $reason ) {
			$keep_item = Helper::ABANDON_MERGE === Helper::get_option( 'abandon_action' );
		}

		$keep_item = (bool) apply_filters( 'wcboost_buy_now_keep_items', $keep_item, $reason, $state );

		$restored = $this->saved_cart->restore( $keep_item );

		if ( $show_notice ) {
			$this->add_restore_notice( $restored, $reason );
		}

		do_action( 'wcboost_buy_now_resolved', $reason, $state );
	}

	/**
	 * Tell the customer that their saved items are back in the cart.
	 *
	 * @param int    $count  Number of saved items back in the cart.
	 * @param string $reason Either "completed" or "abandoned".
	 */
	protected function add_restore_notice( $count, $reason ) {
		if ( $count < 1 || ! wc_string_to_bool( Helper::get_option( 'restore_notice' ) ) || ! function_exists( 'wc_add_notice' ) ) {
			return;
		}

		$message = sprintf(
			'<a href="%s" class="button wc-forward">%s</a> %s',
			esc_url( wc_get_cart_url() ),
			esc_html__( 'View cart', 'wcboost-buy-now' ),
			esc_html(
				sprintf(
					/* translators: %d: number of saved cart items */
					_n( 'Your %d saved item is back in your cart.', 'Your %d saved items are back in your cart.', $count, 'wcboost-buy-now' ),
					$count
				)
			)
		);

		/**
		 * Filters the notice shown when the saved cart is put back. Return an empty string to skip it.
		 *
		 * @param string $message Notice HTML.
		 * @param int    $count   Number of saved items back in the cart.
		 * @param string $reason  Either "completed" or "abandoned".
		 */
		$message = apply_filters( 'wcboost_buy_now_restore_notice', $message, $count, $reason );

		if ( $message && ! wc_has_notice( $message, 'notice' ) ) {
			wc_add_notice( $message, 'notice' );
		}
	}

	/**
	 * Record the order placed during Buy Now, and mark it with the `_wcboost_buy_now` order meta.
	 * Runs for the classic checkout (order ID) and the Checkout block (order object).
	 *
	 * @param int|\WC_Order $order Order ID or object.
	 */
	public function record_order( $order ) {
		if ( ! $this->is_active() ) {
			return;
		}

		$order = $order instanceof \WC_Order ? $order : wc_get_order( absint( $order ) );

		if ( ! $order ) {
			return;
		}

		$this->saved_cart->update( 'order_id', $order->get_id() );

		// Through the order object so it works with HPOS and the posts table alike.
		$order->update_meta_data( self::ORDER_META, 'yes' );
		$order->save();
	}

	/**
	 * Output the Buy Now token inside the checkout form.
	 * It is inside the payment fragment, which is refreshed together with the order review.
	 */
	public function checkout_token_field() {
		printf( '<input type="hidden" name="%s" value="%s" />', esc_attr( self::TOKEN_FIELD ), esc_attr( $this->get_token() ) );
	}

	/**
	 * Stop the checkout if the cart changed (Buy Now started or ended) after the form was rendered,
	 * eg. in another browser tab. Otherwise the customer could pay for items they didn't see.
	 *
	 * @param array     $data   Posted data.
	 * @param \WP_Error $errors Validation errors.
	 */
	public function validate_checkout_token( $data, $errors ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce is verified by WooCommerce.
		if ( ! isset( $_POST[ self::TOKEN_FIELD ] ) ) {
			return;
		}

		$posted = sanitize_text_field( wp_unslash( $_POST[ self::TOKEN_FIELD ] ) );
		// phpcs:enable

		if ( hash_equals( $this->get_token(), $posted ) ) {
			return;
		}

		$errors->add(
			'wcboost_buy_now_cart_changed',
			__( 'Your cart has changed since this page was loaded. Please review your order and try again.', 'wcboost-buy-now' )
		);

		// Ask the checkout script to refresh the order review.
		WC()->session->set( 'refresh_totals', true );
	}

	/**
	 * Token of the current Buy Now, or "none".
	 *
	 * @return string
	 */
	protected function get_token() {
		$state = $this->saved_cart->get_state();

		return $state ? $state['token'] : 'none';
	}

	/**
	 * Whether the current request is a regular page view that means the customer left the checkout.
	 *
	 * @return bool
	 */
	protected function is_abandon_request() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || wp_is_json_request() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return false;
		}

		if ( is_404() || is_feed() || is_robots() || is_favicon() || is_trackback() || is_embed() || is_customize_preview() ) {
			return false;
		}

		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? strtoupper( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) : 'GET';

		if ( 'HEAD' === $method || 'OPTIONS' === $method ) {
			return false;
		}

		// Speculative loading (prefetch/prerender) is not a real visit.
		foreach ( array( 'HTTP_SEC_PURPOSE', 'HTTP_PURPOSE', 'HTTP_X_PURPOSE', 'HTTP_X_MOZ' ) as $header ) {
			if ( isset( $_SERVER[ $header ] ) && false !== stripos( sanitize_text_field( wp_unslash( $_SERVER[ $header ] ) ), 'prefetch' ) ) {
				return false;
			}
		}

		// Pages customers may open from the checkout, often in a new tab.
		$excluded_pages = array_filter(
			array(
				wc_get_page_id( 'terms' ),
				(int) get_option( 'wp_page_for_privacy_policy' ),
			)
		);
		$excluded_pages = apply_filters( 'wcboost_buy_now_excluded_page_ids', $excluded_pages );

		if ( $excluded_pages && is_page( $excluded_pages ) ) {
			return false;
		}

		return (bool) apply_filters( 'wcboost_buy_now_is_abandon_request', true );
	}

	/**
	 * Get the order of the thank-you page.
	 *
	 * @return \WC_Order|false
	 */
	protected function get_received_order() {
		global $wp;

		$order_id = isset( $wp->query_vars['order-received'] ) ? absint( $wp->query_vars['order-received'] ) : 0;
		$order    = $order_id ? wc_get_order( $order_id ) : false;
		$key      = isset( $_GET['key'] ) ? wc_clean( wp_unslash( $_GET['key'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( ! $order || ! hash_equals( $order->get_order_key(), $key ) ) {
			return false;
		}

		return $order;
	}

	/**
	 * Whether the order is the one placed with Buy Now.
	 *
	 * @param \WC_Order|false $order Order object.
	 * @param array           $state Buy Now state.
	 * @return bool
	 */
	protected function is_buy_now_order( $order, $state ) {
		if ( ! $order ) {
			return false;
		}

		if ( $state['order_id'] ) {
			return (int) $state['order_id'] === $order->get_id();
		}

		// Not recorded (eg. created by an express payment button), accept orders created after Buy Now started.
		$created = $order->get_date_created();

		return $created && $created->getTimestamp() >= (int) $state['started'];
	}

	/**
	 * Whether the order went through (paid, or waiting for an offline payment).
	 *
	 * @param \WC_Order|false $order Order object.
	 * @return bool
	 */
	protected function is_order_placed( $order ) {
		if ( ! $order ) {
			return false;
		}

		return ! $order->has_status( array( 'pending', 'failed', 'cancelled', 'checkout-draft' ) );
	}
}
