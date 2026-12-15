/**
 * Buy Now links and the [wcboost_buy_now] shortcode.
 */
const { BASE, loadIds, site, addToCart, login, createReporter } = require( './lib/helpers' );

const checkoutUrl = ( ids ) => new RegExp( `page_id=${ ids.checkout }` );

async function reviewItems( page ) {
	await page.waitForSelector( '#order_review .cart_item' );
	return page.$$eval( '#order_review .cart_item', ( rows ) =>
		rows.map( ( r ) => ( {
			name: r.querySelector( '.product-name' ).textContent.replace( /\s+/g, ' ' ).trim(),
		} ) )
	);
}

module.exports = async function ( browser ) {
	const t = createReporter( 'links' );
	const ids = loadIds();
	const newPage = async () => ( await browser.newContext() ).newPage();

	if ( ! ids.vs || ! ids.vl ) {
		throw new Error( 'ids.json has no variation IDs. Run "npm run setup" again.' );
	}

	site( 'checkout-mode', 'classic' );
	site( 'wcboost_buy_now_abandon_action', 'restore' );

	// Links shown on the product edit screen.
	let simpleLink = '';
	let variationLinks = [];
	{
		const page = await newPage();
		await login( page, 'admin' );
		await page.goto( `${ BASE }/wp-admin/post.php?post=${ ids.b }&action=edit` );
		await page.click( '.wcboost_buy_now_tab a' );
		simpleLink = await page.inputValue( '#wcboost_buy_now_link' );
		t.check( 'product screen shows the Buy Now link', simpleLink.includes( `wcboost-buy-now=${ ids.b }` ), simpleLink );
		t.check( 'link field is read-only and not saved', await page.$eval( '#wcboost_buy_now_link', ( i ) => i.readOnly && ! i.name ) );
		const shortcode = await page.textContent( `#wcboost_buy_now_product_data code` );
		t.check( 'product screen shows the shortcode', shortcode === `[wcboost_buy_now id="${ ids.b }"]`, shortcode );

		await page.goto( `${ BASE }/wp-admin/post.php?post=${ ids.v }&action=edit` );
		await page.click( '.variations_tab a' );
		await page.waitForSelector( '.woocommerce_variation .wcboost-buy-now-link', { state: 'attached' } );
		variationLinks = await page.$$eval( '.woocommerce_variation .wcboost-buy-now-link', ( inputs ) => inputs.map( ( i ) => i.value ) );
		t.check( 'each variation shows its Buy Now link', variationLinks.length === 2 && variationLinks.every( ( l ) => /variation_id=\d+/.test( l ) && /attribute_size=/.test( l ) ), variationLinks );
	}

	// Simple product link, with a quantity.
	{
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await page.goto( simpleLink + '&quantity=2' );
		t.check( 'simple product link goes to the checkout', checkoutUrl( ids ).test( page.url() ), page.url() );
		await t.checkCart( 'link bought the product with the quantity', page, { Bravo: 2 } );
		await page.goto( `${ BASE }/?post_type=product` );
		await t.checkCart( 'saved cart restored after a link', page, { Alpha: 1 } );
	}

	// Variation link.
	{
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		const link = variationLinks.find( ( l ) => l.includes( `variation_id=${ ids.vl }` ) );
		await page.goto( link );
		t.check( 'variation link goes to the checkout', checkoutUrl( ids ).test( page.url() ), page.url() );
		const review = await reviewItems( page );
		t.check( 'variation link bought that variation', review.length === 1 && /Shirt/.test( review[ 0 ].name ) && /\bL\b/.test( review[ 0 ].name ), review );
		await page.goto( `${ BASE }/?post_type=product` );
		await t.checkCart( 'saved cart restored after a variation link', page, { Alpha: 1 } );
	}

	// Shortcode on a regular page.
	{
		const content = [
			`[wcboost_buy_now id="${ ids.b }" text="Shortcode buy" quantity="2" class="extra-class"]`,
			`[wcboost_buy_now id="${ ids.vs }"]`,
			`[wcboost_buy_now id="${ ids.v }"]`,
			`[wcboost_buy_now id="${ ids.e }"]`,
			'[wcboost_buy_now]',
		].join( '\n\n' );
		const pageId = site( 'block-page', content );
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await page.goto( `${ BASE }/?page_id=${ pageId }` );
		const links = await page.$$eval( 'a.wcboost-buy-now-button--shortcode', ( els ) => els.map( ( e ) => ( { text: e.textContent, href: e.getAttribute( 'href' ), cls: e.className } ) ) );
		t.check( 'shortcode renders for the simple product, the variation and the variable product only', links.length === 3, links );
		t.check( 'shortcode text and class', links[ 0 ] && links[ 0 ].text === 'Shortcode buy' && links[ 0 ].cls.includes( 'extra-class' ), links[ 0 ] );
		t.check( 'shortcode link has the quantity', links[ 0 ] && /quantity=2/.test( links[ 0 ].href ), links[ 0 ] );
		t.check( 'shortcode for a variation links to that variation', links[ 1 ] && links[ 1 ].href.includes( `variation_id=${ ids.vs }` ), links[ 1 ] );
		t.check( 'shortcode for a variable product links to its page', links[ 2 ] && ! /wcboost-buy-now=/.test( links[ 2 ].href ), links[ 2 ] );
		t.check( 'shortcode loads the stylesheet', ( await page.$$( 'link#wcboost-buy-now-css' ) ).length === 1 );
		await Promise.all( [ page.waitForURL( checkoutUrl( ids ) ), page.click( 'a.wcboost-buy-now-button--shortcode >> nth=0' ) ] );
		await t.checkCart( 'shortcode bought the product with its quantity', page, { Bravo: 2 } );
		await page.goto( `${ BASE }/?post_type=product` );
		await t.checkCart( 'saved cart restored after the shortcode', page, { Alpha: 1 } );

		// A disabled product renders nothing.
		site( 'product-meta', `${ ids.b } _wcboost_buy_now_disabled yes` );
		try {
			await page.goto( `${ BASE }/?page_id=${ pageId }` );
			const count = await page.$$eval( 'a.wcboost-buy-now-button--shortcode', ( els ) => els.length );
			t.check( 'shortcode renders nothing for a disabled product', count === 2, count );
		} finally {
			site( 'product-meta', `${ ids.b } _wcboost_buy_now_disabled` );
		}
	}

	// Shortcode on the product's own page: submits the add-to-cart form with its quantity.
	site( 'post-content', `${ ids.b } [wcboost_buy_now text="Description buy"]` );
	try {
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await page.goto( `${ BASE }/?p=${ ids.b }` );
		const button = await page.$eval( '.wcboost-buy-now-button--shortcode', ( e ) => ( { tag: e.tagName, type: e.getAttribute( 'type' ), text: e.textContent } ) ).catch( () => null );
		t.check( 'shortcode on its product page is a button', button && button.tag === 'BUTTON' && button.type === 'button' && button.text === 'Description buy', button );
		await page.fill( 'form.cart input.qty', '3' );
		await Promise.all( [ page.waitForURL( checkoutUrl( ids ) ), page.click( '.wcboost-buy-now-button--shortcode' ) ] );
		await t.checkCart( 'shortcode button used the form quantity', page, { Bravo: 3 } );
		await page.goto( `${ BASE }/?post_type=product` );
		await t.checkCart( 'saved cart restored', page, { Alpha: 1 } );
	} finally {
		site( 'post-content', `${ ids.b }` );
	}

	return t.failures;
};
