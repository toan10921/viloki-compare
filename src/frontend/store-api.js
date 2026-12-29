/**
 * Minimal client for the WooCommerce Store API (/wp-json/wc/store/v1/), used to add
 * compared products to the cart without reloading the page.
 *
 * The Store API wants a "Nonce" header on cart changes. Nothing is printed in the page
 * (it may be cached): the nonce is taken from the "Nonce" header the Store API sends
 * back on every response, starting with a GET /cart, and refreshed once if rejected.
 *
 * Logged-in users also send the wp_rest nonce (X-WP-Nonce, only printed for them):
 * without it WordPress handles the request as a guest one, i.e. another cart.
 */
import config from './config';
import { decodeEntities } from './utils';

let nonce = '';

async function call( baseUrl, method, path, body, fallbackMessage ) {
	const headers = { Accept: 'application/json' };
	if ( nonce ) {
		headers.Nonce = nonce;
	}
	if ( config.rest_nonce ) {
		headers[ 'X-WP-Nonce' ] = config.rest_nonce;
	}
	if ( body ) {
		headers[ 'Content-Type' ] = 'application/json';
	}

	const response = await window.fetch( baseUrl + path, {
		method,
		headers,
		credentials: 'same-origin',
		cache: 'no-store',
		body: body ? JSON.stringify( body ) : undefined,
	} );

	const freshNonce = response.headers.get( 'Nonce' );
	if ( freshNonce ) {
		nonce = freshNonce;
	}

	let data = null;
	try {
		data = await response.json();
	} catch ( e ) {
		// Non-JSON response
	}

	if ( ! response.ok ) {
		const error = new Error(
			decodeEntities( ( data && data.message ) || fallbackMessage )
		);
		error.code = ( data && data.code ) || '';
		error.status = response.status;
		throw error;
	}
	return data;
}

const isNonceError = ( error ) => /nonce/.test( error.code );

/**
 * Add a product to the cart. Resolves with the Store API cart.
 */
export async function addToCart( baseUrl, productId, fallbackMessage ) {
	const add = () =>
		call(
			baseUrl,
			'POST',
			'cart/add-item',
			{ id: productId, quantity: 1 },
			fallbackMessage
		);

	if ( ! nonce ) {
		await call( baseUrl, 'GET', 'cart', null, fallbackMessage );
	}
	try {
		return await add();
	} catch ( error ) {
		if ( ! isNonceError( error ) ) {
			throw error;
		}
		// Session changed (login in another tab, first cart item...): get a fresh nonce
		nonce = '';
		await call( baseUrl, 'GET', 'cart', null, fallbackMessage );
		return add();
	}
}

/**
 * Tell mini carts that the cart changed: classic themes (WooCommerce cart fragments)
 * and the Mini-Cart block.
 */
export function notifyCartChanged() {
	if ( window.jQuery ) {
		window.jQuery( document.body ).trigger( 'wc_fragment_refresh' );
	}
	document.body.dispatchEvent(
		new window.CustomEvent( 'wc-blocks_added_to_cart', {
			bubbles: true,
			cancelable: true,
		} )
	);
}
