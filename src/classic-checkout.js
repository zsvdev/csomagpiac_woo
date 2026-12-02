/**
 * Klasszikus (shortcode-os) pénztár és kosár: a kiválasztott csomagpont kártyája és a térképes választó.
 */
import './public-path';
import { openPointPicker, pointsUrl, renderPointCard } from './point-picker/picker';

const settings = window.cspClassicCheckout || {};

const postcode = () => {
	const shipToDifferent = document.querySelector( '#ship-to-different-address-checkbox' );
	const fields = shipToDifferent && shipToDifferent.checked ? [ '#shipping_postcode', '#billing_postcode' ] : [ '#billing_postcode', '#shipping_postcode' ];

	for ( const selector of fields ) {
		const input = document.querySelector( selector );

		if ( input && input.value.trim() ) {
			return input.value.trim();
		}
	}

	// Kosár oldal: a szállítási kalkulátor irányítószáma.
	const calc = document.querySelector( '#calc_shipping_postcode' );

	return calc ? calc.value.trim() : settings.postcode || '';
};

const refreshTotals = () => {
	// A kosár oldalon a pont nem befolyásolja az összeget, ott elég a kártya frissítése.
	if ( window.jQuery && document.querySelector( 'form.checkout' ) ) {
		window.jQuery( document.body ).trigger( 'update_checkout' );
	}
};

const savePoint = async ( methodId, pointId ) => {
	const body = new window.FormData();
	body.append( 'method', methodId );
	body.append( 'point', pointId );
	body.append( 'nonce', settings.nonce );

	const response = await window.fetch( settings.selectUrl, { method: 'POST', body, credentials: 'same-origin' } );
	const json = await response.json().catch( () => null );

	if ( ! response.ok || ! json || ! json.success ) {
		throw new Error( ( json && json.data && json.data.message ) || '' );
	}

	return json.data.point;
};

const mount = ( field ) => {
	if ( field.dataset.mounted ) {
		return;
	}

	field.dataset.mounted = '1';

	const methodId = field.dataset.method;
	let point = field.dataset.point ? JSON.parse( field.dataset.point ) : null;

	const open = () =>
		openPointPicker( {
			url: pointsUrl( methodId, field.dataset.country || '' ),
			carrier: field.dataset.carrier,
			selectedId: point ? point.id : null,
			postcode: postcode(),
			onSelect: async ( selected ) => {
				point = await savePoint( methodId, selected.id );
				render();
				refreshTotals();
			},
		} );

	const render = () => {
		field.querySelector( '.csp-point-field__ui' )?.remove();
		const ui = document.createElement( 'div' );
		ui.className = 'csp-point-field__ui';
		ui.append( renderPointCard( point, { onChange: open } ) );
		field.prepend( ui );
		field.querySelector( '.csp-point-field__fallback' )?.setAttribute( 'hidden', '' );
	};

	render();
};

const mountAll = () => document.querySelectorAll( '.csp-point-field[data-method]' ).forEach( mount );

const init = () => {
	mountAll();

	const jQuery = window.jQuery;

	if ( jQuery ) {
		jQuery( document.body ).on( 'updated_checkout updated_cart_totals updated_shipping_method', mountAll );

		// Az utánvét díja a fizetési módtól függ: váltáskor frissítjük az összesítőt.
		jQuery( 'form.checkout' ).on( 'change', 'input[name="payment_method"]', () => jQuery( document.body ).trigger( 'update_checkout' ) );
	}
};

if ( document.readyState === 'loading' ) {
	document.addEventListener( 'DOMContentLoaded', init );
} else {
	init();
}
