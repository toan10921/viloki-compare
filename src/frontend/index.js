/**
 * Viloki Compare – buttons, popup, compare page and counters.
 *
 * PHP prints the same neutral placeholders for every visitor, so pages can be fully cached:
 *   <div data-viloki-compare-button="123">    compare button of product 123
 *   <div data-viloki-compare-table="">        the visitor's list ("1,2,3" = fixed products)
 *   <span data-viloki-compare-counter="1">    number of products in the list
 * This script mounts the components into them, including placeholders added later
 * (infinite scroll, AJAX filters, quick view...).
 */
import { createRoot } from '@wordpress/element';
import domReady from '@wordpress/dom-ready';
import config from './config';
import { load, loadTable, showToast } from './store';
import { placeButtons } from './placement';
import CompareButton from './CompareButton';
import CompareCounter from './CompareCounter';
import { CompareList, FixedCompareTable } from './CompareTable';
import Overlay from './Overlay';

const COMPONENTS = {
	'data-viloki-compare-button': ( id ) => (
		<CompareButton productId={ parseInt( id, 10 ) } />
	),
	'data-viloki-compare-table': ( ids ) =>
		ids ? <FixedCompareTable ids={ ids } /> : <CompareList />,
	'data-viloki-compare-counter': () => <CompareCounter />,
};

const mounted = new WeakSet();

function mountAll() {
	Object.entries( COMPONENTS ).forEach( ( [ attribute, component ] ) => {
		document
			.querySelectorAll( `[${ attribute }]` )
			.forEach( ( container ) => {
				if ( ! mounted.has( container ) ) {
					mounted.add( container );
					createRoot( container ).render(
						component( container.getAttribute( attribute ) )
					);
				}
			} );
	} );
}

function update() {
	mountAll();
	placeButtons();
}

function watchPage() {
	let scheduled = false;
	new window.MutationObserver( () => {
		if ( ! scheduled ) {
			scheduled = true;
			window.requestAnimationFrame( () => {
				scheduled = false;
				update();
			} );
		}
	} ).observe( document.body, { childList: true, subtree: true } );
}

domReady( () => {
	const overlay = document.createElement( 'div' );
	document.body.appendChild( overlay );
	createRoot( overlay ).render( <Overlay /> );

	update();
	watchPage();

	// The compare page loads the list itself, together with the products.
	const hasList = document.querySelector( '[data-viloki-compare-table=""]' );
	if ( ! hasList ) {
		load().catch( () => {} ); // buttons still work, they just start as "not added"
	}

	// The back/forward cache restores the page with an old list
	window.addEventListener( 'pageshow', ( event ) => {
		if ( event.persisted ) {
			( hasList ? loadTable() : load() ).catch( () => {} );
		}
	} );

	// Products added to the cart with WooCommerce's own AJAX buttons
	if ( window.jQuery ) {
		window
			.jQuery( document.body )
			.on( 'added_to_cart', () =>
				showToast( { text: config.i18n.added_to_cart } )
			);
	}
} );
