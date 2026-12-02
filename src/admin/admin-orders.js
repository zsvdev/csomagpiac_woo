/**
 * Rendelés szerkesztő doboz, rendelés lista oszlop és tömeges műveletek (folyamatjelzővel).
 */
import '../public-path';
import './admin.scss';
import { openPointPicker, pointsUrl } from '../point-picker/picker';

const config = window.cspAdminOrders || {};
const i18n = config.i18n || {};
const sprintf = ( text, ...values ) => values.reduce( ( result, value, index ) => result.replace( new RegExp( `%(${ index + 1 }\\$)?d` ), value ), text );

/**
 * Egy rendelés művelet az admin-ajax-on.
 *
 * @param {number}       orderId
 * @param {string}       action
 * @param {FormData|null} extra
 */
async function shipmentRequest( orderId, action, extra = null ) {
	const body = extra || new window.FormData();
	body.append( 'action', 'csp_shipment' );
	body.append( 'nonce', config.nonce );
	body.append( 'order_id', String( orderId ) );
	body.append( 'shipment_action', action );

	const response = await window.fetch( config.ajaxUrl, { method: 'POST', body, credentials: 'same-origin' } );
	const json = await response.json().catch( () => null );

	if ( ! json ) {
		return { success: false, data: { message: i18n.error } };
	}

	return json;
}

/** A doboz szerkeszthető mezői (name="csp[…]"). */
function panelFields( panel ) {
	const data = new window.FormData();

	panel.querySelectorAll( '[name^="csp["]' ).forEach( ( input ) => {
		if ( ( input.type === 'checkbox' || input.type === 'radio' ) && ! input.checked ) {
			return;
		}

		data.append( input.name, input.value );
	} );

	return data;
}

function setMessage( container, text, isError ) {
	if ( ! container ) {
		return;
	}

	container.textContent = text || '';
	container.classList.toggle( 'is-error', !! isError );
	container.classList.toggle( 'is-success', ! isError && !! text );
}

function replaceCell( orderId, html ) {
	document.querySelectorAll( `.csp-cell[data-order-id="${ orderId }"]` ).forEach( ( cell ) => {
		if ( html ) {
			cell.outerHTML = html;
		}
	} );
}

function replacePanel( orderId, html ) {
	const panel = document.querySelector( `.csp-panel[data-order-id="${ orderId }"]` );

	if ( panel && html ) {
		panel.outerHTML = html;
	}
}

// ---------------------------------------------------------------------------
// Rendelés szerkesztő doboz
// ---------------------------------------------------------------------------

function renderHistory( panel, history ) {
	const box = panel.querySelector( '.csp-panel__history' );

	if ( ! box ) {
		return;
	}

	box.replaceChildren();

	if ( ! history || ! history.length ) {
		box.textContent = i18n.historyEmpty;
	} else {
		const list = document.createElement( 'ol' );
		list.className = 'csp-history';

		history.forEach( ( event ) => {
			const item = document.createElement( 'li' );
			const date = document.createElement( 'time' );
			date.textContent = event.date;
			item.append( date, document.createTextNode( ' ' + event.status ) );
			list.append( item );
		} );

		box.append( list );
	}

	box.hidden = false;
}

async function runPanelAction( panel, button ) {
	const action = button.dataset.action;
	const orderId = Number( panel.dataset.orderId );

	if ( action === 'delete' && ! window.confirm( i18n.confirmDelete ) ) {
		return;
	}

	const message = panel.querySelector( '.csp-panel__message' );
	const buttons = panel.querySelectorAll( 'button' );
	buttons.forEach( ( item ) => ( item.disabled = true ) );
	panel.classList.add( 'is-busy' );
	setMessage( message, i18n.working, false );

	const fields = [ 'create', 'data', 'save' ].includes( action ) ? panelFields( panel ) : null;
	const result = await shipmentRequest( orderId, action, fields );
	const data = result.data || {};

	if ( action === 'history' && result.success ) {
		buttons.forEach( ( item ) => ( item.disabled = false ) );
		panel.classList.remove( 'is-busy' );
		setMessage( message, '', false );
		renderHistory( panel, data.history );

		return;
	}

	if ( data.panel ) {
		replacePanel( orderId, data.panel );
	} else {
		buttons.forEach( ( item ) => ( item.disabled = false ) );
		panel.classList.remove( 'is-busy' );
	}

	const fresh = document.querySelector( `.csp-panel[data-order-id="${ orderId }"]` );
	setMessage( fresh && fresh.querySelector( '.csp-panel__message' ), data.message || ( result.success ? '' : i18n.error ), ! result.success );
}

