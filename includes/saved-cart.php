<?php
/**
 * Saved cart storage.
 *
 * Keeps a snapshot of the customer's cart while a Buy Now checkout is in progress
 * and puts it back afterwards.
 *
 * @package WCBoost\BuyNow
 */

namespace WCBoost\BuyNow;

defined( 'ABSPATH' ) || exit;

/**
 * Saved cart class.
 */
class Saved_Cart {

	/**
	 * Session key holding the Buy Now state.
	 */
	const SESSION_KEY = 'wcboost_buy_now';

	/**
	 * User meta key prefix for the backup copy of logged-in customers.
	 */
	const META_KEY = '_wcboost_buy_now_state_';

	/**
	 * Get the current Buy Now state.
	 *
	 * @return array|null
	 */
	public function get_state() {
		if ( ! WC()->session ) {
			return null;
		}

		$state = WC()->session->get( self::SESSION_KEY );

		return is_array( $state ) && ! empty( $state['token'] ) ? $state : null;
	}

	/**
	 * Whether a Buy Now checkout is in progress.
	 *
	 * @return bool
	 */
	public function is_active() {
		return null !== $this->get_state();
	}

	/**
	 * Get the saved cart items.
	 *
	 * @return array
	 */
	public function get_saved_items() {
		$state = $this->get_state();

		return $state ? $state['cart'] : array();
	}

	/**
	 * Save the state.
	 *
	 * @param array $state State data.
	 */
	protected function save_state( $state ) {
		WC()->session->set( self::SESSION_KEY, $state );

		// Keep a backup for logged-in customers so the cart survives an expired session.
		if ( is_user_logged_in() ) {
			update_user_meta( get_current_user_id(), $this->get_meta_key(), $state );
		}
	}

	/**
	 * Update a field of the current state.
	 *
	 * @param string $key   Field name.
	 * @param mixed  $value Field value.
	 */
	public function update( $key, $value ) {
		$state = $this->get_state();

		if ( ! $state ) {
			return;
		}

		$state[ $key ] = $value;
		$this->save_state( $state );
	}

	/**
	 * Remove the state.
	 */
	public function clear() {
		if ( WC()->session ) {
			WC()->session->set( self::SESSION_KEY, null );
		}

		if ( is_user_logged_in() ) {
			delete_user_meta( get_current_user_id(), $this->get_meta_key() );
		}
	}

	/**
	 * Snapshot the current cart, then empty it.
	 *
	 * @return array The new state.
	 */
	public function start() {
		$cart = WC()->cart;

		$cart->get_cart(); // Make sure the cart is loaded.

		$state = array(
			'token'    => wp_generate_password( 16, false ),
			'cart'     => $cart->get_cart_for_session(),
			'coupons'  => $cart->get_applied_coupons(),
			'items'    => array(),
			'order_id' => 0,
			'started'  => time(),
		);

		// Keep the persistent cart intact, it will be overwritten once the Buy Now product is added.
		$cart->empty_cart( false );

		$this->save_state( $state );

		return $state;
	}

	/**
	 * Put the saved cart back.
	 *
	 * @param bool $keep_current Whether to keep the current cart items (the Buy Now items) in the restored cart.
	 * @return int Number of saved items (by quantity) that are back in the cart.
	 */
	public function restore( $keep_current = false ) {
		$state = $this->get_state();

		if ( ! $state || ! WC()->cart ) {
			return 0;
		}

		$cart = WC()->cart;
		$cart->get_cart(); // Make sure the cart is loaded.

		$items   = (array) $state['cart'];
		$coupons = (array) $state['coupons'];

		if ( $keep_current ) {
			$items   = self::merge_items( $items, $cart->get_cart_for_session() );
			$coupons = array_values( array_unique( array_merge( $coupons, $cart->get_applied_coupons() ) ) );
		}

		$items   = apply_filters( 'wcboost_buy_now_restore_cart_items', $items, $state, $keep_current );
		$coupons = apply_filters( 'wcboost_buy_now_restore_coupons', $coupons, $state, $keep_current );

		// Clear the state first so our own hooks don't react to the reload below.
		$this->clear();

		$session = WC()->session;
		$session->set( 'cart', $items );
		$session->set( 'applied_coupons', $coupons );
		$session->set( 'coupon_discount_totals', array() );
		$session->set( 'coupon_discount_tax_totals', array() );
		$session->set( 'removed_cart_contents', array() );
		$session->set( 'cart_totals', null );

		// Rebuild the cart from the session, this validates every item again.
		$cart->get_cart_from_session();

		foreach ( $cart->get_cart() as $key => $item ) {
			if ( $item['quantity'] > 1 && $item['data']->is_sold_individually() ) {
				$cart->set_quantity( $key, 1, false );
			}
		}

		$cart->calculate_totals();
		$cart->persistent_cart_update();

		do_action( 'wcboost_buy_now_cart_restored', $state, $keep_current );

		return self::count_restored_items( (array) $state['cart'], $cart->get_cart() );
	}

	/**
	 * Count the saved items that are back in the cart. Items that failed validation (deleted,
	 * out of stock) are not counted, and Buy Now items kept in the cart are not counted either.
	 *
	 * @param array $saved Saved cart items, keyed by cart item key.
	 * @param array $cart  Cart items after the restore, keyed by cart item key.
	 * @return int
	 */
	public static function count_restored_items( $saved, $cart ) {
		$count = 0;

		foreach ( $saved as $key => $item ) {
			if ( isset( $cart[ $key ]['quantity'], $item['quantity'] ) ) {
				$count += min( (int) $item['quantity'], (int) $cart[ $key ]['quantity'] );
			}
		}

		return $count;
	}

	/**
	 * Add items into the saved cart without touching the current cart.
	 *
	 * @param array $items Cart items in session format.
	 */
	public function add_to_saved( $items ) {
		$state = $this->get_state();

		if ( ! $state || empty( $items ) ) {
			return;
		}

		$state['cart'] = self::merge_items( $state['cart'], $items );
		$this->save_state( $state );
	}

	/**
	 * Restore the state from the user meta backup when the session lost it.
	 *
	 * @return bool True if the state was recovered.
	 */
	public function maybe_recover() {
		if ( ! is_user_logged_in() || ! WC()->session || $this->is_active() ) {
			return false;
		}

		$backup = get_user_meta( get_current_user_id(), $this->get_meta_key(), true );

		if ( ! is_array( $backup ) || empty( $backup['token'] ) ) {
			return false;
		}

		WC()->session->set( self::SESSION_KEY, $backup );

		return true;
	}

	/**
	 * Merge cart items. Items with the same key have their quantities combined.
	 *
	 * @param array $base  Base items.
	 * @param array $extra Items to merge in.
	 * @return array
	 */
	public static function merge_items( $base, $extra ) {
		$base = (array) $base;

		foreach ( (array) $extra as $key => $item ) {
			if ( isset( $base[ $key ] ) ) {
				$base[ $key ]['quantity'] += $item['quantity'];
			} else {
				$base[ $key ] = $item;
			}
		}

		return $base;
	}

	/**
	 * User meta key for the backup.
	 *
	 * @return string
	 */
	protected function get_meta_key() {
		return self::META_KEY . get_current_blog_id();
	}
}
