/**
 * Popup and toast, mounted once at the end of <body>.
 */
import { useEffect, useRef } from '@wordpress/element';
import config from './config';
import { closeModal, openModal, useCompare } from './store';
import { CompareList } from './CompareTable';
import { CloseIcon } from './icons';

const { i18n } = config;

function Modal() {
	const dialog = useRef();

	useEffect( () => {
		const previousFocus = document.activeElement;
		document.body.classList.add( 'viloki-compare-modal-open' );
		dialog.current.focus();

		return () => {
			document.body.classList.remove( 'viloki-compare-modal-open' );
			if ( previousFocus ) {
				previousFocus.focus( { preventScroll: true } );
			}
		};
	}, [] );

	const onKeyDown = ( event ) => {
		if ( event.key === 'Escape' ) {
			closeModal();
		}
		if ( event.key !== 'Tab' ) {
			return;
		}
		// Keep the focus inside the popup
		const focusable = dialog.current.querySelectorAll( 'a[href], button' );
		const first = focusable[ 0 ];
		const last = focusable[ focusable.length - 1 ];
		const active = document.activeElement;
		if ( event.shiftKey && ( active === first || active === dialog.current ) ) {
			event.preventDefault();
			last.focus();
		} else if ( ! event.shiftKey && active === last ) {
			event.preventDefault();
			first.focus();
		}
	};

	return (
		<div
			ref={ dialog }
			className="viloki-compare-modal"
			role="dialog"
			aria-modal="true"
			aria-label={ config.label }
			tabIndex={ -1 }
			onKeyDown={ onKeyDown }
		>
			<button
				type="button"
				className="viloki-compare-close"
				aria-label={ i18n.close }
				onClick={ closeModal }
			>
				<CloseIcon />
			</button>
			<div className="viloki-compare-content">
				<CompareList />
			</div>
		</div>
	);
}

export default function Overlay() {
	const { modalOpen, toast } = useCompare();
	return (
		<>
			{ modalOpen && <Modal /> }
			{ toast && (
				<div
					className={
						'viloki-compare-toast' + ( toast.error ? ' is-error' : '' )
					}
					role={ toast.error ? 'alert' : 'status' }
				>
					<span>{ toast.text }</span>
					{ toast.viewLink && (
						<a
							href="#"
							role="button"
							onClick={ ( event ) => {
								event.preventDefault();
								openModal();
							} }
						>
							{ i18n.view }
						</a>
					) }
				</div>
			) }
		</>
	);
}