function addPackageRow( container ) {
	const list = container.querySelector( '.csp-packages__list' );
	const max = Number( container.dataset.max || 5 );

	if ( ! list || list.children.length >= max ) {
		return;
	}

	const first = list.querySelector( 'li' );
	const row = first.cloneNode( true );
	const input = row.querySelector( 'input' );
	input.value = '';

	if ( ! row.querySelector( '.csp-remove-row' ) ) {
		const remove = document.createElement( 'button' );
		remove.type = 'button';
		remove.className = 'button-link csp-remove-row';
		remove.innerHTML = '<span class="dashicons dashicons-no-alt"></span>';
		row.append( remove );
	}

	list.append( row );
	input.focus();
}

function reindexBoxes( container ) {
	container.querySelectorAll( '.csp-boxes__row' ).forEach( ( row, index ) => {
		row.querySelectorAll( 'input' ).forEach( ( input ) => {
			input.name = input.name.replace( /csp\[boxes\]\[\d+\]/, `csp[boxes][${ index }]` );
		} );
	} );
}

function addBoxRow( container ) {
	const body = container.querySelector( 'tbody' );
	const rows = body.querySelectorAll( '.csp-boxes__row' );

	if ( rows.length >= 99 ) {
		window.alert( i18n.maxBoxes );

		return;
	}

	const row = rows[ rows.length - 1 ].cloneNode( true );
	row.querySelector( 'input' ).value = '';
	body.append( row );
	reindexBoxes( container );
	row.querySelector( 'input' ).focus();
}

function changePoint( panel, section ) {
	const orderId = Number( panel.dataset.orderId );

	openPointPicker( {
		url: pointsUrl( section.dataset.method, section.dataset.country || '' ),
		carrier: section.dataset.carrier,
		selectedId: section.dataset.pointId || null,
		postcode: section.dataset.postcode || '',
		onSelect: async ( point ) => {
			const extra = new window.FormData();
			extra.append( 'point', point.id );
			const result = await shipmentRequest( orderId, 'point', extra );
			const data = result.data || {};

			if ( ! result.success ) {
				throw new Error( data.message || i18n.error );
			}

			replacePanel( orderId, data.panel );
			replaceCell( orderId, data.cell );
		},
	} );
}

document.addEventListener( 'click', ( event ) => {
	const panel = event.target.closest( '.csp-panel' );

	if ( panel ) {
		const action = event.target.closest( '.csp-action' );

		if ( action ) {
			event.preventDefault();
			runPanelAction( panel, action );

			return;
		}

		if ( event.target.closest( '.csp-change-point' ) ) {
			event.preventDefault();
			changePoint( panel, event.target.closest( '.csp-panel__point' ) );

			return;
		}

		if ( event.target.closest( '.csp-add-package' ) ) {
			event.preventDefault();
			addPackageRow( event.target.closest( '.csp-packages' ) );

			return;
		}

		if ( event.target.closest( '.csp-add-box' ) ) {
			event.preventDefault();
			addBoxRow( event.target.closest( '.csp-boxes' ) );

			return;
		}

		const remove = event.target.closest( '.csp-remove-row' );

		if ( remove ) {
			event.preventDefault();
			const boxes = remove.closest( '.csp-boxes' );
			const row = remove.closest( 'li, tr' );

			if ( boxes && boxes.querySelectorAll( '.csp-boxes__row' ).length <= 1 ) {
				return;
			}

			row.remove();

			if ( boxes ) {
				reindexBoxes( boxes );
			}
		}

		return;
	}

	// Rendelés lista: egy sor műveletei.
	const cellButton = event.target.closest( '.csp-cell .csp-action' );

	if ( cellButton ) {
		event.preventDefault();
		event.stopPropagation();
		runCellAction( cellButton );
	}
} );

// ---------------------------------------------------------------------------
// Rendelés lista
// ---------------------------------------------------------------------------

async function runCellAction( button ) {
	const cell = button.closest( '.csp-cell' );
	const orderId = Number( cell.dataset.orderId );

	cell.classList.add( 'is-busy' );
	cell.querySelectorAll( 'button' ).forEach( ( item ) => ( item.disabled = true ) );

	const result = await shipmentRequest( orderId, button.dataset.action );
	const data = result.data || {};

	if ( data.cell ) {
		replaceCell( orderId, data.cell );
	} else {
		cell.classList.remove( 'is-busy' );
		cell.querySelectorAll( 'button' ).forEach( ( item ) => ( item.disabled = false ) );
	}

	const fresh = document.querySelector( `.csp-cell[data-order-id="${ orderId }"]` );
	setMessage( fresh && fresh.querySelector( '.csp-cell__message' ), result.success ? '' : data.message || i18n.error, ! result.success );
}

