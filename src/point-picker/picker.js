/**
 * Térképes csomagpontválasztó modal (keretrendszer nélkül, a klasszikus és a blokkos pénztár és az admin is ezt használja).
 *
 * Asztali nézet: balra a térkép, jobbra a kereső és a lista. Mobilon alulról felcsúszó lap: kereső, térkép, lista.
 * Ha a térkép nem tölthető be, a kereső és a lista akkor is működik.
 */
import './picker.scss';

import {
	ADDRESS,
	CITY,
	HOURS,
	ID,
	LIST_LIMIT,
	NAME,
	TYPE,
	ZIP,
	formatAddress,
	loadPoints,
	nearPostcode,
	openingHours,
	search,
} from './data';

const config = () => window.cspPicker || {};
const t = ( key, fallback = '' ) => ( config().i18n && config().i18n[ key ] ) || fallback;
const sprintf = ( text, ...values ) => values.reduce( ( result, value ) => result.replace( /%(\d\$)?[sd]/, value ), text );

const el = ( tag, attributes = {}, children = [] ) => {
	const node = document.createElement( tag );

	Object.entries( attributes ).forEach( ( [ key, value ] ) => {
		if ( value === null || value === undefined || value === false ) {
			return;
		}

		if ( key === 'className' ) {
			node.className = value;
		} else if ( key === 'text' ) {
			node.textContent = value;
		} else if ( key.startsWith( 'on' ) && typeof value === 'function' ) {
			node.addEventListener( key.slice( 2 ).toLowerCase(), value );
		} else {
			node.setAttribute( key, value === true ? '' : value );
		}
	} );

	( Array.isArray( children ) ? children : [ children ] ).filter( Boolean ).forEach( ( child ) => {
		node.append( typeof child === 'string' ? document.createTextNode( child ) : child );
	} );

	return node;
};

const icon = ( name ) => {
	const paths = {
		close: '<path d="M18 6 6 18M6 6l12 12"/>',
		search: '<circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/>',
		locate: '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/><circle cx="12" cy="12" r="8"/>',
		pin: '<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/>',
		clock: '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
	};
	const span = el( 'span', { className: 'csp-icon', 'aria-hidden': 'true' } );
	span.innerHTML = `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" focusable="false">${ paths[ name ] }</svg>`;

	return span;
};

/** A pont adatai a hívónak. */
export const toPublicPoint = ( point, types ) => ( {
	id: point[ ID ],
	typeId: point[ TYPE ],
	typeName: types[ point[ TYPE ] ] || '',
	name: point[ NAME ],
	zip: point[ ZIP ],
	city: point[ CITY ],
	address: point[ ADDRESS ],
	lat: point[ 1 ],
	lng: point[ 2 ],
	openHours: point[ HOURS ],
} );

class PointPicker {
	constructor() {
		this.root = null;
		this.map = null;
		this.mapFailed = false;
		this.points = [];
		this.types = {};
		this.options = {};
		this.searchTimer = null;
		this.opener = null;
		this.busy = false;
		this.onKeyDown = this.onKeyDown.bind( this );
	}

