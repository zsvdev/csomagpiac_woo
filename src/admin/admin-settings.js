/**
 * Beállítások oldal: kapcsolatteszt és csomagpont szinkron gombok.
 */
import './admin.scss';

const config = window.cspAdminSettings || {};

// Megerősítést kérő hivatkozások (pl. napló törlése).
document.addEventListener( 'click', ( event ) => {
	const link = event.target.closest( 'a.csp-confirm' );

	if ( link && ! window.confirm( link.dataset.confirm ) ) {
		event.preventDefault();
	}
} );

document.addEventListener( 'click', async ( event ) => {
	const button = event.target.closest( '.csp-js-action' );

	if ( ! button ) {
		return;
	}

	event.preventDefault();

	const result = button.parentElement.querySelector( '.csp-js-result' );
	const label = button.textContent;
	button.disabled = true;
	button.textContent = config.i18n.working;
	result.textContent = '';
	result.className = 'csp-js-result';

	const body = new window.FormData();
	body.append( 'action', button.dataset.action );
	body.append( 'nonce', config.nonce );

	try {
		const response = await window.fetch( config.ajaxUrl, { method: 'POST', body, credentials: 'same-origin' } );
		const json = await response.json();
		const data = json.data || {};

		result.textContent = data.message || ( json.success ? '' : config.i18n.error );
		result.classList.add( json.success ? 'is-success' : 'is-error' );

		if ( json.success && data.reload ) {
			window.setTimeout( () => window.location.reload(), 1200 );
		}
	} catch ( error ) {
		result.textContent = config.i18n.error;
		result.classList.add( 'is-error' );
	} finally {
		button.disabled = false;
		button.textContent = label;
	}
} );
