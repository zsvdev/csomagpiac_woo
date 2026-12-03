/**
 * Blokkos pénztár: csomagpontválasztó a szállítási módok alatt, kliensoldali validációval,
 * valamint a fizetési mód szinkronja (az utánvét díjához).
 */
import './public-path';
import { registerPlugin } from '@wordpress/plugins';
import { useSelect, useDispatch, subscribe, select } from '@wordpress/data';
import { useEffect } from '@wordpress/element';
import { ExperimentalOrderShippingPackages, extensionCartUpdate } from '@woocommerce/blocks-checkout';
import { getSetting } from '@woocommerce/settings';

import { openPointPicker, pointsUrl } from './point-picker/picker';

const data = getSetting( 'csomagpiac_data', {} );
const i18n = ( window.cspPicker && window.cspPicker.i18n ) || {};
const VALIDATION_KEY = 'csomagpiac-pickup-point';
const CART_STORE = 'wc/store/cart';
const VALIDATION_STORE = 'wc/store/validation';

const Pin = () => (
	<span className="csp-icon" aria-hidden="true">
		<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" focusable="false">
			<path d="M20 10c0 6-8 12-8 12S4 16 4 10a8 8 0 0 1 16 0Z" />
			<circle cx="12" cy="10" r="3" />
		</svg>
	</span>
);

const PointCard = ( { point, onChange } ) => {
	if ( ! point ) {
		return (
			<button type="button" className="csp-point-card__open wc-block-components-button wp-element-button contained" onClick={ onChange }>
				<Pin />
				<span>{ i18n.chooseCta }</span>
			</button>
		);
	}

	return (
		<div className="csp-point-card">
			<span className="csp-point-card__icon">
				<Pin />
			</span>
			<span className="csp-point-card__body">
				{ point.typeName && <span className="csp-point-card__type">{ point.typeName }</span> }
				<strong className="csp-point-card__name">{ point.name }</strong>
				<span className="csp-point-card__address">{ `${ point.zip } ${ point.city }, ${ point.address }` }</span>
			</span>
			<button type="button" className="csp-point-card__change" onClick={ onChange }>
				{ i18n.change }
			</button>
		</div>
	);
};

const PickupPointSelector = () => {
	const { methodId, point, postcode, country, validationError } = useSelect( ( selectStore ) => {
		const cart = selectStore( CART_STORE );
		const rates = cart.getShippingRates() || [];
		const selectedRate = ( rates[ 0 ]?.shipping_rates || [] ).find( ( rate ) => rate.selected );
		const cartData = cart.getCartData();
		const selectedPoints = cartData?.extensions?.csomagpiac?.selected_points || {};
		const id = selectedRate?.method_id;

		return {
			methodId: id,
			point: ( id && selectedPoints[ id ] ) || null,
			postcode: cartData?.shippingAddress?.postcode || cartData?.billingAddress?.postcode || '',
			country: cartData?.shippingAddress?.country || cartData?.billingAddress?.country || '',
			validationError: selectStore( VALIDATION_STORE ).getValidationError( VALIDATION_KEY ),
		};
	}, [] );

	const { setValidationErrors, clearValidationError } = useDispatch( VALIDATION_STORE );
	const method = methodId ? data.methods?.[ methodId ] : null;

	// Csomagpont nélkül a rendelés nem adható le: a WooCommerce a "Rendelés" gombnál jeleníti meg a hibát.
	useEffect( () => {
		if ( method && ! point ) {
			setValidationErrors( { [ VALIDATION_KEY ]: { message: i18n.required, hidden: true } } );
		} else {
			clearValidationError( VALIDATION_KEY );
		}
	}, [ method, point, setValidationErrors, clearValidationError ] );

	useEffect( () => () => clearValidationError( VALIDATION_KEY ), [ clearValidationError ] );

	if ( ! method ) {
		return null;
	}

	const open = () =>
		openPointPicker( {
			url: pointsUrl( methodId, method.byCountry ? country : '' ),
			carrier: method.label,
			selectedId: point?.id || null,
			postcode,
			onSelect: ( selected ) =>
				extensionCartUpdate( {
					namespace: 'csomagpiac',
					data: { action: 'select', method: methodId, point: selected.id },
				} ),
		} );

	return (
		<div className="csp-point-field csp-point-field--blocks">
			<p className="csp-point-field__label">{ i18n.fieldLabel }</p>
			<PointCard point={ point } onChange={ open } />
			{ validationError && ! validationError.hidden && (
				<p className="csp-point-field__error" role="alert">
					{ validationError.message }
				</p>
			) }
		</div>
	);
};

const PACKETA_NOTICE_ID = 'csomagpiac-packeta-weight';
const PACKETA_NOTICE_CONTEXT = 'wc/checkout';

// Ha a Packeta csak a 15 kg-os korlát miatt hiányzik a szállítási módok közül, a pénztár tetején jelezzük.
// Szállítási mód nélkül a csomagok slotja nem is jelenik meg, ezért ez a komponens a slot mellett fut.
const PacketaWeightNotice = () => {
	const message = useSelect(
		( selectStore ) => selectStore( CART_STORE ).getCartData()?.extensions?.csomagpiac?.packeta_notice || '',
		[]
	);
	const { createInfoNotice, removeNotice } = useDispatch( 'core/notices' );

	useEffect( () => {
		if ( message ) {
			createInfoNotice( message, { id: PACKETA_NOTICE_ID, context: PACKETA_NOTICE_CONTEXT, isDismissible: false } );
		} else {
			removeNotice( PACKETA_NOTICE_ID, PACKETA_NOTICE_CONTEXT );
		}
	}, [ message, createInfoNotice, removeNotice ] );

	useEffect( () => () => removeNotice( PACKETA_NOTICE_ID, PACKETA_NOTICE_CONTEXT ), [ removeNotice ] );

	return null;
};

registerPlugin( 'csomagpiac-pickup-point', {
	render: () => (
		<>
			<PacketaWeightNotice />
			<ExperimentalOrderShippingPackages>
				<PickupPointSelector />
			</ExperimentalOrderShippingPackages>
		</>
	),
	scope: 'woocommerce-checkout',
} );

// A blokkos pénztár csak leadáskor küldi el a fizetési módot; az utánvét díjához a szerver előbb is tudja.
if ( Array.isArray( data.codGateways ) && data.codGateways.length ) {
	let lastMethod = null;

	subscribe( () => {
		const paymentStore = select( 'wc/store/payment' );
		const active = paymentStore && paymentStore.getActivePaymentMethod ? paymentStore.getActivePaymentMethod() : null;

		if ( ! active || active === lastMethod ) {
			return;
		}

		const relevant = lastMethod === null || data.codGateways.includes( active ) || data.codGateways.includes( lastMethod );
		lastMethod = active;

		if ( relevant ) {
			extensionCartUpdate( { namespace: 'csomagpiac', data: { action: 'payment', method: active } } );
		}
	}, 'wc/store/payment' );
}
