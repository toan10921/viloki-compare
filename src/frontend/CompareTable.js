/**
 * The comparison table: one column per product, one row per field.
 */
import { useEffect, useState } from '@wordpress/element';
import config from './config';
import { getProducts } from './api';
import { loadTable, remove, showToast, useCompare } from './store';
import { addToCart, notifyCartChanged } from './store-api';
import { decodeEntities } from './utils';

const { i18n } = config;

const Html = ( { tag: Tag = 'div', html, ...props } ) => (
	<Tag { ...props } dangerouslySetInnerHTML={ { __html: html } } />
);

const Spinner = () => (
	<div className="viloki-compare-spinner" role="status" aria-label={ i18n.loading } />
);

const LoadError = ( { onRetry } ) => (
	<p className="viloki-compare-message" role="alert">
		{ i18n.load_error }{ ' ' }
		<a
			href="#"
			onClick={ ( event ) => {
				event.preventDefault();
				onRetry();
			} }
		>
			{ i18n.retry }
		</a>
	</p>
);

function CartButton( { product } ) {
	const [ busy, setBusy ] = useState( false );
	const { ajax, external, url, text } = product.cart;

	const onClick = async ( event ) => {
		if ( ! ajax ) {
			return; // options to choose, external product, "Read more"...: plain link
		}
		event.preventDefault();
		if ( busy ) {
			return;
		}
		setBusy( true );
		try {
			await addToCart( config.store_api_url, product.id, i18n.cart_error );
			notifyCartChanged();
			showToast( { text: i18n.added_to_cart } );
		} catch ( error ) {
			if ( error.code === 'rest_no_route' ) {
				window.location.href = url; // Store API blocked: classic add-to-cart link
				return;
			}
			showToast( { text: error.message, error: true } );
		}
		setBusy( false );
	};

	return (
		<a
			href={ url }
			className={ 'viloki-compare-cart' + ( busy ? ' is-busy' : '' ) }
			target={ external ? '_blank' : undefined }
			rel={ external ? 'noopener noreferrer nofollow' : 'nofollow' }
			onClick={ onClick }
		>
			{ decodeEntities( text ) }
		</a>
	);
}

/**
 * @param {Object}   props
 * @param {Object}   props.table       { title, fields, products } from the REST API.
 * @param {number[]} [props.removing]  Products being removed (faded).
 * @param {Function} [props.onRemove]  Omitted for a fixed table.
 */
function Table( { table, removing = [], onRemove } ) {
	const { title, fields, products } = table;
	const keys = fields.map( ( field ) => field.key );
	const hasImage = keys.includes( 'image' );

	const removeButton = ( product ) => (
		<button
			type="button"
			className="viloki-compare-remove"
			aria-label={ i18n.remove.replace( '%s', () =>
				decodeEntities( product.name )
			) }
			onClick={ () => onRemove( product.id ) }
		>
			×
		</button>
	);

	const nameLink = ( product ) => (
		<div className="viloki-compare-product-name">
			<a href={ product.permalink }>{ decodeEntities( product.name ) }</a>
		</div>
	);

	const cell = ( key, product ) => {
		switch ( key ) {
			case 'image':
				return (
					<div className="viloki-compare-image">
						<Html
							tag="a"
							href={ product.permalink }
							html={ product.image_html }
						/>
						{ onRemove && removeButton( product ) }
					</div>
				);
			case 'title':
				return nameLink( product );
			case 'add-to-cart':
				return <CartButton product={ product } />;
			default:
				return <Html html={ product.cells[ key ] } />;
		}
	};

	const row = ( key, label, render ) => (
		<tr key={ key } className={ 'viloki-compare-row-' + key }>
			<th scope="row">{ label }</th>
			{ products.map( ( product ) => (
				<td
					key={ product.id }
					className={
						removing.includes( product.id )
							? 'viloki-compare-removing'
							: undefined
					}
				>
					{ render( product ) }
				</td>
			) ) }
		</tr>
	);

	// Without the image field the remove buttons need a row of their own, and without the
	// title field too that row says which product each column is.
	const showName = ! hasImage && ! keys.includes( 'title' );
	const needsHeadRow = showName || ( ! hasImage && onRemove );

	return (
		<>
			{ title && <h2 className="viloki-compare-title">{ title }</h2> }
			<div className="viloki-compare-table-wrapper">
				<table className="viloki-compare-table">
					<tbody>
						{ needsHeadRow &&
							row( 'head', '', ( product ) => (
								<>
									{ showName && nameLink( product ) }
									{ onRemove && removeButton( product ) }
								</>
							) ) }
						{ fields.map( ( { key, label } ) =>
							row(
								key,
								key === 'image' ? '' : decodeEntities( label ),
								( product ) => cell( key, product )
							)
						) }
					</tbody>
				</table>
			</div>
		</>
	);
}

/**
 * The visitor's own list (popup, compare page).
 */
export function CompareList() {
	const { items, pending, table, tableItems, tableLoading, tableError } =
		useCompare();

	// Always refresh when shown: prices and stock may have changed
	useEffect( () => {
		loadTable();
	}, [] );

	// Products added since the table was loaded (once their own request is done).
	// Compared with tableItems, so a product the server refuses to show can't loop.
	const missing = items.some( ( id ) => ! tableItems.includes( id ) );
	const canLoad = items.some(
		( id ) => ! tableItems.includes( id ) && ! pending.includes( id )
	);
	useEffect( () => {
		if ( table && canLoad && ! tableLoading && ! tableError ) {
			loadTable();
		}
	}, [ table, canLoad, tableLoading, tableError ] );

	let content;
	if ( tableError && ( ! table || missing ) ) {
		content = <LoadError onRetry={ loadTable } />;
	} else if ( ! table || missing ) {
		content = <Spinner />;
	} else {
		// Keep a column while its removal is in flight (faded), drop it after
		const products = table.products.filter(
			( { id } ) => items.includes( id ) || pending.includes( id )
		);
		content = products.length ? (
			<Table
				table={ { ...table, products } }
				removing={ pending.filter( ( id ) => ! items.includes( id ) ) }
				onRemove={ remove }
			/>
		) : (
			<p className="viloki-compare-message">{ i18n.empty }</p>
		);
	}
	// "woocommerce": star ratings are styled inside this class only
	return <div className="woocommerce viloki-compare">{ content }</div>;
}

/**
 * Fixed products: [viloki_compare ids="1,2,3"].
 */
export function FixedCompareTable( { ids } ) {
	const [ table, setTable ] = useState( null );
	const [ failed, setFailed ] = useState( false );

	const load = () => {
		setFailed( false );
		getProducts( ids ).then( setTable, () => setFailed( true ) );
	};
	useEffect( load, [ ids ] );

	let content = <Spinner />;
	if ( failed ) {
		content = <LoadError onRetry={ load } />;
	} else if ( table ) {
		content = table.products.length ? (
			<Table table={ table } />
		) : (
			<p className="viloki-compare-message">{ i18n.empty }</p>
		);
	}
	return <div className="woocommerce viloki-compare">{ content }</div>;
}
