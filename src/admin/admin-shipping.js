/**
 * Zóna-beállítások: a díjszabály táblázat sorai egy rejtett JSON mezőbe szinkronizálva
 * (a WooCommerce modal nem kezeli a tömb mezőneveket).
 */
import './admin.scss';

const i18n = ( window.cspAdminShipping && window.cspAdminShipping.i18n ) || {};

function sync( container ) {
	const hidden = container.querySelector( '.csp-cost-rules__value' );
	const key = hidden.dataset.ruleKey || 'w';
	const rules = [];

	container.querySelectorAll( 'tbody tr' ).forEach( ( row ) => {
		const limit = row.querySelector( '.csp-cost-rules__limit' ).value.trim().replace( ',', '.' );
		const price = row.querySelector( '.csp-cost-rules__price' ).value.trim().replace( ',', '.' );

		if ( limit !== '' && price !== '' ) {
			rules.push( { [ key ]: limit, price } );
		}
	} );

	hidden.value = JSON.stringify( rules );
	// A WooCommerce modal a változásra engedélyezi a mentés gombot.
	hidden.dispatchEvent( new window.Event( 'change', { bubbles: true } ) );
	window.jQuery?.( hidden ).trigger( 'change' );
}

function addRow( container ) {
	const row = document.createElement( 'tr' );
	row.innerHTML = `
		<td><input type="number" step="any" min="0" class="csp-cost-rules__limit"></td>
		<td><input type="number" step="any" min="0" class="csp-cost-rules__price"></td>
		<td class="csp-cost-rules__actions"><button type="button" class="button-link csp-cost-rules__remove"><span class="dashicons dashicons-no-alt"></span></button></td>`;
	row.querySelector( '.csp-cost-rules__remove' ).setAttribute( 'aria-label', i18n.remove || 'Remove' );
	container.querySelector( 'tbody' ).append( row );
	row.querySelector( 'input' ).focus();
}

/** A díjszabály táblázatok láthatósága a választott számítási mód szerint. */
function toggleRules( form ) {
	const select = form.querySelector( 'select.csp-cost-by' );

	if ( ! select ) {
		return;
	}

	const mode = select.value;
	const showWeight = [ 'weight', 'all_smaller_wins', 'all_bigger_wins' ].includes( mode );
	const showTotal = [ 'order_total', 'all_smaller_wins', 'all_bigger_wins' ].includes( mode );

	form.querySelectorAll( '.csp-cost-rules[data-rules-for]' ).forEach( ( rules ) => {
		const hidden = rules.dataset.rulesFor === 'weight_rules' ? ! showWeight : ! showTotal;
		const row = rules.closest( 'tr' );

		if ( row ) {
			row.hidden = hidden;

			return;
		}

		// A zóna modalban nincs táblázatsor: a címke a mező előtti testvér elem.
		rules.hidden = hidden;

		if ( rules.previousElementSibling && rules.previousElementSibling.tagName === 'LABEL' ) {
			rules.previousElementSibling.hidden = hidden;
		}
	} );
}

document.addEventListener( 'click', ( event ) => {
	const add = event.target.closest( '.csp-cost-rules__add' );
	const remove = event.target.closest( '.csp-cost-rules__remove' );

	if ( add ) {
		event.preventDefault();
		addRow( add.closest( '.csp-cost-rules' ) );
	} else if ( remove ) {
		event.preventDefault();
		const container = remove.closest( '.csp-cost-rules' );
		remove.closest( 'tr' ).remove();
		sync( container );
	}
} );

document.addEventListener( 'input', ( event ) => {
	const container = event.target.closest( '.csp-cost-rules' );

	if ( container && ! event.target.classList.contains( 'csp-cost-rules__value' ) ) {
		sync( container );
	}
} );

// A számítási mód választó (selectWoo is) változása.
const onModeChange = ( event ) => {
	if ( event.target && event.target.classList && event.target.classList.contains( 'csp-cost-by' ) ) {
		toggleRules( event.target.closest( 'form, .wc-modal-shipping-method-settings, table' ) || document );
	}
};

document.addEventListener( 'change', onModeChange );
window.jQuery?.( document ).on( 'change', 'select.csp-cost-by', onModeChange );

// A WooCommerce zóna modal megnyitásakor.
window.jQuery?.( document.body ).on( 'wc_backbone_modal_loaded', () => {
	document.querySelectorAll( '.wc-modal-shipping-method-settings' ).forEach( toggleRules );
} );

document.addEventListener( 'DOMContentLoaded', () => toggleRules( document ) );