const BULK = {
	csp_get_labels: { action: 'create', title: () => i18n.bulkCreate },
	csp_send_data: { action: 'data', title: () => i18n.bulkData },
	csp_refresh_shipment_statuses: { action: 'refresh', title: () => i18n.bulkRefresh },
};

function selectedOrderIds( form ) {
	return [ ...form.querySelectorAll( 'input[name="id[]"]:checked, input[name="post[]"]:checked' ) ].map( ( input ) => Number( input.value ) );
}

function bulkModal( title, total ) {
	const overlay = document.createElement( 'div' );
	overlay.className = 'csp-bulk';
	overlay.innerHTML = `
		<div class="csp-bulk__dialog" role="dialog" aria-modal="true" aria-labelledby="csp-bulk-title">
			<h2 id="csp-bulk-title"></h2>
			<div class="csp-bulk__bar"><span></span></div>
			<p class="csp-bulk__progress" aria-live="polite"></p>
			<ul class="csp-bulk__log"></ul>
			<div class="csp-bulk__actions"><button type="button" class="button csp-bulk__stop"></button></div>
		</div>`;
	overlay.querySelector( 'h2' ).textContent = title;
	overlay.querySelector( '.csp-bulk__stop' ).textContent = i18n.bulkCancel;
	document.body.append( overlay );

	const state = { stopped: false };
	const bar = overlay.querySelector( '.csp-bulk__bar span' );
	const progress = overlay.querySelector( '.csp-bulk__progress' );
	const log = overlay.querySelector( '.csp-bulk__log' );
	const stop = overlay.querySelector( '.csp-bulk__stop' );

	stop.addEventListener( 'click', () => {
		if ( state.done ) {
			overlay.remove();
			window.location.reload();
		} else {
			state.stopped = true;
		}
	} );

	return {
		state,
		update( done ) {
			bar.style.width = `${ Math.round( ( done / total ) * 100 ) }%`;
			progress.textContent = sprintf( i18n.bulkProgress, done, total );
		},
		log( orderId, ok, message ) {
			const item = document.createElement( 'li' );
			item.className = ok ? 'is-success' : 'is-error';
			item.textContent = `${ i18n.order } #${ orderId }: ${ ok ? i18n.bulkSuccess : i18n.bulkFailed }${ message ? ' – ' + message : '' }`;
			log.prepend( item );
		},
		finish( ok, failed ) {
			state.done = true;
			progress.textContent = sprintf( i18n.bulkSummary, ok, failed );
			stop.textContent = i18n.bulkClose;
			stop.classList.add( 'button-primary' );
		},
	};
}

async function runBulk( spec, ids ) {
	const modal = bulkModal( spec.title(), ids.length );
	let ok = 0;
	let failed = 0;

	for ( let index = 0; index < ids.length; index++ ) {
		if ( modal.state.stopped ) {
			break;
		}

		const result = await shipmentRequest( ids[ index ], spec.action );
		const data = result.data || {};

		if ( result.success ) {
			ok++;
		} else {
			failed++;
		}

		modal.log( ids[ index ], result.success, result.success ? '' : data.message );
		modal.update( index + 1 );

		if ( data.cell ) {
			replaceCell( ids[ index ], data.cell );
		}
	}

	modal.finish( ok, failed );
}

function interceptBulk( form ) {
	form.addEventListener( 'submit', ( event ) => {
		const submitter = event.submitter;
		const selectName = submitter && submitter.id === 'doaction2' ? 'action2' : 'action';
		const select = form.querySelector( `select[name="${ selectName }"]` ) || form.querySelector( 'select[name="action"]' );
		const value = select ? select.value : '';
		const ids = selectedOrderIds( form );

		if ( ! value.startsWith( 'csp_' ) || ids.length === 0 ) {
			return;
		}

		if ( value === 'csp_print_labels' ) {
			event.preventDefault();
			const url = new window.URL( config.labelUrl );
			url.searchParams.set( 'orders', ids.join( ',' ) );
			window.open( url.toString(), '_blank', 'noopener' );

			return;
		}

		if ( BULK[ value ] ) {
			event.preventDefault();
			runBulk( BULK[ value ], ids );
		}
	} );
}

document.querySelectorAll( '#posts-filter, #wc-orders-filter' ).forEach( interceptBulk );
