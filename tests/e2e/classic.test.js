/**
 * Buy Now with the classic (shortcode) cart and checkout.
 */
const { BASE, loadIds, site, cart, addToCart, buyNow, login, receivedOrderId, restoreNotice, createReporter } = require( './lib/helpers' );

async function reviewItems( page ) {
	await page.waitForSelector( '#order_review .cart_item' );
	return page.$$eval( '#order_review .cart_item .product-name', ( els ) => els.map( ( e ) => e.textContent.replace( /\s+/g, ' ' ).trim() ) );
}

async function waitForCheckoutIdle( page ) {
	await page.waitForSelector( '.blockUI', { state: 'detached' } ).catch( () => {} );
}

async function placeOrder( page ) {
	const fields = { first_name: 'Jo', last_name: 'Doe', address_1: '1 Main St', city: 'LA', postcode: '90001', phone: '5555555', email: 'jo@example.com' };
	for ( const [ key, value ] of Object.entries( fields ) ) {
		if ( await page.isVisible( `#billing_${ key }` ) ) await page.fill( `#billing_${ key }`, value );
	}
	await waitForCheckoutIdle( page );
	await page.check( '#payment_method_cod' );
	await waitForCheckoutIdle( page );
	await page.click( '#place_order' );
}

module.exports = async function ( browser ) {
	const t = createReporter( 'classic' );
	const ids = loadIds();
	const newPage = async () => ( await browser.newContext() ).newPage();

	site( 'checkout-mode', 'classic' );
	site( 'wcboost_buy_now_abandon_action', 'restore' );
	site( 'wcboost_buy_now_button_mode', 'add' );
	site( 'wcboost_buy_now_loop_enable', 'no' );

	// Leaving the checkout restores the saved cart (restore mode).
	{
		const page = await newPage();
		await addToCart( page, ids.a, 2 );
		await buyNow( page, ids.b, ids );
		const review = await reviewItems( page );
		t.check( 'checkout only contains the Buy Now product', review.length === 1 && review[ 0 ].startsWith( 'Bravo' ), review );
		const html = await page.content();
		t.check( 'checkout notice mentions the saved items', /other 2 items/.test( html ) );
		t.check( 'no "added to your cart" message', ! /has been added to your cart/.test( html ) );
		await t.checkCart( 'reading the cart via REST does not end Buy Now', page, { Bravo: 1 } );
		await page.goto( `${ BASE }/?post_type=product` );
		t.check( 'restore notice after leaving checkout', 'Your 2 saved items are back in your cart.' === await restoreNotice( page ), await restoreNotice( page ) );
		await t.checkCart( 'saved cart restored after leaving checkout', page, { Alpha: 2 } );
		await page.goto( `${ BASE }/?post_type=product` );
		t.check( 'restore notice shown only once', '' === await restoreNotice( page ) );
	}

	// The restore notice can be turned off.
	site( 'wcboost_buy_now_restore_notice', 'no' );
	{
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await buyNow( page, ids.b, ids );
		await page.goto( `${ BASE }/?post_type=product` );
		t.check( 'no restore notice when turned off', '' === await restoreNotice( page ) );
		await t.checkCart( 'saved cart still restored with the notice off', page, { Alpha: 1 } );
	}
	site( 'wcboost_buy_now_restore_notice', 'yes' );

	// Merge mode keeps the Buy Now product.
	site( 'wcboost_buy_now_abandon_action', 'merge' );
	{
		const page = await newPage();
		await addToCart( page, ids.a, 2 );
		await addToCart( page, ids.b, 1 );
		await buyNow( page, ids.b, ids );
		await page.goto( `${ BASE }/?page_id=${ ids.cart }` );
		await t.checkCart( 'merge mode keeps the Buy Now product (quantities combined)', page, { Alpha: 2, Bravo: 2 } );
	}
	site( 'wcboost_buy_now_abandon_action', 'restore' );

	// Placing the order restores the saved cart without the bought product.
	{
		const page = await newPage();
		await addToCart( page, ids.a, 3 );
		await buyNow( page, ids.b, ids );
		await placeOrder( page );
		await page.waitForURL( /order-received/ );
		t.check( 'Buy Now order marked with order meta', site( 'order-meta', receivedOrderId( page ) ) === 'yes', page.url() );
		let notice = await restoreNotice( page );
		await t.checkCart( 'saved cart restored after the order', page, { Alpha: 3 } );
		await page.goto( `${ BASE }/?post_type=product` );
		notice = notice || ( await restoreNotice( page ) );
		t.check( 'restore notice after the order (thank-you page or next page)', 'Your 3 saved items are back in your cart.' === notice, notice );
		await t.checkCart( 'cart still correct after browsing on', page, { Alpha: 3 } );
	}

	// A regular checkout order is not marked as a Buy Now order.
	{
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await page.goto( `${ BASE }/?page_id=${ ids.checkout }` );
		await placeOrder( page );
		await page.waitForURL( /order-received/ );
		t.check( 'regular order has no Buy Now order meta', site( 'order-meta', receivedOrderId( page ) ) === '', page.url() );
	}

	// Variable product.
	{
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await page.goto( `${ BASE }/?p=${ ids.v }` );
		await page.waitForTimeout( 300 );
		t.check( 'button disabled until a variation is selected', await page.$eval( '.wcboost-buy-now-button', ( b ) => b.classList.contains( 'disabled' ) ) );
		let alerted = '';
		page.once( 'dialog', ( d ) => {
			alerted = d.message();
			d.dismiss();
		} );
		await page.click( '.wcboost-buy-now-button' );
		await page.waitForTimeout( 300 );
		t.check( 'alert when no variation is selected', /select some product options/.test( alerted ), alerted );
		await page.selectOption( 'select#size', 'L' );
		await page.waitForFunction( () => ! document.querySelector( '.wcboost-buy-now-button' ).classList.contains( 'disabled' ) );
		await Promise.all( [ page.waitForURL( new RegExp( `page_id=${ ids.checkout }` ) ), page.click( '.wcboost-buy-now-button' ) ] );
		const review = await reviewItems( page );
		t.check( 'checkout contains the selected variation', review.length === 1 && /Shirt/.test( review[ 0 ] ) && /L/.test( review[ 0 ] ), review );
		await page.goto( BASE + '/' );
		await t.checkCart( 'saved cart restored after variation Buy Now', page, { Alpha: 1 } );
	}

	// A failed add-to-cart leaves the cart untouched.
	{
		const page = await newPage();
		await addToCart( page, ids.a, 2 );
		await page.goto( `${ BASE }/?p=${ ids.v }&wcboost-buy-now=${ ids.v }` );
		t.check( 'stays on the product page', ! page.url().includes( `page_id=${ ids.checkout }` ), page.url() );
		t.check( 'WooCommerce error is shown', /choose product options|select some product options/i.test( await page.content() ) );
		await t.checkCart( 'cart untouched', page, { Alpha: 2 } );
	}

	// Cart changed in another tab: the stale checkout is refused, then refreshed.
	{
		const context = await browser.newContext();
		const tab1 = await context.newPage();
		await addToCart( tab1, ids.a, 1 );
		await buyNow( tab1, ids.b, ids );
		await reviewItems( tab1 );
		const tab2 = await context.newPage();
		await tab2.goto( `${ BASE }/?post_type=product` );
		await placeOrder( tab1 );
		const error = await tab1.waitForSelector( '.woocommerce-error, .wc-block-components-notice-banner.is-error' );
		t.check( 'stale checkout refused', /cart has changed/.test( await error.textContent() ) );
		await tab1.waitForFunction( () => document.querySelectorAll( '#order_review .cart_item' ).length === 1 && /Alpha/.test( document.querySelector( '#order_review' ).textContent ) );
		t.check( 'order review refreshed to the current cart', true );
		await waitForCheckoutIdle( tab1 );
		await tab1.click( '#place_order' );
		await tab1.waitForURL( /order-received/ );
		t.check( 'second attempt places the order', true );
	}

	// Adding another product via AJAX abandons Buy Now first.
	{
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await buyNow( page, ids.b, ids );
		const res = await page.request.post( `${ BASE }/?wc-ajax=add_to_cart`, { form: { product_id: ids.c, quantity: 1 } } );
		t.check( 'AJAX add to cart succeeds', res.ok() );
		await t.checkCart( 'saved cart restored, then the new product added', page, { Alpha: 1, Charlie: 1 } );
	}

	// Prefetch requests and checkout reloads don't end Buy Now.
	{
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await buyNow( page, ids.b, ids );
		await page.request.get( `${ BASE }/?post_type=product`, { headers: { 'Sec-Purpose': 'prefetch' } } );
		await t.checkCart( 'prefetch request ignored', page, { Bravo: 1 } );
		await page.goto( `${ BASE }/?page_id=${ ids.checkout }` );
		t.check( 'checkout reload keeps Buy Now', ( await reviewItems( page ) ).length === 1 );
	}

	// A second Buy Now while one is in progress keeps the original cart.
	{
		const page = await newPage();
		await addToCart( page, ids.a, 2 );
		await buyNow( page, ids.b, ids );
		await page.goto( `${ BASE }/?wcboost-buy-now=${ ids.c }` );
		await page.waitForURL( new RegExp( `page_id=${ ids.checkout }` ) );
		await t.checkCart( 'second Buy Now has only the new product', page, { Charlie: 1 } );
		t.check( 'no restore notice on a chained Buy Now checkout', '' === await restoreNotice( page ), await restoreNotice( page ) );
		await page.goto( `${ BASE }/?post_type=product` );
		await t.checkCart( 'original cart intact after chained Buy Now', page, { Alpha: 2 } );
	}

	// Logging in during checkout: the account cart goes into the saved cart, not the checkout.
	{
		site( 'reset-customer' );
		const account = await newPage();
		await login( account );
		await addToCart( account, ids.c, 1 );
		await t.checkCart( 'account cart has Charlie', account, { Charlie: 1 } );

		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await buyNow( page, ids.b, ids );
		await login( page, 'customer', `${ BASE }/?page_id=${ ids.checkout }` );
		const review = await reviewItems( page );
		t.check( 'checkout still only has the Buy Now product after login', review.length === 1 && /Bravo/.test( review[ 0 ] ), review );
		await placeOrder( page );
		await page.waitForURL( /order-received/ );
		await t.checkCart( 'guest cart and account cart restored after the order', page, { Alpha: 1, Charlie: 1 } );
	}

	// Grouped product, replace mode, external product.
	site( 'wcboost_buy_now_button_mode', 'replace' );
	{
		const page = await newPage();
		await page.goto( `${ BASE }/?p=${ ids.g }` );
		t.check( 'replace mode hides Add to cart', ! ( await page.isVisible( 'button.single_add_to_cart_button' ) ) );
		t.check( 'replace mode shows Buy Now', await page.isVisible( 'button.wcboost-buy-now-button' ) );
		const qtys = await page.$$( 'input.qty' );
		await qtys[ 0 ].fill( '1' );
		await qtys[ 1 ].fill( '2' );
		await Promise.all( [ page.waitForURL( new RegExp( `page_id=${ ids.checkout }` ) ), page.click( '.wcboost-buy-now-button' ) ] );
		await t.checkCart( 'grouped product Buy Now', page, { Alpha: 1, Bravo: 2 } );
		await page.goto( `${ BASE }/?p=${ ids.e }` );
		t.check( 'no button on external products', ! ( await page.$( '.wcboost-buy-now-button' ) ) );
	}
	site( 'wcboost_buy_now_button_mode', 'add' );

	// Shop page button.
	site( 'wcboost_buy_now_loop_enable', 'yes' );
	{
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await page.goto( `${ BASE }/?post_type=product` );
		const count = await page.$$eval( 'a.wcboost-buy-now-button', ( a ) => a.length );
		t.check( 'shop buttons only for simple products', count === 3, count );
		await Promise.all( [
			page.waitForURL( new RegExp( `page_id=${ ids.checkout }` ) ),
			page.click( `a.wcboost-buy-now-button[href*="wcboost-buy-now=${ ids.b }"]` ),
		] );
		await t.checkCart( 'shop page Buy Now', page, { Bravo: 1 } );
	}
	site( 'wcboost_buy_now_loop_enable', 'no' );

	// "Disable Buy Now" on the product edit screen.
	site( 'wcboost_buy_now_loop_enable', 'yes' );
	try {
		{
			const page = await newPage();
			await login( page, 'admin' );
			await page.goto( `${ BASE }/wp-admin/post.php?post=${ ids.b }&action=edit` );
			await page.check( '#_wcboost_buy_now_disabled' );
			await Promise.all( [ page.waitForURL( /message=/ ), page.click( '#publish' ) ] );
			t.check( 'edit screen saves Disable Buy Now', site( 'product-meta', `${ ids.b } _wcboost_buy_now_disabled` ) === 'yes' );
			t.check( 'Disable Buy Now stays checked after saving', await page.isChecked( '#_wcboost_buy_now_disabled' ) );
			await page.goto( `${ BASE }/wp-admin/post.php?post=${ ids.e }&action=edit` );
			t.check( 'no Disable Buy Now checkbox for external products', ! ( await page.isVisible( '#_wcboost_buy_now_disabled' ) ) );
			await page.goto( `${ BASE }/wp-admin/post.php?post=${ ids.g }&action=edit` );
			t.check( 'Disable Buy Now checkbox for grouped products', await page.isVisible( '#_wcboost_buy_now_disabled' ) );
			t.check( 'no price field for grouped products', ! ( await page.isVisible( '#_regular_price' ) ) );
			await page.check( '#_wcboost_buy_now_disabled' );
			await Promise.all( [ page.waitForURL( /message=/ ), page.click( '#publish' ) ] );
			await page.goto( `${ BASE }/?p=${ ids.g }` );
			t.check( 'no button on a disabled grouped product', ( await page.$$( '.wcboost-buy-now-button' ) ).length === 0 );
			site( 'product-meta-delete', `${ ids.g } _wcboost_buy_now_disabled` );
		}

		{
			const page = await newPage();
			await page.goto( `${ BASE }/?p=${ ids.b }` );
			t.check( 'no button on the page of a disabled product', ( await page.$$( '.wcboost-buy-now-button' ) ).length === 0 );
			await page.goto( `${ BASE }/?p=${ ids.a }` );
			t.check( 'other products keep the button', ( await page.$$( '.wcboost-buy-now-button' ) ).length === 1 );
			await page.goto( `${ BASE }/?post_type=product` );
			const hrefs = await page.$$eval( 'a.wcboost-buy-now-button', ( a ) => a.map( ( e ) => e.getAttribute( 'href' ) ) );
			t.check( 'no shop button for a disabled product', hrefs.length === 2 && ! hrefs.some( ( h ) => h.includes( `wcboost-buy-now=${ ids.b }` ) ), hrefs );

			await addToCart( page, ids.a, 1 );
			await page.goto( `${ BASE }/?p=${ ids.b }&wcboost-buy-now=${ ids.b }` );
			t.check( 'a Buy Now link to a disabled product does not go to the checkout', ! new RegExp( `page_id=${ ids.checkout }` ).test( page.url() ), page.url() );
			await t.checkCart( 'a Buy Now link to a disabled product leaves the cart alone', page, { Alpha: 1 } );
		}

		{
			const page = await newPage();
			await login( page, 'admin' );
			await page.goto( `${ BASE }/wp-admin/post.php?post=${ ids.b }&action=edit` );
			await page.uncheck( '#_wcboost_buy_now_disabled' );
			await Promise.all( [ page.waitForURL( /message=/ ), page.click( '#publish' ) ] );
			t.check( 'unchecking Disable Buy Now removes the meta', site( 'product-meta', `${ ids.b } _wcboost_buy_now_disabled` ) === '' );
		}
	} finally {
		site( 'product-meta-delete', `${ ids.b } _wcboost_buy_now_disabled` );
		site( 'wcboost_buy_now_loop_enable', 'no' );
	}

	// Variations follow their parent product.
	site( 'product-meta', `${ ids.v } _wcboost_buy_now_disabled yes` );
	try {
		const page = await newPage();
		await page.goto( `${ BASE }/?p=${ ids.v }` );
		t.check( 'no button on a disabled variable product', ( await page.$$( '.wcboost-buy-now-button' ) ).length === 0 );
	} finally {
		site( 'product-meta-delete', `${ ids.v } _wcboost_buy_now_disabled` );
	}

	// Products in an excluded category. Bravo and the variable Shirt are in it.
	const excludedCategory = site( 'product-category', `${ ids.b } Excluded` );
	site( 'product-category', `${ ids.v } Excluded` );
	site( 'wcboost_buy_now_loop_enable', 'yes' );
	try {
		{
			const page = await newPage();
			await page.goto( `${ BASE }/?p=${ ids.b }` );
			t.check( 'a category that is not excluded keeps the button', ( await page.$$( '.wcboost-buy-now-button' ) ).length === 1 );
		}

		site( 'excluded-categories', excludedCategory );
		{
			const page = await newPage();
			await page.goto( `${ BASE }/?p=${ ids.b }` );
			t.check( 'product page loads for a product in an excluded category', await page.isVisible( 'button.single_add_to_cart_button' ) );
			t.check( 'no button on the page of a product in an excluded category', ( await page.$$( '.wcboost-buy-now-button' ) ).length === 0 );
			await page.goto( `${ BASE }/?p=${ ids.v }` );
			t.check( 'no button on a variable product in an excluded category', ( await page.$$( '.wcboost-buy-now-button' ) ).length === 0 );
			await page.goto( `${ BASE }/?p=${ ids.a }` );
			t.check( 'products outside the excluded category keep the button', ( await page.$$( '.wcboost-buy-now-button' ) ).length === 1 );
			await page.goto( `${ BASE }/?post_type=product` );
			const hrefs = await page.$$eval( 'a.wcboost-buy-now-button', ( a ) => a.map( ( e ) => e.getAttribute( 'href' ) ) );
			t.check( 'no shop button for a product in an excluded category', hrefs.length === 2 && ! hrefs.some( ( h ) => h.includes( `wcboost-buy-now=${ ids.b }` ) ), hrefs );

			await addToCart( page, ids.a, 1 );
			await page.goto( `${ BASE }/?wcboost-buy-now=${ ids.b }` );
			t.check( 'a Buy Now link to a product in an excluded category does not go to the checkout', ! new RegExp( `page_id=${ ids.checkout }` ).test( page.url() ), page.url() );
			await t.checkCart( 'a Buy Now link to a product in an excluded category leaves the cart alone', page, { Alpha: 1 } );
			// The link of a variation is a complete request, so only the exclusion can stop it.
			if ( ids.vl ) {
				await page.goto( site( 'buy-now-url', `${ ids.vl }` ) );
				t.check( 'a Buy Now link to a variation in an excluded category does not go to the checkout', ! new RegExp( `page_id=${ ids.checkout }` ).test( page.url() ), page.url() );
				await t.checkCart( 'a Buy Now link to a variation in an excluded category leaves the cart alone', page, { Alpha: 1 } );
			}
		}
	} finally {
		site( 'excluded-categories' );
		site( 'product-category-delete', excludedCategory );
		site( 'wcboost_buy_now_loop_enable', 'no' );
	}

	// Buy Now links from Helper::get_buy_now_url(): a simple product with a quantity, and a variation.
	if ( ids.vs && ids.vl && ids.capany ) {
		{
			const page = await newPage();
			await addToCart( page, ids.a, 1 );
			await page.goto( site( 'buy-now-url', `${ ids.b } 2` ) );
			t.check( 'simple product link goes to the checkout', new RegExp( `page_id=${ ids.checkout }` ).test( page.url() ), page.url() );
			await t.checkCart( 'simple product link bought the quantity', page, { Bravo: 2 } );
			await page.goto( `${ BASE }/?post_type=product` );
			await t.checkCart( 'saved cart restored after a link', page, { Alpha: 1 } );
		}

		{
			const page = await newPage();
			await addToCart( page, ids.a, 1 );
			await page.goto( site( 'buy-now-url', `${ ids.vl } 2` ) );
			t.check( 'variation link goes to the checkout', new RegExp( `page_id=${ ids.checkout }` ).test( page.url() ), page.url() );
			const review = await reviewItems( page );
			t.check( 'variation link bought that variation', 1 === review.length && /Shirt/.test( review[ 0 ] ) && /\bL\b/.test( review[ 0 ] ), review );
			const items = await cart( page );
			t.check( 'variation link bought the quantity', 1 === Object.keys( items ).length && 2 === Object.values( items )[ 0 ], items );
			await page.goto( `${ BASE }/?post_type=product` );
			await t.checkCart( 'saved cart restored after a variation link', page, { Alpha: 1 } );
		}

		// "Any Color": the link can't choose the color, so the customer does it on the product page.
		{
			const page = await newPage();
			await addToCart( page, ids.a, 1 );
			await page.goto( site( 'buy-now-url', `${ ids.capany }` ) );
			t.check( '"Any" variation link stays on the product page', await page.isVisible( 'form.variations_form' ), page.url() );
			t.check( '"Any" variation link shows the WooCommerce error', /Color is a required field/.test( await page.textContent( 'body' ) ) );
			await t.checkCart( 'cart unchanged after an "Any" variation link', page, { Alpha: 1 } );
			t.check( '"Any" variation link keeps the size of the variation', 'L' === await page.inputValue( 'select[name="attribute_size"]' ) );
			await page.selectOption( 'select[name="attribute_color"]', 'Red' );
			await page.waitForSelector( '.wcboost-buy-now-button:not(.disabled)' );
			await Promise.all( [
				page.waitForURL( new RegExp( `page_id=${ ids.checkout }` ) ),
				page.click( 'button.wcboost-buy-now-button' ),
			] );
			const review = await reviewItems( page );
			t.check( 'Buy Now works after choosing the "Any" attribute', 1 === review.length && /Cap/.test( review[ 0 ] ) && /Red/.test( review[ 0 ] ), review );
		}
	} else {
		t.check( 'ids.json has variation IDs (run "npm run setup" again)', false );
	}

	// "Buy Now orders" filter on the Orders screen, with HPOS and with the legacy posts storage.
	for ( const storage of [ 'hpos', 'legacy' ] ) {
		site( 'order-storage', storage );
		try {
			const page = await newPage();
			await buyNow( page, ids.b, ids );
			await placeOrder( page );
			await page.waitForURL( /order-received/ );
			const buyNowOrder = receivedOrderId( page );

			await addToCart( page, ids.a, 1 );
			await page.goto( `${ BASE }/?page_id=${ ids.checkout }` );
			await placeOrder( page );
			await page.waitForURL( /order-received/ );
			const normalOrder = receivedOrderId( page );

			const admin = await newPage();
			await login( admin, 'admin' );
			const listUrl = 'hpos' === storage ? `${ BASE }/wp-admin/admin.php?page=wc-orders` : `${ BASE }/wp-admin/edit.php?post_type=shop_order`;
			const listed = async () => admin.$$eval( 'a.order-view', ( links ) => links.map( ( a ) => ( /(?:post|id)=(\d+)/.exec( a.getAttribute( 'href' ) ) || [] )[ 1 ] ) );
			await admin.goto( listUrl );
			t.check( `[${ storage }] Orders screen has the Buy Now filter`, await admin.isVisible( 'select#filter-by-wcboost-buy-now' ) );
			const all = await listed();
			t.check( `[${ storage }] unfiltered list has both orders`, all.includes( buyNowOrder ) && all.includes( normalOrder ), { all, buyNowOrder, normalOrder } );
			await admin.selectOption( 'select#filter-by-wcboost-buy-now', 'yes' );
			await Promise.all( [ admin.waitForURL( /wcboost_buy_now=yes/ ), admin.click( '#post-query-submit, #order-query-submit, input[name="filter_action"]' ) ] );
			const filtered = await listed();
			t.check( `[${ storage }] filter shows only Buy Now orders`, filtered.includes( buyNowOrder ) && ! filtered.includes( normalOrder ), { filtered, buyNowOrder, normalOrder } );
			t.check( `[${ storage }] filter keeps its selection`, ( await admin.inputValue( 'select#filter-by-wcboost-buy-now' ) ) === 'yes' );
		} finally {
			site( 'order-storage', 'hpos' );
		}
	}

	return t.failures;
};
