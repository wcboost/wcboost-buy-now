/**
 * Buy Now with the Cart and Checkout blocks (Store API).
 */
const { BASE, loadIds, site, cart, addToCart, buyNow, orderId, createReporter } = require( './lib/helpers' );

async function placeOrder( page ) {
	await page.fill( '#email', 'jo@example.com' );
	for ( const prefix of [ 'shipping', 'billing' ] ) {
		if ( ! ( await page.isVisible( `#${ prefix }-first_name` ) ) ) continue;
		await page.fill( `#${ prefix }-first_name`, 'Jo' );
		await page.fill( `#${ prefix }-last_name`, 'Doe' );
		await page.fill( `#${ prefix }-address_1`, '1 Main St' );
		await page.fill( `#${ prefix }-city`, 'LA' );
		if ( await page.isVisible( `select#${ prefix }-state` ) ) await page.selectOption( `select#${ prefix }-state`, 'CA' );
		await page.fill( `#${ prefix }-postcode`, '90001' );
	}
	await page.waitForTimeout( 1500 ); // Let the Store API sync the address.
	const cod = await page.$( 'input[value="cod"]' );
	if ( cod ) await cod.check( { force: true } );
	await page.waitForTimeout( 800 );
	await page.click( '.wc-block-components-checkout-place-order-button' );
	await page.waitForURL( /order-received/, { timeout: 30000 } );
}

module.exports = async function ( browser ) {
	const t = createReporter( 'blocks' );
	const ids = loadIds();
	const newPage = async () => ( await browser.newContext() ).newPage();

	site( 'checkout-mode', 'blocks' );
	site( 'wcboost_buy_now_abandon_action', 'restore' );
	site( 'wcboost_buy_now_button_mode', 'add' );

	// Checkout block: only the Buy Now product, then the saved cart after the order.
	{
		const page = await newPage();
		await addToCart( page, ids.a, 2 );
		await buyNow( page, ids.b, ids );
		await page.waitForSelector( '.wc-block-components-order-summary-item .wc-block-components-product-name' );
		const names = await page.$$eval( '.wc-block-components-order-summary-item .wc-block-components-product-name', ( e ) => e.map( ( x ) => x.textContent ) );
		t.check( 'checkout block only contains the Buy Now product', names.length === 1 && names[ 0 ] === 'Bravo', names );
		t.check( 'checkout block notice shown', await page.isVisible( '.wcboost-buy-now-notice' ) );
		await placeOrder( page );
		await t.checkCart( 'saved cart restored after a block checkout order', page, { Alpha: 2 } );
		t.check( 'Store API Buy Now order is marked', site( 'order-meta-get', `${ orderId( page.url() ) } _wcboost_buy_now` ) === 'yes', page.url() );
	}

	// Store API add-item abandons Buy Now first.
	{
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await buyNow( page, ids.b, ids );
		const nonce = ( await page.request.get( `${ BASE }/?rest_route=/wc/store/v1/cart` ) ).headers().nonce;
		const res = await page.request.post( `${ BASE }/?rest_route=/wc/store/v1/cart/add-item`, {
			headers: { Nonce: nonce },
			data: { id: ids.c, quantity: 1 },
		} );
		t.check( 'Store API add-item succeeds', res.ok(), res.status() );
		await t.checkCart( 'saved cart restored, then the new product added', page, { Alpha: 1, Charlie: 1 } );
	}

	// Visiting the Cart block page abandons Buy Now.
	{
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await buyNow( page, ids.b, ids );
		await page.goto( `${ BASE }/?page_id=${ ids.cart }` );
		await page.waitForSelector( '.wc-block-cart-items__row .wc-block-components-product-name' );
		const rows = await page.$$eval( '.wc-block-cart-items__row .wc-block-components-product-name', ( e ) => e.map( ( x ) => x.textContent ) );
		t.check( 'cart block shows the restored cart', rows.length === 1 && rows[ 0 ] === 'Alpha', rows );
		await t.checkCart( 'cart contents restored', page, { Alpha: 1 } );
	}

	site( 'checkout-mode', 'classic' );

	return t.failures;
};
