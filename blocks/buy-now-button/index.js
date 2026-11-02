/**
 * Buy Now Button block - editor.
 *
 * Written without JSX so it runs without a build step.
 */
( function ( wp ) {
	'use strict';

	var el = wp.element.createElement;
	var Fragment = wp.element.Fragment;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var blockEditor = wp.blockEditor;
	var components = wp.components;
	var __ = wp.i18n.__;
	var apiFetch = wp.apiFetch;
	var decodeEntities = wp.htmlEntities.decodeEntities;

	var settings = window.wcboostBuyNowBlock || {};
	var defaultText = settings.defaultText || __( 'Buy now', 'wcboost-buy-now' );

	var icon = el(
		'svg',
		{ xmlns: 'http://www.w3.org/2000/svg', viewBox: '0 0 24 24', width: 24, height: 24, 'aria-hidden': true },
		el( 'path', {
			d: 'M3 4h2.2l2.4 10.2c.1.5.6.8 1.1.8h8.6c.5 0 .9-.3 1.1-.8L20.5 8H8.1l-.4-1.5H22l-2.3 8.4c-.4 1.3-1.6 2.1-2.9 2.1H8.7c-1.4 0-2.6-.9-2.9-2.3L3.9 5.5H3V4zm6 15.5a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zm8 0a1.5 1.5 0 1 1 0 3 1.5 1.5 0 0 1 0-3zM13 2l-2 4h2.5L12 10l4-5h-2.5L15 2h-2z',
		} )
	);

	function toOption( product ) {
		return { value: product.id, label: decodeEntities( product.name ) };
	}

	/**
	 * Searchable product dropdown using the public Store API.
	 */
	function ProductPicker( props ) {
		var value = props.value;
		var optionsState = useState( [] );
		var options = optionsState[ 0 ];
		var setOptions = optionsState[ 1 ];
		var searchState = useState( '' );
		var search = searchState[ 0 ];
		var setSearch = searchState[ 1 ];

		useEffect(
			function () {
				var active = true;
				var timer = setTimeout( function () {
					var path = '/wc/store/v1/products?per_page=20' + ( search ? '&search=' + encodeURIComponent( search ) : '' );
					apiFetch( { path: path } )
						.then( function ( products ) {
							if ( active ) {
								setOptions( function ( current ) {
									var selected = current.filter( function ( option ) {
										return option.value === value;
									} );
									var fresh = products.map( toOption ).filter( function ( option ) {
										return option.value !== value;
									} );
									return selected.concat( fresh );
								} );
							}
						} )
						.catch( function () {} );
				}, 300 );

				return function () {
					active = false;
					clearTimeout( timer );
				};
			},
			[ search ]
		);

		// Make sure the selected product has a label.
		useEffect(
			function () {
				var known = options.some( function ( option ) {
					return option.value === value;
				} );

				if ( ! value || known ) {
					return;
				}

				apiFetch( { path: '/wc/store/v1/products/' + value } )
					.then( function ( product ) {
						setOptions( function ( current ) {
							return [ toOption( product ) ].concat( current );
						} );
					} )
					.catch( function () {} );
			},
			[ value ]
		);

		return el( components.ComboboxControl, {
			__nextHasNoMarginBottom: true,
			__next40pxDefaultSize: true,
			label: __( 'Product', 'wcboost-buy-now' ),
			help: __( 'Leave empty to use the current product, eg. in the single product template or inside a Product Collection.', 'wcboost-buy-now' ),
			value: value || null,
			options: options,
			onFilterValueChange: setSearch,
			onChange: function ( newValue ) {
				props.onChange( newValue ? parseInt( newValue, 10 ) : undefined );
			},
		} );
	}

	function Edit( props ) {
		var attributes = props.attributes;
		var setAttributes = props.setAttributes;
		var context = props.context || {};
		var hasContextProduct = 'product' === context.postType && !! context.postId;

		var blockProps = blockEditor.useBlockProps( {
			className: [
				'wcboost-buy-now-button',
				'wcboost-buy-now-button--block',
				'wp-element-button',
				attributes.isFullWidth ? 'is-full-width' : '',
			].join( ' ' ),
		} );

		return el(
			Fragment,
			null,
			el(
				blockEditor.InspectorControls,
				null,
				el(
					components.PanelBody,
					{ title: __( 'Settings', 'wcboost-buy-now' ) },
					el( ProductPicker, {
						value: attributes.productId,
						onChange: function ( productId ) {
							setAttributes( { productId: productId } );
						},
					} ),
					! attributes.productId && ! hasContextProduct
						? el(
								'p',
								{ className: 'components-base-control__help' },
								__( 'Without a product, the button only shows where a current product exists.', 'wcboost-buy-now' )
						  )
						: null,
					el(
						'div',
						{ style: { marginTop: '16px' } },
						el( components.ToggleControl, {
							__nextHasNoMarginBottom: true,
							label: __( 'Full width', 'wcboost-buy-now' ),
							checked: !! attributes.isFullWidth,
							onChange: function ( isFullWidth ) {
								setAttributes( { isFullWidth: isFullWidth } );
							},
						} )
					)
				)
			),
			el(
				'div',
				blockProps,
				el( blockEditor.RichText, {
					tagName: 'span',
					identifier: 'text',
					'aria-label': __( 'Button text', 'wcboost-buy-now' ),
					placeholder: defaultText,
					value: attributes.text,
					allowedFormats: [ 'core/bold', 'core/italic' ],
					withoutInteractiveFormatting: true,
					onChange: function ( text ) {
						setAttributes( { text: text } );
					},
				} )
			)
		);
	}

	wp.blocks.registerBlockType( 'wcboost/buy-now-button', {
		icon: icon,
		edit: Edit,
		save: function () {
			return null;
		},
	} );
} )( window.wp );
