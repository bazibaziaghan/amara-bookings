// Builds a WordPress Playground blueprint that installs Hello Elementor,
// Elementor and the amara-bookings plugin, then runs setup.php.
// Usage: node site/build-blueprint.mjs  → site/blueprint.json + site/playground-url.txt
import { readFileSync, writeFileSync, readdirSync, statSync } from 'node:fs';
import { join, relative, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const here = dirname( fileURLToPath( import.meta.url ) );
const pluginDir = join( here, '..', 'amara-bookings' );
const target = '/wordpress/wp-content/plugins/amara-bookings';

const files = [];
const dirs = new Set();
( function walk( dir ) {
	for ( const name of readdirSync( dir ) ) {
		const full = join( dir, name );
		if ( statSync( full ).isDirectory() ) {
			walk( full );
		} else if ( ! name.endsWith( '.md' ) ) {
			const rel = relative( pluginDir, full ).split( '\\' ).join( '/' );
			files.push( { rel, data: readFileSync( full, 'utf8' ) } );
			const parts = rel.split( '/' );
			for ( let i = 1; i < parts.length; i++ ) {
				dirs.add( parts.slice( 0, i ).join( '/' ) );
			}
		}
	}
} )( pluginDir );

const steps = [
	{ step: 'installTheme', themeData: { resource: 'wordpress.org/themes', slug: 'hello-elementor' }, options: { activate: true } },
	{ step: 'installPlugin', pluginData: { resource: 'wordpress.org/plugins', slug: 'elementor' }, options: { activate: true } },
	{ step: 'mkdir', path: target },
	...[ ...dirs ].sort().map( ( d ) => ( { step: 'mkdir', path: `${ target }/${ d }` } ) ),
	...files.map( ( f ) => ( { step: 'writeFile', path: `${ target }/${ f.rel }`, data: f.data } ) ),
	{ step: 'activatePlugin', pluginPath: 'amara-bookings/amara-bookings.php' },
	...( process.env.AMARA_DEBUG ? [ { step: 'defineWpConfigConsts', consts: { WP_DEBUG: true, WP_DEBUG_DISPLAY: true } } ] : [] ),
	{ step: 'runPHP', code: readFileSync( join( here, 'setup.php' ), 'utf8' ).replace( "if ( ! defined( 'ABSPATH' ) ) {\n\trequire '/wordpress/wp-load.php';\n}", "require_once '/wordpress/wp-load.php';" ) },
];

const blueprint = {
	$schema: 'https://playground.wordpress.net/blueprint-schema.json',
	landingPage: '/',
	preferredVersions: { php: '8.3', wp: 'latest' },
	features: { networking: true },
	login: true,
	steps,
};

const json = JSON.stringify( blueprint );
writeFileSync( join( here, 'blueprint.json' ), JSON.stringify( blueprint, null, 2 ) );
const url = 'https://playground.wordpress.net/#' + Buffer.from( json, 'utf8' ).toString( 'base64' );
writeFileSync( join( here, 'playground-url.txt' ), url );
console.log( `files: ${ files.length }, json: ${ json.length } chars, url: ${ url.length } chars` );
