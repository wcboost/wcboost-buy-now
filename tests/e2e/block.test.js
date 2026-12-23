/**
 * The Buy Now Button block: in the single product template, on regular pages, and in the editor.
 */
const { BASE, loadIds, site, addToCart, login, createReporter } = require( './lib/helpers' );

const checkoutUrl = ( ids ) => new RegExp( `page_id=${ ids.checkout }` );

// The block theme note in WooCommerce > Settings > Products > Buy Now.
async function settingsNote( browser ) {
	const page = await ( await browser.newContext() ).newPage();
	await login( page, 'admin' );
	await page.goto( `${ BASE }/wp-admin/admin.php?page=wc-settings&tab=products&section=wcboost_buy_now` );
	const note = await page.$( '.wcboost-buy-now-site-editor-note' );
	const result = note ? { text: await note.textContent(), href: await note.$eval( 'a', ( a ) => a.href ) } : null;
	await page.context().close();
	return result;
}

module.exports = async function ( browser ) {
	const t = createReporter( 'block' );
	const ids = loadIds();
	const newPage = async () => ( await browser.newContext() ).newPage();

	site( 'checkout-mode', 'classic' );
	site( 'wcboost_buy_now_abandon_action', 'restore' );
	site( 'wcboost_buy_now_button_mode', 'add' );
	site( 'block-template', 'on' );

	try {
		// Block in the single product template: submits the product form with its quantity.
		{
			const page = await newPage();
			await addToCart( page, ids.a, 2 );
			await page.goto( `${ BASE }/?p=${ ids.b }` );
			const buttons = await page.$$eval( '.wcboost-buy-now-button', ( els ) => els.map( ( e ) => ( { block: e.classList.contains( 'wcboost-buy-now-button--block' ), inForm: !! e.closest( 'form' ) } ) ) );
			t.check( 'only the block button shows (automatic button skipped)', buttons.length === 1 && buttons[ 0 ].block && ! buttons[ 0 ].inForm, buttons );
			t.check( 'full width class applied', await page.$eval( '.wcboost-buy-now-button--block', ( e ) => e.classList.contains( 'is-full-width' ) ) );
			if ( process.env.SCREENSHOTS ) await page.screenshot( { path: `${ process.env.SCREENSHOTS }/template.png`, clip: { x: 560, y: 100, width: 600, height: 500 } } );
			await page.fill( 'form.cart input.qty', '3' );
			await Promise.all( [ page.waitForURL( checkoutUrl( ids ) ), page.click( '.wcboost-buy-now-button--block' ) ] );
			await t.checkCart( 'block button bought the product with the form quantity', page, { Bravo: 3 } );
			await page.goto( `${ BASE }/?post_type=product` );
			await t.checkCart( 'saved cart restored', page, { Alpha: 2 } );
		}

		// Block in the template for a variable product: follows the variation selection.
		{
			const page = await newPage();
			await page.goto( `${ BASE }/?p=${ ids.v }` );
			await page.waitForTimeout( 300 );
			t.check( 'block button disabled until a variation is selected', await page.$eval( '.wcboost-buy-now-button--block', ( b ) => b.classList.contains( 'disabled' ) ) );
			await page.selectOption( 'select#size', 'S' );
			await page.waitForFunction( () => ! document.querySelector( '.wcboost-buy-now-button--block' ).classList.contains( 'disabled' ) );
			await Promise.all( [ page.waitForURL( checkoutUrl( ids ) ), page.click( '.wcboost-buy-now-button--block' ) ] );
			const review = await page.$$eval( '#order_review .cart_item .product-name', ( els ) => els.map( ( e ) => e.textContent.replace( /\s+/g, ' ' ).trim() ) );
			t.check( 'block button bought the selected variation', review.length === 1 && /Shirt/.test( review[ 0 ] ) && /S/.test( review[ 0 ] ), review );
		}

		// Settings note when the template contains the block.
		{
			const note = await settingsNote( browser );
			t.check( 'settings note links to the Site Editor', !! note && /site-editor\.php/.test( note.href ) && /single-product/.test( decodeURIComponent( note.href ) ), note );
			t.check( 'settings note says the automatic button is skipped', !! note && /already contains the block/.test( note.text ), note );
		}
	} finally {
		site( 'block-template', 'off' );
	}

	// Settings note without the block in the template.
	{
		const note = await settingsNote( browser );
		t.check( 'settings note shown for a block theme', !! note && /Site Editor/.test( note.text ), note );
		t.check( 'settings note does not claim the template has the block', !! note && ! /already contains the block/.test( note.text ), note );
	}

	// The newer Add to Cart + Options block: the automatic button works inside it.
	site( 'block-template', 'new-form' );
	try {
		{
			const page = await newPage();
			await addToCart( page, ids.a, 2 );
			await page.goto( `${ BASE }/?p=${ ids.b }` );
			const inForm = await page.$$eval( '.wcboost-buy-now-button', ( els ) => els.map( ( e ) => !! e.closest( 'form.wc-block-add-to-cart-with-options' ) ) );
			t.check( '[new form] automatic button inside the Add to Cart + Options block', inForm.length === 1 && inForm[ 0 ], inForm );
			await page.fill( 'form.wc-block-add-to-cart-with-options input[name="quantity"]', '3' );
			await Promise.all( [ page.waitForURL( checkoutUrl( ids ) ), page.click( '.wcboost-buy-now-button' ) ] );
			await t.checkCart( '[new form] bought the product with the form quantity', page, { Bravo: 3 } );
			await page.goto( `${ BASE }/?post_type=product` );
			await t.checkCart( '[new form] saved cart restored', page, { Alpha: 2 } );
		}

		{
			const page = await newPage();
			await page.goto( `${ BASE }/?p=${ ids.v }` );
			await page.waitForFunction( () => document.querySelector( '.wcboost-buy-now-button' ).classList.contains( 'disabled' ), null, { timeout: 5000 } ).catch( () => {} );
			t.check( '[new form] button disabled until every attribute is chosen', await page.$eval( '.wcboost-buy-now-button', ( b ) => b.classList.contains( 'disabled' ) ) );
			// WooCommerce 11.4+ renders the attribute options as filter chips (buttons); older versions as pills with radio inputs.
			await page.click( 'button.wc-block-product-filter-chips__item[value="L"], .wc-block-add-to-cart-with-options-variation-selector-attribute-options__pill:has(input[value="L"])' );
			await page.waitForFunction( () => ! document.querySelector( '.wcboost-buy-now-button' ).classList.contains( 'disabled' ), null, { timeout: 5000 } ).catch( () => {} );
			t.check( '[new form] button enabled after choosing', ! ( await page.$eval( '.wcboost-buy-now-button', ( b ) => b.classList.contains( 'disabled' ) ) ) );
			await Promise.all( [ page.waitForURL( checkoutUrl( ids ) ), page.click( '.wcboost-buy-now-button' ) ] );
			const review = await page.$$eval( '#order_review .cart_item .product-name', ( els ) => els.map( ( e ) => e.textContent.replace( /\s+/g, ' ' ).trim() ) );
			t.check( '[new form] bought the selected variation', review.length === 1 && /Shirt/.test( review[ 0 ] ) && /\bL\b/.test( review[ 0 ] ), review );
		}

		site( 'block-template', 'new-form-block' );
		{
			const page = await newPage();
			await addToCart( page, ids.a, 1 );
			await page.goto( `${ BASE }/?p=${ ids.b }` );
			const buttons = await page.$$eval( '.wcboost-buy-now-button', ( els ) => els.map( ( e ) => e.classList.contains( 'wcboost-buy-now-button--block' ) ) );
			t.check( '[new form] only the block button shows when the template has the block', buttons.length === 1 && buttons[ 0 ], buttons );
			await page.fill( 'form.wc-block-add-to-cart-with-options input[name="quantity"]', '2' );
			await Promise.all( [ page.waitForURL( checkoutUrl( ids ) ), page.click( '.wcboost-buy-now-button--block' ) ] );
			await t.checkCart( '[new form] block button bought the product with the form quantity', page, { Bravo: 2 } );
			await page.goto( `${ BASE }/?post_type=product` );
			await t.checkCart( '[new form] saved cart restored after the block button', page, { Alpha: 1 } );
		}
	} finally {
		site( 'block-template', 'off' );
	}

	// Without the block in the template, the automatic button is back.
	{
		const page = await newPage();
		await page.goto( `${ BASE }/?p=${ ids.b }` );
		const inForm = await page.$$eval( '.wcboost-buy-now-button', ( els ) => els.map( ( e ) => !! e.closest( 'form' ) ) );
		t.check( 'automatic button shown when the template has no block', inForm.length === 1 && inForm[ 0 ], inForm );
	}

	// Block on a regular page with a selected product.
	{
		const content = [
			`<!-- wp:wcboost/buy-now-button {"productId":${ ids.b },"text":"Get Bravo now"} /-->`,
			`<!-- wp:wcboost/buy-now-button {"productId":${ ids.v }} /-->`,
			`<!-- wp:wcboost/buy-now-button {"productId":${ ids.e }} /-->`,
			'<!-- wp:wcboost/buy-now-button /-->',
		].join( '\n' );
		const pageId = site( 'block-page', content );
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await page.goto( `${ BASE }/?page_id=${ pageId }` );
		const links = await page.$$eval( 'a.wcboost-buy-now-button--block', ( els ) => els.map( ( e ) => ( { text: e.textContent, href: e.getAttribute( 'href' ) } ) ) );
		t.check( 'renders links for the simple and variable products only', links.length === 2, links );
		t.check( 'custom button text', links[ 0 ] && links[ 0 ].text === 'Get Bravo now', links[ 0 ] );
		t.check( 'variable product links to the product page', links[ 1 ] && ! /wcboost-buy-now=/.test( links[ 1 ].href ), links[ 1 ] );
		await Promise.all( [ page.waitForURL( checkoutUrl( ids ) ), page.click( 'a.wcboost-buy-now-button--block >> nth=0' ) ] );
		await t.checkCart( 'page block bought the product', page, { Bravo: 1 } );
		await page.goto( `${ BASE }/?post_type=product` );
		await t.checkCart( 'saved cart restored', page, { Alpha: 1 } );
	}

	// [wcboost_buy_now] shortcode on a regular page: same renderer as the block.
	{
		const content = [
			`[wcboost_buy_now id="${ ids.b }" text="Shortcode Bravo" quantity="2" class="my-class"]`,
			`[wcboost_buy_now id="${ ids.v }"]`,
			`[wcboost_buy_now id="${ ids.e }"]`,
			'[wcboost_buy_now]',
		].join( '\n\n' );
		const pageId = site( 'block-page', content );
		const page = await newPage();
		await addToCart( page, ids.a, 1 );
		await page.goto( `${ BASE }/?page_id=${ pageId }` );
		const links = await page.$$eval( '.wcboost-buy-now-shortcode a.wcboost-buy-now-button--shortcode', ( els ) => els.map( ( e ) => ( { text: e.textContent, href: e.getAttribute( 'href' ), custom: e.classList.contains( 'my-class' ) } ) ) );
		t.check( 'shortcode renders links for the simple and variable products only', links.length === 2, links );
		t.check( 'shortcode text, class and quantity', links[ 0 ] && links[ 0 ].text === 'Shortcode Bravo' && links[ 0 ].custom && /quantity=2/.test( links[ 0 ].href ), links[ 0 ] );
		t.check( 'shortcode variable product links to the product page', links[ 1 ] && ! /wcboost-buy-now=/.test( links[ 1 ].href ), links[ 1 ] );
		t.check( 'shortcode enqueues the stylesheet', await page.$( 'link#wcboost-buy-now-css' ) !== null );
		await Promise.all( [ page.waitForURL( checkoutUrl( ids ) ), page.click( '.wcboost-buy-now-shortcode a >> nth=0' ) ] );
		await t.checkCart( 'shortcode bought the product with its quantity', page, { Bravo: 2 } );
		await page.goto( `${ BASE }/?post_type=product` );
		await t.checkCart( 'saved cart restored', page, { Alpha: 1 } );
	}

	// Editor: the block is registered and can be inserted without errors.
	{
		const page = await newPage();
		const errors = [];
		page.on( 'pageerror', ( e ) => errors.push( e.message ) );
		page.on( 'console', ( m ) => m.type() === 'error' && errors.push( m.text() ) );
		await login( page, 'admin' );
		await page.goto( `${ BASE }/wp-admin/post-new.php?post_type=page` );
		await page.waitForFunction( () => window.wp && wp.blocks && wp.blocks.getBlockType( 'wcboost/buy-now-button' ), null, { timeout: 30000 } );
		const title = await page.evaluate( () => wp.blocks.getBlockType( 'wcboost/buy-now-button' ).title );
		t.check( 'block registered in the editor', title === 'Buy Now Button', title );
		// Close the start page pattern modal and welcome guide.
		await page.keyboard.press( 'Escape' );
		await page.waitForSelector( '.components-modal__screen-overlay', { state: 'detached', timeout: 5000 } ).catch( () => {} );
		await page.evaluate( ( id ) => {
			wp.data.dispatch( 'core/preferences' ).set( 'core/edit-post', 'welcomeGuide', false );
			const block = wp.blocks.createBlock( 'wcboost/buy-now-button', { productId: id } );
			wp.data.dispatch( 'core/block-editor' ).insertBlocks( block );
			wp.data.dispatch( 'core/block-editor' ).selectBlock( block.clientId );
			wp.data.dispatch( 'core/edit-post' ).openGeneralSidebar( 'edit-post/block' );
		}, ids.b );
		const canvas = page.frameLocator( 'iframe[name="editor-canvas"]' );
		const button = canvas.locator( '.wp-block-wcboost-buy-now-button' );
		await button.waitFor( { timeout: 15000 } );
		t.check( 'block renders in the editor canvas', await button.isVisible() );
		const placeholder = await button.locator( '[data-rich-text-placeholder]' ).getAttribute( 'data-rich-text-placeholder' );
		t.check( 'editor shows the default button text as placeholder', placeholder === 'Buy now', placeholder );
		if ( process.env.SCREENSHOTS ) await page.screenshot( { path: `${ process.env.SCREENSHOTS }/editor.png` } );
		await page.waitForSelector( '.components-combobox-control__input' );
		await page.waitForFunction( () => document.querySelector( '.components-combobox-control__input' ).value === 'Bravo', null, { timeout: 15000 } ).catch( () => {} );
		const picked = await page.$eval( '.components-combobox-control__input', ( i ) => i.value );
		t.check( 'product picker shows the selected product', picked === 'Bravo', picked );
		const relevant = errors.filter( ( e ) => ! /favicon|Failed to load resource/.test( e ) );
		t.check( 'no editor errors', relevant.length === 0, relevant );
	}

	return t.failures;
};
