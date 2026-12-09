// Tiny local launcher: http://localhost:8765/ redirects to the Playground URL
// in playground-url.txt (used only to test the link in a browser).
import { createServer } from 'node:http';
import { readFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname( fileURLToPath( import.meta.url ) );
createServer( ( req, res ) => {
	if ( req.url.startsWith( '/blueprint.json' ) ) {
		res.writeHead( 200, { 'Content-Type': 'application/json', 'Access-Control-Allow-Origin': '*' } );
		res.end( readFileSync( join( here, 'blueprint.json' ) ) );
		return;
	}
	const url = readFileSync( join( here, 'playground-url.txt' ), 'utf8' ).trim();
	res.writeHead( 200, { 'Content-Type': 'text/html' } );
	res.end( `<!doctype html><title>Launching</title><script>location.replace(${ JSON.stringify( url ) });</script>` );
} ).listen( 8765 );
