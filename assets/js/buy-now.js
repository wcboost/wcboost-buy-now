/* global wcboost_buy_now_params */
( function ( $ ) {
	'use strict';

	var params = window.wcboost_buy_now_params || {};

	/**
	 * Enable/disable the Buy Now button of a variations form.
	 *
	 * @param {jQuery}  $form       Variations form.
	 * @param {boolean} selected    Whether a variation is selected.
	 * @param {boolean} purchasable Whether the selected variation can be bought.
	 */
	function toggleVariationButton( $form, selected, purchasable ) {
		var $button = $form.find( '.wcboost-buy-now-button' );

		$button.toggleClass( 'disabled', ! selected || ! purchasable );
		$button.toggleClass( 'wc-variation-selection-needed', ! selected );
		$button.toggleClass( 'wc-variation-is-unavailable', selected && ! purchasable );
	}

	$( document.body )
		.on( 'show_variation', '.variations_form', function ( event, variation, purchasable ) {
			toggleVariationButton( $( this ), true, purchasable );
		} )
		.on( 'hide_variation reset_data', '.variations_form', function () {
			toggleVariationButton( $( this ), false, false );
		} );

	// Variation forms start without a selection.
	$( function () {
		$( '.variations_form' ).each( function () {
			var $form = $( this );

			if ( ! $form.find( 'input[name="variation_id"]' ).val() ) {
				toggleVariationButton( $form, false, false );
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

		if ( ! form ) {
			return;
		}

		event.preventDefault();
		event.stopPropagation();

		if ( $button.is( '.loading' ) ) {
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
