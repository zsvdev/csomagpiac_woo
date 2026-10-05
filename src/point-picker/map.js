/**
 * Leaflet térkép marker-klaszterrel. Csak a választó megnyitásakor töltődik be (külön chunk).
 *
 * A markercluster UMD-build a globális L-t bővíti, ezért a Leaflet-et előbb globálissá tesszük.
 */
import L from 'leaflet';
import 'leaflet/dist/leaflet.css';
import 'leaflet.markercluster/dist/MarkerCluster.css';

import { hasCoordinates as HAS_COORDS, ID, LAT, LNG, NAME } from './data';

window.L = window.L || L;

const HUNGARY_CENTER = [ 47.16, 19.5 ];

const pinIcon = ( selected ) =>
	L.divIcon( {
		className: 'csp-map-pin' + ( selected ? ' is-selected' : '' ),
		html: '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>',
		iconSize: [ 32, 32 ],
		iconAnchor: [ 16, 31 ],
		popupAnchor: [ 0, -28 ],
	} );

const clusterIcon = ( cluster ) => {
	const count = cluster.getChildCount();
	const size = count < 10 ? 34 : count < 100 ? 40 : 48;

	return L.divIcon( {
		className: 'csp-map-cluster',
		html: `<span>${ count }</span>`,
		iconSize: [ size, size ],
	} );
};

/**
 * @param {Object}   options
 * @param {Element}  options.element
 * @param {string}   options.tileUrl
 * @param {string}   options.attribution
 * @param {Function} options.popup     (point) => HTMLElement
 */
export async function createMap( { element, tileUrl, attribution, popup } ) {
	await import( /* webpackChunkName: "markercluster" */ 'leaflet.markercluster' );

	const map = L.map( element, { zoomControl: true, attributionControl: true } ).setView( HUNGARY_CENTER, 7 );

	L.tileLayer( tileUrl, { maxZoom: 19, attribution } ).addTo( map );

	const cluster = L.markerClusterGroup( {
		showCoverageOnHover: false,
		maxClusterRadius: 50,
		disableClusteringAtZoom: 16,
		chunkedLoading: true,
		iconCreateFunction: clusterIcon,
	} );
	map.addLayer( cluster );

	const markers = new Map();
	let selectedId = null;

	const fitTo = ( list, maxZoom = 14 ) => {
		const located = list.filter( HAS_COORDS );

		if ( located.length === 0 ) {
			return false;
		}

		map.fitBounds( L.latLngBounds( located.map( ( point ) => [ point[ LAT ], point[ LNG ] ] ) ), {
			padding: [ 30, 30 ],
			maxZoom,
		} );

		return true;
	};

	return {
		setPoints( points, selected ) {
			cluster.clearLayers();
			markers.clear();
			selectedId = selected || null;

			cluster.addLayers(
				points.filter( HAS_COORDS ).map( ( point ) => {
					const marker = L.marker( [ point[ LAT ], point[ LNG ] ], {
						icon: pinIcon( point[ ID ] === selectedId ),
						title: point[ NAME ],
						alt: point[ NAME ],
						keyboard: true,
					} );

					marker.bindPopup( () => popup( point ), { minWidth: 220, maxWidth: 300, autoPanPadding: [ 20, 20 ] } );
					markers.set( point[ ID ], marker );

					return marker;
				} )
			);
		},

		fitTo,

		focus( id ) {
			const marker = markers.get( id );

			if ( marker ) {
				cluster.zoomToShowLayer( marker, () => marker.openPopup() );

				return true;
			}

			return false;
		},

		/** A térkép-kivágatban látható pontok, a középponttól mért távolság szerint. */
		visible( points ) {
			const bounds = map.getBounds();
			const center = map.getCenter();

			return points
				.filter( ( point ) => HAS_COORDS( point ) && bounds.contains( [ point[ LAT ], point[ LNG ] ] ) )
				.map( ( point ) => [ center.distanceTo( [ point[ LAT ], point[ LNG ] ] ), point ] )
				.sort( ( a, b ) => a[ 0 ] - b[ 0 ] )
				.map( ( entry ) => entry[ 1 ] );
		},

		reset() {
			map.setView( HUNGARY_CENTER, 7 );
		},

		locate() {
			return new Promise( ( resolve, reject ) => {
				if ( ! window.navigator.geolocation ) {
					reject( new Error( 'unsupported' ) );

					return;
				}

				window.navigator.geolocation.getCurrentPosition(
					( position ) => {
						map.setView( [ position.coords.latitude, position.coords.longitude ], 14 );
						resolve();
					},
					reject,
					{ enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 }
				);
			} );
		},

		onMove( callback ) {
			map.on( 'moveend', callback );
		},

		closePopup() {
			map.closePopup();
		},

		invalidateSize() {
			map.invalidateSize();
		},

		destroy() {
			map.remove();
			markers.clear();
		},
	};
}
