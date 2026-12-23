/**
 * Shared helpers for the e2e suites.
 */
const { execFileSync } = require( 'child_process' );
const path = require( 'path' );

const PORT = process.env.PORT || '8899';
const BASE = `http://127.0.0.1:${ PORT }`;
const ENV_DIR = process.env.ENV_DIR || path.join( __dirname, '..', '.site' );
const WP_DIR = path.join( ENV_DIR, 'wp' );

function loadIds() {
	return require( path.join( ENV_DIR, 'ids.json' ) );
}

/**
 * Change site state through fixtures/option.php.
 */
function site( command, value = '' ) {
	return execFileSync( 'php', [ path.join( __dirname, '..', 'fixtures', 'option.php' ), WP_DIR, PORT, command, value ] ).toString().trim();
}

/**
 * ID of the order shown on the order received page.
 */
function receivedOrderId( page ) {
	const match = page.url().match( /order-received(?:\/|=)(\d+)/ );
	return match ? match[ 1 ] : '';
}

/**
 * Cart contents as { "Product name": quantity } read from the Store API.
 * Reading the cart this way must not end a Buy Now checkout (REST requests are ignored).
 */
async function cart( page ) {
	const res = await page.request.get( `${ BASE }/?rest_route=/wc/store/v1/cart` );
	const data = await res.json();
	const items = {};
	data.items.forEach( ( item ) => ( items[ item.name ] = item.quantity ) );
	return items;
}

function sameCart( actual, expected ) {
	const norm = ( o ) => JSON.stringify( Object.entries( o ).sort() );
	return norm( actual ) === norm( expected );
}

async function addToCart( page, id, qty = 1 ) {
	await page.goto( `${ BASE }/?p=${ id }` );
	if ( await page.isVisible( 'input.qty' ) ) {
		await page.fill( 'input.qty', String( qty ) );
	}
	await page.click( 'button.single_add_to_cart_button' );
	await page.waitForLoadState( 'load' );
}

async function buyNow( page, id, ids ) {
	await page.goto( `${ BASE }/?p=${ id }` );
	await Promise.all( [
		page.waitForURL( new RegExp( `page_id=${ ids.checkout }` ) ),
		page.click( 'button.wcboost-buy-now-button' ),
	] );
}

async function login( page, user = 'customer', redirect = '' ) {
	const url = `${ BASE }/wp-login.php` + ( redirect ? '?redirect_to=' + encodeURIComponent( redirect ) : '' );
	await page.goto( url );
	await page.fill( '#user_login', user );
	await page.fill( '#user_pass', 'password' );
	await page.click( '#wp-submit' );
	await page.waitForLoadState( 'load' );
}

/**
 * Text of the "Your N saved items are back in your cart." notice on the page, or ''.
 */
async function restoreNotice( page ) {
	const text = await page.textContent( 'body' );
	const match = /Your \d+ saved items? (?:is|are) back in your cart\./.exec( text || '' );
	return match ? match[ 0 ] : '';
}

/**
 * Minimal assertion collector so the suites run with plain Node + Playwright.
 */
function createReporter( suite ) {
	let failures = 0;
	return {
		check( label, condition, details ) {
			const suffix = ! condition && details !== undefined ? ' -> ' + JSON.stringify( details ) : '';
			console.log( `${ condition ? 'PASS' : 'FAIL' } [${ suite }] ${ label }${ suffix }` );
			if ( ! condition ) failures++;
		},
		async checkCart( label, page, expected ) {
			const actual = await cart( page );
			this.check( label, sameCart( actual, expected ), actual );
		},
		get failures() {
			return failures;
		},
	};
}

module.exports = { BASE, PORT, ENV_DIR, WP_DIR, loadIds, site, receivedOrderId, cart, sameCart, addToCart, buyNow, login, restoreNotice, createReporter };
