/**
 * Csomagpontok betöltése és keresése (térkép nélkül is működik).
 *
 * Egy pont: [id, lat, lng, typeId, name, zip, city, address, openHours] – lásd PointsRepository::compact_for_types().
 */

export const ID = 0;
export const LAT = 1;
export const LNG = 2;
export const TYPE = 3;
export const NAME = 4;
export const ZIP = 5;
export const CITY = 6;
export const ADDRESS = 7;
export const HOURS = 8;

export const LIST_LIMIT = 60;

const cache = new Map();

/**
 * @param {string} url A REST végpont (…/csomagpiac/v1/points?method=…).
 * @return {Promise<{types: Object<number,string>, points: Array}>}
 */
export function loadPoints( url ) {
	if ( ! cache.has( url ) ) {
		const request = window
			.fetch( url, { credentials: 'same-origin', headers: { Accept: 'application/json' } } )
			.then( ( response ) => {
				if ( ! response.ok ) {
					throw new Error( `HTTP ${ response.status }` );
				}

				return response.json();
			} )
			.then( ( json ) => ( {
				types: json.types || {},
				points: Array.isArray( json.points ) ? json.points : [],
			} ) );

		request.catch( () => cache.delete( url ) );
		cache.set( url, request );
	}

	return cache.get( url );
}

export const normalize = ( value ) =>
	String( value ?? '' )
		.toLocaleLowerCase( 'hu-HU' )
		.normalize( 'NFD' )
		.replace( /[̀-ͯ]/g, '' )
		.trim();

export const hasCoordinates = ( point ) => point[ LAT ] !== null && point[ LNG ] !== null;

export const formatAddress = ( point ) => `${ point[ ZIP ] } ${ point[ CITY ] }, ${ point[ ADDRESS ] }`.trim();

/**
 * Szabad szavas keresés: irányítószám-előtag, város-előtag, név, cím vagy azonosító.
 *
 * @param {Array}  points
 * @param {string} query
 */
export function search( points, query ) {
	const needle = normalize( query );

	if ( needle === '' ) {
		return points;
	}

	const words = needle.split( /\s+/ ).filter( Boolean );

	return points.filter( ( point ) => {
		const haystack = point._search || ( point._search = normalize( `${ point[ ZIP ] } ${ point[ CITY ] } ${ point[ NAME ] } ${ point[ ADDRESS ] }` ) );

		if ( normalize( point[ ID ] ) === needle ) {
			return true;
		}

		return words.every( ( word ) => {
			if ( /^\d+$/.test( word ) ) {
				return point[ ZIP ].startsWith( word ) || haystack.includes( word );
			}

			return haystack.includes( word );
		} );
	} );
}

/**
 * Az irányítószámhoz legközelebbi pontok (pontos egyezés, majd 3 és 2 jegyű előtag).
 *
 * @param {Array}  points
 * @param {string} postcode
 * @return {{points: Array, maxZoom: number}|null}
 */
export function nearPostcode( points, postcode ) {
	const zip = String( postcode || '' ).replace( /\s+/g, '' );

	if ( zip.length < 2 ) {
		return null;
	}

	const steps = [
		[ ( point ) => point[ ZIP ] === zip, 14 ],
		[ ( point ) => point[ ZIP ].startsWith( zip.slice( 0, 3 ) ), 13 ],
		[ ( point ) => point[ ZIP ].startsWith( zip.slice( 0, 2 ) ), 12 ],
	];

	for ( const [ matches, maxZoom ] of steps ) {
		const found = points.filter( matches );

		if ( found.length ) {
			return { points: found, maxZoom };
		}
	}

	return null;
}

/**
 * Nyitvatartás sorai: [[napnév, idő], …].
 *
 * @param {string|null}           value
 * @param {Object<string,string>} dayLabels
 * @param {string}                closedLabel
 */
export function openingHours( value, dayLabels, closedLabel ) {
	if ( ! value ) {
		return [];
	}

	return String( value )
		.split( /\r?\n/ )
		.map( ( line ) => line.trim() )
		.filter( Boolean )
		.map( ( line ) => {
			const match = line.match( /^([^:]+):\s*(.*)$/ );

			if ( ! match ) {
				return [ '', line ];
			}

			const day = normalize( match[ 1 ] );

			return [ dayLabels[ day ] || match[ 1 ], match[ 2 ] || closedLabel ];
		} );
}