	build() {
		if ( this.root ) {
			return;
		}

		this.searchInput = el( 'input', {
			type: 'search',
			className: 'csp-picker__search-input',
			placeholder: t( 'searchPlaceholder', 'Postcode, city or address' ),
			'aria-label': t( 'searchLabel', 'Search pickup points' ),
			autocomplete: 'off',
			onInput: () => this.onSearch(),
			onKeydown: ( event ) => {
				if ( event.key === 'Enter' ) {
					event.preventDefault();
					this.onSearch( true );
				}
			},
		} );

		this.locateButton = el( 'button', { type: 'button', className: 'csp-picker__locate', onClick: () => this.locate() }, [
			icon( 'locate' ),
			el( 'span', { text: t( 'locate', 'My location' ) } ),
		] );

		this.count = el( 'p', { className: 'csp-picker__count', 'aria-live': 'polite' } );
		this.message = el( 'p', { className: 'csp-picker__message', role: 'alert', hidden: true } );
		this.list = el( 'ul', { className: 'csp-picker__list', role: 'list' } );
		this.mapElement = el( 'div', { className: 'csp-picker__map' } );
		this.overlay = el( 'div', { className: 'csp-picker__overlay' } );
		this.title = el( 'h2', { className: 'csp-picker__title', id: 'csp-picker-title', text: t( 'title', 'Choose a pickup point' ) } );
		this.subtitle = el( 'p', { className: 'csp-picker__eyebrow' } );

		this.dialog = el(
			'div',
			{ className: 'csp-picker__dialog', role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': 'csp-picker-title' },
			[
				el( 'header', { className: 'csp-picker__header' }, [
					el( 'div', {}, [ this.subtitle, this.title ] ),
					el( 'button', { type: 'button', className: 'csp-picker__close', 'aria-label': t( 'close', 'Close' ), onClick: () => this.close() }, [ icon( 'close' ) ] ),
				] ),
				el( 'div', { className: 'csp-picker__body' }, [
					el( 'div', { className: 'csp-picker__search' }, [
						el( 'label', { className: 'csp-picker__search-field' }, [ icon( 'search' ), this.searchInput ] ),
						this.locateButton,
					] ),
					el( 'div', { className: 'csp-picker__map-wrap' }, [ this.mapElement, this.overlay ] ),
					el( 'div', { className: 'csp-picker__results' }, [ this.count, this.message, this.list ] ),
				] ),
			]
		);

		this.root = el( 'div', { className: 'csp-picker', hidden: true }, [
			el( 'div', { className: 'csp-picker__backdrop', onClick: () => this.close() } ),
			this.dialog,
		] );

		document.body.append( this.root );
	}

	/**
	 * @param {Object}   options
	 * @param {string}   options.url        A pontok REST URL-je.
	 * @param {string}   options.carrier    A szállító neve (fejléc).
	 * @param {?string}  options.selectedId
	 * @param {?string}  options.postcode
	 * @param {Function} options.onSelect   (point) => Promise|void
	 */
	async open( options ) {
		this.build();
		this.options = options;
		this.opener = document.activeElement;
		this.busy = false;
		this.subtitle.textContent = options.carrier || '';
		this.searchInput.value = '';
		this.showMessage( '' );
		this.setOverlay( 'loading', t( 'loading', 'Loading pickup points…' ) );
		this.list.replaceChildren();
		this.count.textContent = '';

		this.root.hidden = false;
		document.documentElement.classList.add( 'csp-picker-open' );
		document.addEventListener( 'keydown', this.onKeyDown );
		window.requestAnimationFrame( () => this.root.classList.add( 'is-open' ) );
		window.setTimeout( () => this.searchInput.focus( { preventScroll: true } ), 50 );

		try {
			const data = await loadPoints( options.url );
			this.points = data.points;
			this.types = data.types;
		} catch ( error ) {
			this.setOverlay( 'error', t( 'loadError', 'The pickup points could not be loaded. Please try again.' ) );

			return;
		}

		if ( this.points.length === 0 ) {
			this.setOverlay( 'empty', t( 'empty', 'No pickup points are available for this shipping method yet.' ) );

			return;
		}

		await this.ensureMap();
		this.setOverlay( null );

		if ( this.map ) {
			this.map.setPoints( this.points, options.selectedId );
			window.setTimeout( () => {
				this.map.invalidateSize();
				this.initialView();
			}, 300 );
		} else {
			this.initialView();
		}
	}

	async ensureMap() {
		if ( this.map || this.mapFailed ) {
			return;
		}

		try {
			const { createMap } = await import( /* webpackChunkName: "point-map" */ './map' );
			this.map = await createMap( {
				element: this.mapElement,
				tileUrl: config().tileUrl,
				attribution: config().attribution,
				popup: ( point ) => this.popup( point ),
			} );
			this.map.onMove( () => {
				if ( this.searchInput.value.trim() === '' ) {
					this.renderList();
				}
			} );
		} catch ( error ) {
			// Térkép nélkül a kereső és a lista továbbra is használható.
			window.console?.warn( 'Csomagpiac: map unavailable', error );
			this.mapFailed = true;
			this.root.classList.add( 'is-map-less' );
		}
	}

	initialView() {
		const selected = this.options.selectedId && this.points.find( ( point ) => point[ ID ] === this.options.selectedId );

		if ( selected && this.map && this.map.focus( selected[ ID ] ) ) {
			this.renderList();

			return;
		}

		const near = nearPostcode( this.points, this.options.postcode );

		if ( this.map ) {
			if ( ! near || ! this.map.fitTo( near.points, near.maxZoom ) ) {
				this.map.reset();
			}
		}

		this.renderList( near ? near.points : null );
	}

	onSearch( immediate = false ) {
		window.clearTimeout( this.searchTimer );
		this.searchTimer = window.setTimeout(
			() => {
				const query = this.searchInput.value;
				const results = this.renderList();

				if ( this.map && query.trim().length >= 2 && results.length ) {
					this.map.fitTo( results.slice( 0, 500 ), 13 );
				}
			},
			immediate ? 0 : 250
		);
	}

	/** A lista frissítése; üres keresésnél a térkép-kivágat pontjai. */
	renderList( fallback = null ) {
		const query = this.searchInput.value.trim();
		let results;

		if ( query !== '' ) {
			results = search( this.points, query );
		} else if ( this.map ) {
			results = this.map.visible( this.points );
		} else {
			results = fallback || this.points;
		}

		this.count.textContent = this.countText( results.length, query !== '' );
		this.list.replaceChildren( ...results.slice( 0, LIST_LIMIT ).map( ( point ) => this.listItem( point ) ) );

		return results;
	}

	countText( total, searching ) {
		if ( total === 0 ) {
			return searching ? t( 'noResults', 'No pickup point matches your search.' ) : t( 'noneInView', 'No pickup points here. Zoom out or search.' );
		}

		const text = searching ? t( 'resultsCount', '%d results' ) : t( 'inViewCount', '%d pickup points in this area' );
		const suffix = total > LIST_LIMIT ? ' ' + sprintf( t( 'firstShown', '(first %d shown)' ), LIST_LIMIT ) : '';

		return sprintf( text, total ) + suffix;
	}

	listItem( point ) {
		const isSelected = point[ ID ] === this.options.selectedId;
		const type = this.types[ point[ TYPE ] ] || '';

		const chooseButton = el( 'button', {
			type: 'button',
			className: 'csp-picker__choose' + ( isSelected ? ' is-selected' : '' ),
			onClick: ( event ) => this.choose( point, event.currentTarget ),
			'aria-label': sprintf( t( 'chooseNamed', 'Choose %s' ), point[ NAME ] ),
		}, isSelected ? t( 'selected', 'Selected' ) : t( 'choose', 'Choose' ) );

		const details = el( 'button', {
			type: 'button',
			className: 'csp-picker__item-main',
			onClick: () => this.focusPoint( point ),
			'aria-label': sprintf( t( 'showOnMap', 'Show %s on the map' ), point[ NAME ] ),
		}, [
			type ? el( 'span', { className: 'csp-picker__badge', text: type } ) : null,
			el( 'span', { className: 'csp-picker__item-name', text: point[ NAME ] } ),
			el( 'span', { className: 'csp-picker__item-address', text: formatAddress( point ) } ),
		] );

		return el( 'li', { className: 'csp-picker__item' + ( isSelected ? ' is-selected' : '' ) }, [ details, chooseButton ] );
	}

	focusPoint( point ) {
		if ( ! this.map ) {
			return;
		}

		// Mobilon a lista a térkép alatt van: a megnyíló buborék látszódjon.
		if ( window.matchMedia( '(max-width: 781px)' ).matches ) {
			this.mapElement.scrollIntoView( { block: 'nearest', behavior: 'smooth' } );
		}

		this.map.focus( point[ ID ] );
	}

	popup( point ) {
		const hours = openingHours( point[ HOURS ], t( 'days', {} ), t( 'closed', 'closed' ) );
		const button = el( 'button', {
			type: 'button',
			className: 'csp-picker__popup-choose',
			onClick: ( event ) => this.choose( point, event.currentTarget ),
		}, point[ ID ] === this.options.selectedId ? t( 'selected', 'Selected' ) : t( 'chooseThis', 'Choose this point' ) );

		return el( 'div', { className: 'csp-picker__popup' }, [
			el( 'p', { className: 'csp-picker__popup-type', text: this.types[ point[ TYPE ] ] || '' } ),
			el( 'p', { className: 'csp-picker__popup-name', text: point[ NAME ] } ),
			el( 'p', { className: 'csp-picker__popup-address', text: formatAddress( point ) } ),
			hours.length
				? el( 'details', { className: 'csp-picker__hours' }, [
					el( 'summary', {}, [ icon( 'clock' ), t( 'openingHours', 'Opening hours' ) ] ),
					el( 'dl', {}, hours.flatMap( ( [ day, time ] ) => [ el( 'dt', { text: day } ), el( 'dd', { text: time } ) ] ) ),
				] )
				: null,
			button,
		] );
	}

	async choose( point, button ) {
		if ( this.busy ) {
			return;
		}

		this.busy = true;
		this.showMessage( '' );
		const label = button ? button.textContent : '';

		if ( button ) {
			button.disabled = true;
			button.textContent = t( 'saving', 'Saving…' );
		}

		try {
			await this.options.onSelect?.( toPublicPoint( point, this.types ) );
			this.options.selectedId = point[ ID ];
			this.close();
		} catch ( error ) {
			this.showMessage( ( error && error.message ) || t( 'saveError', 'The pickup point could not be saved. Please try again.' ) );

			if ( button ) {
				button.disabled = false;
				button.textContent = label;
			}
		} finally {
			this.busy = false;
		}
	}

	async locate() {
		if ( ! this.map ) {
			return;
		}

		this.locateButton.disabled = true;
		this.showMessage( '' );

		try {
			await this.map.locate();
			this.searchInput.value = '';
			this.renderList();
		} catch ( error ) {
			this.showMessage( t( 'locateError', 'Your location could not be determined. Search by postcode or city instead.' ) );
		} finally {
			this.locateButton.disabled = false;
		}
	}

	setOverlay( state, text = '' ) {
		this.overlay.dataset.state = state || '';
		this.overlay.hidden = ! state;
		this.overlay.textContent = text;
	}

	showMessage( text ) {
		this.message.textContent = text;
		this.message.hidden = ! text;
	}

	onKeyDown( event ) {
		if ( event.key === 'Escape' ) {
			event.preventDefault();
			this.close();

			return;
		}

		if ( event.key !== 'Tab' ) {
			return;
		}

		// Fókuszcsapda a párbeszédablakon belül.
		const focusable = [ ...this.dialog.querySelectorAll( 'button:not([disabled]), input, summary, a[href], [tabindex]:not([tabindex="-1"])' ) ].filter(
			( node ) => node.offsetParent !== null
		);

		if ( focusable.length === 0 ) {
			return;
		}

		const first = focusable[ 0 ];
		const last = focusable[ focusable.length - 1 ];

		if ( event.shiftKey && document.activeElement === first ) {
			event.preventDefault();
			last.focus();
		} else if ( ! event.shiftKey && document.activeElement === last ) {
			event.preventDefault();
			first.focus();
		}
	}

	close() {
		if ( ! this.root || this.root.hidden ) {
			return;
		}

		window.clearTimeout( this.searchTimer );
		this.map?.closePopup();
		this.root.classList.remove( 'is-open' );
		this.root.hidden = true;
		document.documentElement.classList.remove( 'csp-picker-open' );
		document.removeEventListener( 'keydown', this.onKeyDown );

		if ( this.opener && typeof this.opener.focus === 'function' && document.contains( this.opener ) ) {
			this.opener.focus( { preventScroll: true } );
		}

		this.options.onClose?.();
	}
}

let instance = null;

/**
 * A választó megnyitása.
 *
 * @param {Object} options Lásd PointPicker.open().
 */
export function openPointPicker( options ) {
	if ( ! instance ) {
		instance = new PointPicker();
	}

	return instance.open( options );
}

/**
 * A REST URL egy szállítási módhoz.
 *
 * @param {string} methodId
 * @param {string} country  Külföldi (Packeta) módnál a szállítási cím országa: csak annak a pontjai jönnek.
 */
export function pointsUrl( methodId, country = '' ) {
	const base = config().restUrl || '';
	const url = base + ( base.includes( '?' ) ? '&' : '?' ) + 'method=' + encodeURIComponent( methodId );

	return country ? url + '&country=' + encodeURIComponent( String( country ).toUpperCase() ) : url;
}

/**
 * Kiválasztott pont kártyája (pénztár, admin).
 *
 * @param {Object}  point
 * @param {Object}  options
 * @param {Function} options.onChange
 * @param {boolean}  options.disabled
 */
export function renderPointCard( point, { onChange, disabled = false } = {} ) {
	if ( ! point ) {
		return el(
			'button',
			{ type: 'button', className: 'csp-point-card__open button', onClick: onChange, disabled },
			[ icon( 'pin' ), el( 'span', { text: t( 'chooseCta', 'Choose a pickup point' ) } ) ]
		);
	}

	return el( 'div', { className: 'csp-point-card' }, [
		el( 'span', { className: 'csp-point-card__icon' }, [ icon( 'pin' ) ] ),
		el( 'span', { className: 'csp-point-card__body' }, [
			point.typeName ? el( 'span', { className: 'csp-point-card__type', text: point.typeName } ) : null,
			el( 'strong', { className: 'csp-point-card__name', text: point.name } ),
			el( 'span', { className: 'csp-point-card__address', text: `${ point.zip } ${ point.city }, ${ point.address }` } ),
		] ),
		disabled
			? null
			: el( 'button', { type: 'button', className: 'csp-point-card__change', onClick: onChange }, t( 'change', 'Change' ) ),
	] );
}
