import config from './config';
import { addOrOpen, useCompare } from './store';
import { CheckIcon, CompareIcon } from './icons';

export default function CompareButton( { productId } ) {
	const added = useCompare().items.includes( productId );
	const { style, label } = config;

	const activate = ( event ) => {
		event.preventDefault();
		event.stopPropagation(); // the button may sit inside a clickable product card
		addOrOpen( productId );
	};

	return (
		// A link and not a <button>, so theme button styles don't apply
		<a
			href="#"
			role="button"
			className={
				'viloki-compare-button' + ( added ? ' viloki-compare-added' : '' )
			}
			title={ added ? config.i18n.view : label }
			aria-label={ added ? `${ label } – ${ config.i18n.view }` : label }
			onClick={ activate }
			onKeyDown={ ( event ) => event.key === ' ' && activate( event ) }
		>
			{ style === 'button' && ( added ? <CheckIcon /> : <CompareIcon /> ) }
			{ style === 'checkbox' && <span className="viloki-compare-checkbox" /> }
			{ style !== 'button' && <span>{ label }</span> }
		</a>
	);
}
