/**
 * Puts each compare button next to the wishlist button, or else next to "Add to cart".
 * Themes and wishlist plugins move their buttons around with JavaScript, so this runs
 * again whenever the page changes; a button that is already in place is not touched.
 */
const PRODUCT = '.product, .type-product, .summary, .wc-block-grid__product';
const WISHLIST =
	'.viloki-wishlist-button-container, .yith-wcwl-add-to-wishlist, .tinv-wishlist, .wishlist_button';
const CART = '.add_to_cart_button, .single_add_to_cart_button';
const CART_WRAPPER =
	'.viloki-loop-btn-wrapper, .viloki-single-btn-wrapper, .button-group, .actions';

// These are where the site owner put them, or are managed by WooCommerce's own scripts
const FIXED =
	'[class*="wp-block-viloki-"], .wp-block-woocommerce-product-button, .wc-block-components-product-button';

// Give up on a button when another script keeps moving things back
const MAX_MOVES = 5;
const moves = new WeakMap();

function findAnchor( button, product ) {
	const find = ( selector ) =>
		Array.from( product.querySelectorAll( selector ) ).find(
			// Not the one of another product inside this one (related products...)
			( element ) =>
				element.closest( PRODUCT ) === product && ! element.closest( FIXED )
		);

	const wishlist = find( WISHLIST );
	if ( wishlist ) {
		return wishlist;
	}
	const cart = find( CART );
	const wrapper = cart && cart.closest( CART_WRAPPER );
	if ( ! wrapper || ! product.contains( wrapper ) ) {
		return cart;
	}
	// Last in the wrapper
	const last = wrapper.lastElementChild;
	return last === button ? button.previousElementSibling : last;
}

export function placeButtons() {
	document
		.querySelectorAll( '[data-viloki-compare-button]' )
		.forEach( ( button ) => {
			const product = button.closest( PRODUCT );
			if ( ! product || button.closest( FIXED ) ) {
				return;
			}
			const anchor = findAnchor( button, product );
			const count = moves.get( button ) || 0;
			if (
				anchor &&
				button.previousElementSibling !== anchor &&
				count < MAX_MOVES
			) {
				moves.set( button, count + 1 );
				anchor.after( button );
			}
		} );
}
