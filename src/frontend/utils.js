/**
 * Decode HTML entities ("&amp;", "&#8211;"...) in text coming from WordPress, for
 * display as plain text. A <textarea> never runs scripts or loads images.
 */
export function decodeEntities( text ) {
	if ( ! text || text.indexOf( '&' ) === -1 ) {
		return text || '';
	}
	const textarea = document.createElement( 'textarea' );
	textarea.innerHTML = text;
	return textarea.value;
}
