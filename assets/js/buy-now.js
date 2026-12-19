/* global wcboost_buy_now_params */
( function ( $ ) {
	'use strict';

	var params = window.wcboost_buy_now_params || {};

	/**
	 * Find the add-to-cart form of a product.
	 * Used by the Buy Now Button block, which can be placed outside of the form.
	 *
	 * @param {number|string} productId Product ID.
	 * @return {HTMLFormElement|null}
	 */
	function findProductForm( productId ) {
		var found = null;

		$( 'form.cart, form.variations_form' ).each( function () {
			var $form = $( this );

			if (
				String( $form.data( 'product_id' ) ) === String( productId ) ||
				$form.find( '[name="add-to-cart"]' ).filter( function () {
					return String( this.value ) === String( productId );
				} ).length
			) {
				found = this;
				return false;
			}
		} );

		return found;
	}

	/**
	 * Buy Now buttons that belong to a form: inside it, or blocks and shortcodes for the same product.
	 *
	 * @param {jQuery} $form Add-to-cart form.
	 * @return {jQuery}
	 */
	function getFormButtons( $form ) {
		var productId = $form.data( 'product_id' ) || $form.find( '[name="add-to-cart"]' ).val();
		var $buttons = $form.find( '.wcboost-buy-now-button' );

		if ( productId ) {
			$buttons = $buttons.add( 'button.wcboost-buy-now-button[data-product-id="' + productId + '"]' );
		}

		return $buttons;
	}

	/**
	 * Enable/disable the Buy Now buttons of a variations form.
	 *
	 * @param {jQuery}  $form       Variations form.
	 * @param {boolean} selected    Whether a variation is selected.
	 * @param {boolean} purchasable Whether the selected variation can be bought.
	 */
	function toggleVariationButtons( $form, selected, purchasable ) {
		var $buttons = getFormButtons( $form );

		$buttons.toggleClass( 'disabled', ! selected || ! purchasable );
		$buttons.toggleClass( 'wc-variation-selection-needed', ! selected );
		$buttons.toggleClass( 'wc-variation-is-unavailable', selected && ! purchasable );
	}

	$( document.body )
		.on( 'show_variation', '.variations_form', function ( event, variation, purchasable ) {
			toggleVariationButtons( $( this ), true, purchasable );
		} )
		.on( 'hide_variation reset_data', '.variations_form', function () {
			toggleVariationButtons( $( this ), false, false );
		} );

	// Variation forms start without a selection.
	$( function () {
		$( '.variations_form' ).each( function () {
			var $form = $( this );

			if ( ! $form.find( 'input[name="variation_id"]' ).val() ) {
				toggleVariationButtons( $form, false, false );
			}
		} );
	} );

	/**
	 * Submit the add-to-cart form natively.
	 * This bypasses the AJAX add-to-cart handlers that many themes attach to the product form.
	 */
	$( document ).on( 'click', 'button.wcboost-buy-now-button', function ( event ) {
		var $button = $( this );
		var form = this.form || $button.closest( 'form' ).get( 0 );

		if ( ! form && $button.data( 'product-id' ) ) {
			form = findProductForm( $button.data( 'product-id' ) );
		}

		event.preventDefault();
		event.stopPropagation();

		if ( $button.is( '.loading' ) ) {
			return;
		}

		// A block or shortcode without a form on the page: buy directly or open the product page.
		if ( ! form ) {
			if ( $button.data( 'fallback-url' ) ) {
				$button.addClass( 'loading' );
				window.location.href = $button.data( 'fallback-url' );
			}
			return;
		}

		if ( $button.is( '.disabled' ) ) {
			if ( $button.is( '.wc-variation-is-unavailable' ) ) {
				window.alert( params.i18n_unavailable_text );
			} else if ( $button.is( '.wc-variation-selection-needed' ) ) {
				window.alert( params.i18n_make_a_selection_text );
			}
			return;
		}

		if ( typeof form.reportValidity === 'function' && ! form.reportValidity() ) {
			return;
		}

		$( form ).find( 'input[type="hidden"][name="' + this.name + '"]' ).remove();
		$( '<input type="hidden" />' ).attr( 'name', this.name ).val( this.value ).appendTo( form );

		$button.addClass( 'loading' );
		$( document.body ).trigger( 'wcboost_buy_now_submit', [ $button, $( form ) ] );

		HTMLFormElement.prototype.submit.call( form );
	} );

	// Reset the button when the page is restored from the back/forward cache.
	$( window ).on( 'pageshow', function ( event ) {
		if ( event.originalEvent && event.originalEvent.persisted ) {
			$( '.wcboost-buy-now-button' ).removeClass( 'loading' );
			$( 'form input[type="hidden"][name="wcboost-buy-now"]' ).remove();
		}
	} );
} )( jQuery );
