/**
 * Writes viloki-compare.zip, the file to upload to WordPress.org: the plugin folder plus
 * the source of the compiled code in build/ (WordPress.org requires it to be available).
 */
const fs = require( 'fs' );
const path = require( 'path' );
const AdmZip = require( 'adm-zip' ); // installed with @wordpress/scripts

const root = path.join( __dirname, '..' );
const read = ( file ) => fs.readFileSync( path.join( root, file ), 'utf8' );
const pkg = JSON.parse( read( 'package.json' ) );

const versions = {
	'package.json': pkg.version,
	'plugin header': read( 'viloki-compare/viloki-compare.php' ).match( /\* Version: (\S+)/ )[ 1 ],
	VILOKI_COMPARE_VERSION: read( 'viloki-compare/viloki-compare.php' ).match( /_VERSION', '([^']+)'/ )[ 1 ],
	'readme.txt stable tag': read( 'viloki-compare/readme.txt' ).match( /^Stable tag: (\S+)/m )[ 1 ],
};
if ( new Set( Object.values( versions ) ).size > 1 ) {
	console.error( 'The versions differ:', versions );
	process.exit( 1 );
}

// Inside the plugin folder the output is ./build
for ( const name of [ 'build', 'start' ] ) {
	pkg.scripts[ name ] = pkg.scripts[ name ].replace( '--output-path=viloki-compare/build', '--output-path=build' );
}
delete pkg.scripts.package;

const zip = new AdmZip();
zip.addLocalFolder( path.join( root, 'viloki-compare' ), 'viloki-compare' );
zip.addLocalFolder( path.join( root, 'src' ), 'viloki-compare/src' );
zip.addFile( 'viloki-compare/package.json', Buffer.from( JSON.stringify( pkg, null, 2 ) + '\n' ) );
zip.writeZip( path.join( root, 'viloki-compare.zip' ) );
console.log( `viloki-compare.zip written (version ${ pkg.version })` );
