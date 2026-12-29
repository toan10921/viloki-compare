/**
 * One state shared by all buttons, the popup, the compare page and the counters.
 */
import { useSyncExternalStore } from '@wordpress/element';
import config from './config';
import * as api from './api';

let state = {
	loaded: false,
	items: [], // product IDs in the list
	pending: [], // product IDs with an add / remove request in flight
	maxItems: Infinity, // known once loaded
	table: null, // { title, fields, products } of the list
	tableItems: [], // the items the table was loaded for
	tableLoading: false,
	tableError: false,
	modalOpen: false,
	toast: null, // { text, error, viewLink }
};

const listeners = new Set();

function setState( patch ) {
	state = { ...state, ...patch };
	listeners.forEach( ( listener ) => listener() );
}

function subscribe( listener ) {
	listeners.add( listener );
	return () => listeners.delete( listener );
}

const getState = () => state;

export const useCompare = () => useSyncExternalStore( subscribe, getState );

/*
 * Requests run one after the other. The guest list is a cookie that each response
 * replaces, so two adds at the same time would lose one product.
 */
let queue = Promise.resolve();

function enqueue( task ) {
	const result = queue.then( task );
	queue = result.catch( () => {} );
	return result;
}

const without = ( list, id ) => list.filter( ( item ) => item !== id );

/**
 * Take over the server's list, except for products whose own request hasn't finished:
 * those keep the state shown to the visitor.
 */
function applyServerState( data ) {
	setState( {
		loaded: true,
		maxItems: data.max_items,
		items: [
			...data.items.filter( ( id ) => ! state.pending.includes( id ) ),
			...state.items.filter( ( id ) => state.pending.includes( id ) ),
		],
	} );
}

/**
 * Load the visitor's list.
 */
export async function load() {
	applyServerState( await enqueue( () => api.getList() ) );
}

/**
 * Load the list with the comparison table.
 */
export async function loadTable() {
	if ( state.tableLoading ) {
		return;
	}
	setState( { tableLoading: true, tableError: false } );
	try {
		const data = await enqueue( () =>
			api.getList( { embedProducts: true } )
		);
		setState( { table: data, tableItems: data.items } );
		applyServerState( data );
	} catch ( error ) {
		setState( { tableError: true } );
	} finally {
		setState( { tableLoading: false } );
	}
}

/**
 * The UI changes immediately and is rolled back if the request fails.
 */
async function change( productId, items, apiCall ) {
	const wasInList = state.items.includes( productId );
	setState( { pending: [ ...state.pending, productId ], items } );

	try {
		const data = await enqueue( () => apiCall( productId ) );
		setState( { pending: without( state.pending, productId ) } );
		applyServerState( data );

		// For other scripts (themes, analytics...)
		document.body.dispatchEvent(
			new window.CustomEvent( 'viloki:compare-updated', { detail: data } )
		);
		return true;
	} catch ( error ) {
		const others = without( state.items, productId );
		setState( {
			pending: without( state.pending, productId ),
			items: wasInList ? [ ...others, productId ] : others,
		} );
		showToast( { text: error.message, error: true } );
		return false;
	}
}

/**
 * Click on a compare button: add the product, or show the table if it is already added.
 */
export async function addOrOpen( productId ) {
	if ( state.items.includes( productId ) ) {
		openModal();
		return;
	}
	if ( state.pending.includes( productId ) ) {
		return; // being removed
	}
	if ( state.items.length >= state.maxItems ) {
		showToast( { text: config.i18n.full, error: true, viewLink: true } );
		return;
	}

	const adding = change(
		productId,
		[ ...state.items, productId ],
		api.addItem
	);
	if ( config.trigger === 'add' ) {
		openModal(); // shows a spinner until the product is there
		if ( ! ( await adding ) ) {
			closeModal();
		}
	} else if ( await adding ) {
		showToast( { text: config.i18n.added, viewLink: true } );
	}
}

export function remove( productId ) {
	if (
		state.items.includes( productId ) &&
		! state.pending.includes( productId )
	) {
		change( productId, without( state.items, productId ), api.removeItem );
	}
}

export function openModal() {
	setState( { modalOpen: true, toast: null } );
}

export function closeModal() {
	setState( { modalOpen: false } );
}

let toastTimer;

export function showToast( toast ) {
	clearTimeout( toastTimer );
	setState( { toast } );
	toastTimer = setTimeout(
		() => setState( { toast: null } ),
		toast.viewLink ? 6000 : 3000
	);
}
