/**
 * Thin client for the REST API (viloki-compare/includes/class-viloki-compare-rest.php).
 *
 * window.fetch is used on purpose instead of @wordpress/api-fetch: api-fetch always sends
 * the nonce printed in the page, and on a cached page that nonce is stale for guests,
 * which WordPress rejects with a 403. We only send a nonce for logged-in users
 * (config.rest_nonce is empty for guests).
 */
import config from './config';
import { decodeEntities } from './utils';

async function request( method, path, body ) {
	const headers = { Accept: 'application/json' };
	let httpMethod = method;

	if ( config.rest_nonce ) {
		headers[ 'X-WP-Nonce' ] = config.rest_nonce;
	}
	// Some hosts / firewalls block the DELETE verb: send POST + override header
	if ( method === 'DELETE' ) {
		headers[ 'X-HTTP-Method-Override' ] = 'DELETE';
		httpMethod = 'POST';
	}
	if ( body ) {
		headers[ 'Content-Type' ] = 'application/json';
	}

	// Sites without pretty permalinks use /?rest_route=/viloki/v1/...
	const url = config.rest_url.includes( '?' )
		? config.rest_url + path.replace( '?', '&' )
		: config.rest_url + path;

	let response;
	let data = null;
	try {
		response = await window.fetch( url, {
			method: httpMethod,
			headers,
			credentials: 'same-origin',
			cache: 'no-store',
			body: body ? JSON.stringify( body ) : undefined,
		} );
		data = await response.json();
	} catch ( e ) {
		// Offline, or non-JSON response (PHP fatal, proxy error page...)
	}

	if ( ! response || ! response.ok || ! data ) {
		throw new Error(
			decodeEntities( data && data.message ) || config.i18n.error
		);
	}
	return data;
}

export const getList = ( { embedProducts = false } = {} ) =>
	request( 'GET', embedProducts ? 'compare?embed=products' : 'compare' );

export const addItem = ( productId ) =>
	request( 'POST', 'compare/items', { product_id: productId } );

export const removeItem = ( productId ) =>
	request( 'DELETE', 'compare/items/' + productId );

export const getProducts = ( ids ) =>
	request( 'GET', 'compare/products?ids=' + ids );
