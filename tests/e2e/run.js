/**
 * Run the e2e suites. Starts the PHP built-in server for the test site, runs the suites, stops the server.
 *
 * Usage: node tests/e2e/run.js [classic] [blocks]
 */
const { spawn } = require( 'child_process' );
const http = require( 'http' );
const fs = require( 'fs' );
const path = require( 'path' );
const { chromium } = require( 'playwright' );
const { BASE, PORT, ENV_DIR, WP_DIR } = require( './lib/helpers' );

const SUITES = {
	classic: require( './classic.test' ),
	blocks: require( './blocks.test' ),
	block: require( './block.test' ),
};

function ping() {
	return new Promise( ( resolve ) => {
		http.get( BASE + '/', ( res ) => {
			res.resume();
			resolve( true );
		} ).on( 'error', () => resolve( false ) );
	} );
}

async function waitForServer() {
	for ( let i = 0; i < 50; i++ ) {
		if ( await ping() ) return;
		await new Promise( ( r ) => setTimeout( r, 200 ) );
	}
	throw new Error( `Server did not start on ${ BASE }` );
}

( async () => {
	if ( ! fs.existsSync( path.join( ENV_DIR, 'ids.json' ) ) ) {
		console.error( 'Test site not found. Run tests/e2e/bin/setup-env.sh first.' );
		process.exit( 2 );
	}

	const selected = process.argv.slice( 2 ).length ? process.argv.slice( 2 ) : Object.keys( SUITES );
	const server = spawn( 'php', [ '-S', `127.0.0.1:${ PORT }`, '-t', WP_DIR ], { stdio: 'ignore' } );
	let failures = 0;

	try {
		await waitForServer();
		const browser = await chromium.launch();
		for ( const name of selected ) {
			if ( ! SUITES[ name ] ) throw new Error( `Unknown suite: ${ name }` );
			try {
				failures += await SUITES[ name ]( browser );
			} catch ( e ) {
				const where = ( e.stack || '' ).split( '\n' ).find( ( line ) => line.includes( '.test.js' ) ) || '';
				console.log( `FAIL [${ name }] suite stopped: ${ e.message.split( '\n' )[ 0 ] } ${ where.trim() }` );
				failures++;
			}
		}
		await browser.close();
	} catch ( e ) {
		console.error( e );
		failures = failures || 1;
	} finally {
		server.kill();
	}

	const log = path.join( WP_DIR, 'debug.log' );
	if ( fs.existsSync( log ) ) {
		// Errors in the plugin's own files, or about its text domain. Matching the plugin
		// folder (not just the slug) keeps out errors from files under tests/e2e/.site,
		// whose path contains the slug too when the repository folder is named after it.
		const pluginDir = path.resolve( __dirname, '..', '..' ) + path.sep;
		const testsDir = path.join( pluginDir, 'tests' ) + path.sep;
		const pluginErrors = fs
			.readFileSync( log, 'utf8' )
			.split( '\n' )
			.filter(
				( l ) =>
					( l.includes( pluginDir ) && ! l.includes( testsDir ) ) ||
					l.includes( 'plugins/wcboost-buy-now/' ) ||
					l.includes( '<code>wcboost-buy-now</code>' )
			);
		if ( pluginErrors.length ) {
			console.log( '\nPHP errors from the plugin:\n' + pluginErrors.join( '\n' ) );
			failures++;
		}
	}

	console.log( failures ? `\n${ failures } FAILED` : '\nALL PASSED' );
	process.exit( failures ? 1 : 0 );
} )();
