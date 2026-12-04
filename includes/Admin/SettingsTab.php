<?php
/**
 * A Csomagpiac beállítások fül (WooCommerce Settings API).
 *
 * @package Csomagpiac\WooCommerce
 */

namespace Csomagpiac\WooCommerce\Admin;

use Csomagpiac\WooCommerce\Api\AccountCache;
use Csomagpiac\WooCommerce\Carriers\Packeta;
use Csomagpiac\WooCommerce\Orders\LargePayloadBuilder;
use Csomagpiac\WooCommerce\Orders\ShipmentStatus;
use Csomagpiac\WooCommerce\Orders\StatusSync;
use Csomagpiac\WooCommerce\Plugin;
use Csomagpiac\WooCommerce\Points\PointsSync;
use Csomagpiac\WooCommerce\Settings\Settings;
use Csomagpiac\WooCommerce\Updates\GitHubUpdater;

defined( 'ABSPATH' ) || exit;

final class SettingsTab extends \WC_Settings_Page {

	public function __construct( private readonly Plugin $plugin ) {
		$this->id    = SettingsPage::TAB;
		$this->label = 'Csomagpiac';

		parent::__construct();

		add_action( 'woocommerce_admin_field_csp_connection', array( $this, 'render_connection' ) );
		add_action( 'woocommerce_admin_field_csp_points_status', array( $this, 'render_points_status' ) );
		add_action( 'woocommerce_admin_field_csp_status_mapping', array( $this, 'render_status_mapping' ) );
		add_action( 'woocommerce_admin_field_csp_status_sync_status', array( $this, 'render_status_sync_status' ) );
		add_action( 'woocommerce_admin_field_csp_pannonxp_status', array( $this, 'render_pannonxp_status' ) );
		add_action( 'woocommerce_admin_field_csp_packeta_status', array( $this, 'render_packeta_status' ) );
		add_action( 'woocommerce_admin_field_csp_update_status', array( $this, 'render_update_status' ) );
	}

	/**
	 * @return array<string, string>
	 */
	protected function get_own_sections() {
		return array(
			''         => __( 'General', 'csomagpiac-woocommerce' ),
			'points'   => __( 'Pickup points & map', 'csomagpiac-woocommerce' ),
			'pannonxp' => __( 'Pannon XP', 'csomagpiac-woocommerce' ),
			'packeta'  => __( 'Packeta', 'csomagpiac-woocommerce' ),
			'tracking' => __( 'Tracking & statuses', 'csomagpiac-woocommerce' ),
			'log'      => __( 'Log', 'csomagpiac-woocommerce' ),
		);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_settings_for_log_section() {
		return array(
			array(
				'title' => __( 'Log', 'csomagpiac-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Errors and important events of the plugin (API errors, label creation, synchronisation, failed checkouts) are logged here.', 'csomagpiac-woocommerce' ),
				'id'    => 'csp_log',
			),
			array(
				'type' => 'csp_log_viewer',
				'id'   => 'csp_log_viewer',
			),
			array(
				'title'   => __( 'Detailed logging', 'csomagpiac-woocommerce' ),
				'desc'    => __( 'Also log every API request and response (for troubleshooting; the API token is never logged, but shipment data including the recipient\'s contact details is). Turn it off when no longer needed.', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'debug_log' ),
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'csp_log',
			),
		);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_settings_for_default_section() {
		$defaults  = Settings::defaults();
		$locations = $this->plugin->account()->sender_locations();

		$settings = array(
			array(
				'title' => __( 'Connection', 'csomagpiac-woocommerce' ),
				'type'  => 'title',
				'desc'  => sprintf(
					/* translators: %s: link to the Csomagpiac customer portal */
					__( 'Generate an API token in the Csomagpiac customer portal (%s) and paste it here.', 'csomagpiac-woocommerce' ),
					'<a href="https://bestr.csomagpiac.hu/ugyfel-v2" target="_blank" rel="noopener">bestr.csomagpiac.hu</a>'
				),
				'id'    => 'csp_connection',
			),
			array(
				'title'       => __( 'API token', 'csomagpiac-woocommerce' ),
				'id'          => SettingsPage::field( 'token' ),
				'type'        => 'password',
				'default'     => '',
				'css'         => 'min-width:420px',
				'custom_attributes' => array( 'autocomplete' => 'off' ),
			),
			array(
				'title'   => __( 'Test mode', 'csomagpiac-woocommerce' ),
				'desc'    => __( 'Connect to the Csomagpiac demo system (demo.csomagpiac.hu)', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'dev_mode' ),
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'type' => 'csp_connection',
				'id'   => 'csp_connection_status',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'csp_connection',
			),
			array(
				'title' => __( 'Shipping', 'csomagpiac-woocommerce' ),
				'type'  => 'title',
				'id'    => 'csp_shipping',
			),
			array(
				'title'    => __( 'Default pickup address', 'csomagpiac-woocommerce' ),
				'desc'     => __( 'Where the courier collects the parcels. Can be changed per order.', 'csomagpiac-woocommerce' ),
				'desc_tip' => true,
				'id'       => SettingsPage::field( 'pickup_loc' ),
				'type'     => 'select',
				'class'    => 'wc-enhanced-select',
				'css'      => 'min-width:420px',
				'default'  => '',
				'options'  => array( '' => __( 'Default from the Csomagpiac account', 'csomagpiac-woocommerce' ) ) + $locations,
			),
			array(
				'title'             => __( 'Default parcel weight (kg)', 'csomagpiac-woocommerce' ),
				'desc'              => __( 'Used when the products have no weight.', 'csomagpiac-woocommerce' ),
				'desc_tip'          => true,
				'id'                => SettingsPage::field( 'default_weight' ),
				'type'              => 'number',
				'default'           => $defaults['default_weight'],
				'custom_attributes' => array(
					'step' => '0.1',
					'min'  => '0.1',
				),
			),
			array(
				'title'    => __( 'Shop ID', 'csomagpiac-woocommerce' ),
				'desc'     => __( 'Any name. Needed when several shops use the same Csomagpiac account: it keeps their order numbers apart.', 'csomagpiac-woocommerce' ),
				'desc_tip' => true,
				'id'       => SettingsPage::field( 'shop_id' ),
				'type'     => 'text',
				'default'  => $defaults['shop_id'],
			),
			array(
				'title'   => __( 'Customer note', 'csomagpiac-woocommerce' ),
				'desc'    => __( 'Do not send the customer\'s order note to the courier', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'disable_observation' ),
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title'   => __( 'Label format', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'label_format' ),
				'type'    => 'radio',
				'default' => 'a6',
				'options' => array(
					'a6' => __( 'A6 – for label printers', 'csomagpiac-woocommerce' ),
					'a4' => __( 'A4 page', 'csomagpiac-woocommerce' ),
				),
			),
			array(
				'title'   => __( 'Bulk printing', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'bulk_layout' ),
				'type'    => 'radio',
				'default' => '4up',
				'options' => array(
					'4up'    => __( '4 labels on one A4 sheet', 'csomagpiac-woocommerce' ),
					'single' => __( 'One label per page', 'csomagpiac-woocommerce' ),
				),
			),
			array(
				'title'    => __( 'MPL value insurance', 'csomagpiac-woocommerce' ),
				'desc'     => __( 'Insure every MPL shipment for the value of the ordered products (up to the carrier limit)', 'csomagpiac-woocommerce' ),
				'desc_tip' => __( 'MPL declared value (insurance) is charged as a percentage of the insured value. Up to 1,000,000 Ft, to a parcel locker 500,000 Ft, dropped off at a parcel locker 400,000 Ft. The value can be changed or removed on each order before the label is created. The other carriers (DPD, Foxpost/Packeta) do not support it.', 'csomagpiac-woocommerce' ),
				'id'       => SettingsPage::field( 'mpl_insurance' ),
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'csp_shipping',
			),
			array(
				'title' => __( 'Prices', 'csomagpiac-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'The prices of the shipping methods are set per shipping zone (WooCommerce → Settings → Shipping).', 'csomagpiac-woocommerce' ),
				'id'    => 'csp_prices',
			),
			array(
				'title'   => __( 'Tax status', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'tax_status' ),
				'type'    => 'select',
				'default' => 'taxable',
				'options' => array(
					'taxable' => __( 'Taxable', 'csomagpiac-woocommerce' ),
					'none'    => __( 'None', 'csomagpiac-woocommerce' ),
				),
			),
			array(
				'title'   => __( 'Prices include tax', 'csomagpiac-woocommerce' ),
				'desc'    => __( 'The shipping prices and cash on delivery fees entered are gross amounts', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'cost_with_tax' ),
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title'    => __( 'Cash on delivery payment methods', 'csomagpiac-woocommerce' ),
				'desc'     => __( 'The cash on delivery fee is added and the order total is collected by the courier for these payment methods.', 'csomagpiac-woocommerce' ),
				'desc_tip' => true,
				'id'       => SettingsPage::field( 'cod_gateways' ),
				'type'     => 'multiselect',
				'class'    => 'wc-enhanced-select',
				'css'      => 'min-width:420px',
				'default'  => array( 'cod' ),
				'options'  => self::payment_gateways(),
			),
			array(
				'type' => 'sectionend',
				'id'   => 'csp_prices',
			),
			array(
				'title' => __( 'Updates', 'csomagpiac-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'New versions are published on GitHub. When one is available, WordPress offers it on the Plugins and Dashboard → Updates pages like any other plugin update.', 'csomagpiac-woocommerce' ),
				'id'    => 'csp_updates',
			),
			array(
				'title'   => __( 'Check for updates', 'csomagpiac-woocommerce' ),
				'desc'    => __( 'Look for new versions of the plugin on GitHub (only the release data is downloaded, nothing is sent about the shop)', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'update_check' ),
				'type'    => 'checkbox',
				'default' => 'yes',
			),
			array(
				'type' => 'csp_update_status',
				'id'   => 'csp_update_status',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'csp_updates',
			),
			array(
				'title' => __( 'Uninstall', 'csomagpiac-woocommerce' ),
				'type'  => 'title',
				'id'    => 'csp_uninstall',
			),
			array(
				'title'   => __( 'Remove data', 'csomagpiac-woocommerce' ),
				'desc'    => __( 'Delete the settings, pickup points and labels when the plugin is deleted (order data is kept)', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'delete_data_on_uninstall' ),
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'csp_uninstall',
			),
		);

		return $settings;
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_settings_for_points_section() {
		return array(
			array(
				'title' => __( 'Pickup points', 'csomagpiac-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'The pickup points of the carriers enabled in your account are downloaded daily and stored in your shop, so the checkout map is fast and never exposes your API token.', 'csomagpiac-woocommerce' ),
				'id'    => 'csp_points',
			),
			array(
				'type' => 'csp_points_status',
				'id'   => 'csp_points_status',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'csp_points',
			),
			array(
				'title' => __( 'Map', 'csomagpiac-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'By default the map uses OpenStreetMap tiles. For a busy shop, use a tile provider that allows commercial use (e.g. MapTiler, Stadia Maps) and enter its tile URL here. Map tiles are loaded from the provider by the customer\'s browser – mention it in your privacy policy.', 'csomagpiac-woocommerce' ),
				'id'    => 'csp_map',
			),
			array(
				'title'       => __( 'Tile URL', 'csomagpiac-woocommerce' ),
				'id'          => SettingsPage::field( 'map_tile_url' ),
				'type'        => 'text',
				'css'         => 'min-width:520px',
				'default'     => Settings::DEFAULT_TILE_URL,
				'placeholder' => Settings::DEFAULT_TILE_URL,
			),
			array(
				'title'   => __( 'Attribution', 'csomagpiac-woocommerce' ),
				'desc'    => __( 'Shown in the corner of the map, as required by the tile provider. HTML links are allowed.', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'map_tile_attribution' ),
				'type'    => 'text',
				'css'     => 'min-width:520px',
				'default' => Settings::DEFAULT_TILE_ATTRIBUTION,
			),
			array(
				'type' => 'sectionend',
				'id'   => 'csp_map',
			),
		);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_settings_for_pannonxp_section() {
		$handler    = $this->plugin->account()->large_handler( LargePayloadBuilder::HANDLER );
		$categories = array();

		foreach ( (array) ( $handler['itemCategories'] ?? array() ) as $category ) {
			if ( isset( $category['id'], $category['name'] ) ) {
				$categories[ (string) $category['id'] ] = (string) $category['name'];
			}
		}

		if ( ! $categories ) {
			$categories = array( '1' => __( 'Box', 'csomagpiac-woocommerce' ) );
		}

		return array(
			array(
				'title' => __( 'Pannon XP large parcels', 'csomagpiac-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'Pannon XP delivers boxes up to 39 kg to the door, the next working day. Each order is sent as one box by default (split into several boxes if it is heavier); the boxes can be edited on the order screen before the label is created.', 'csomagpiac-woocommerce' ),
				'id'    => 'csp_pannonxp',
			),
			array(
				'type' => 'csp_pannonxp_status',
				'id'   => 'csp_pannonxp_status',
			),
			array(
				'title'   => __( 'Item category', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'pxp_category_id' ),
				'type'    => 'select',
				'default' => '1',
				'options' => $categories,
			),
			array(
				'title'             => __( 'Default box length (cm)', 'csomagpiac-woocommerce' ),
				'desc'              => __( 'Used when the products have no dimensions.', 'csomagpiac-woocommerce' ),
				'desc_tip'          => true,
				'id'                => SettingsPage::field( 'pxp_box_length' ),
				'type'              => 'number',
				'default'           => '40',
				'custom_attributes' => array( 'min' => '1', 'step' => '1' ),
			),
			array(
				'title'             => __( 'Default box width (cm)', 'csomagpiac-woocommerce' ),
				'id'                => SettingsPage::field( 'pxp_box_width' ),
				'type'              => 'number',
				'default'           => '30',
				'custom_attributes' => array( 'min' => '1', 'step' => '1' ),
			),
			array(
				'title'             => __( 'Default box height (cm)', 'csomagpiac-woocommerce' ),
				'id'                => SettingsPage::field( 'pxp_box_height' ),
				'type'              => 'number',
				'default'           => '30',
				'custom_attributes' => array( 'min' => '1', 'step' => '1' ),
			),
			array(
				'title'             => __( 'Minimum box weight (kg)', 'csomagpiac-woocommerce' ),
				'desc'              => __( 'The box weight never goes below this value (packaging included).', 'csomagpiac-woocommerce' ),
				'desc_tip'          => true,
				'id'                => SettingsPage::field( 'pxp_min_weight' ),
				'type'              => 'number',
				'default'           => '1',
				'custom_attributes' => array( 'min' => '1', 'step' => '0.1' ),
			),
			array(
				'title'   => __( 'SMS notification', 'csomagpiac-woocommerce' ),
				'desc'    => __( 'Pannon XP sends an SMS to the recipient before delivery', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'pxp_sms_notification' ),
				'type'    => 'checkbox',
				'default' => 'no',
			),
			array(
				'title'    => __( 'Value insurance', 'csomagpiac-woocommerce' ),
				'desc'     => __( 'Insure every shipment for the value of the ordered products (up to the carrier limit)', 'csomagpiac-woocommerce' ),
				'desc_tip' => __( 'Pannon XP charges a percentage of the insured value. The value can be changed or removed on each order before the label is created.', 'csomagpiac-woocommerce' ),
				'id'       => SettingsPage::field( 'pxp_insurance' ),
				'type'     => 'checkbox',
				'default'  => 'no',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'csp_pannonxp',
			),
		);
	}

	/**
	 * A Packeta csomagpontos országok a fiók opciói szerint, a pontfajtákkal (pl. "Lengyelország – InPost
	 * csomagautomata (Paczkomaty)"). A már kiválasztott, de most nem elérhető országok is megmaradnak a listában.
	 *
	 * @return array<string, string>
	 */
	private function packeta_point_country_options(): array {
		$names = WC()->countries ? WC()->countries->get_countries() : array();
		$kinds = array();

		foreach ( Packeta::options() ?? array() as $option ) {
			if ( in_array( $option['mode'], array( Packeta::MODE_POINT, Packeta::MODE_PARTNER_POINT ), true ) ) {
				$kinds[ $option['country'] ][] = Packeta::partner_type_name( $option['label'] );
			}
		}

		foreach ( $this->plugin->settings()->packeta_point_countries() as $code ) {
			$kinds[ $code ] ??= array();
		}

		$options = array();

		foreach ( $kinds as $code => $labels ) {
			$name             = $names[ $code ] ?? $code;
			$options[ $code ] = $labels ? $name . ' – ' . implode( ', ', array_unique( $labels ) ) : $name;
		}

		asort( $options );

		return $options;
	}

	protected function get_settings_for_packeta_section() {
		$size_field = static fn ( string $key, string $title, string $desc = '' ): array => array(
			'title'             => $title,
			'desc'              => $desc,
			'desc_tip'          => '' !== $desc,
			'id'                => SettingsPage::field( $key ),
			'type'              => 'number',
			'default'           => '',
			'placeholder'       => __( 'not set', 'csomagpiac-woocommerce' ),
			'custom_attributes' => array( 'min' => '1', 'max' => '1000', 'step' => '1' ),
		);

		return array(
			array(
				'title' => __( 'Packeta (abroad)', 'csomagpiac-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'The package size is sent to Csomagpiac with Packeta shipments: the dimensions of the largest product in the order, or the default size below if the products have no dimensions. It can be changed on each order before the label is created. InPost parcel lockers (Poland) require the size: if it is not known, enter it on the order before creating the label.', 'csomagpiac-woocommerce' ),
				'id'    => 'csp_packeta',
			),
			array(
				'type' => 'csp_packeta_status',
				'id'   => 'csp_packeta_status',
			),
			array(
				'title'             => __( 'Pickup point countries', 'csomagpiac-woocommerce' ),
				'desc'              => __( 'The "Packeta pickup point (abroad)" method is offered, and its pickup points are downloaded, only for these countries. Leave empty for every available country. Fewer countries make the daily pickup point sync faster. Home delivery is not affected.', 'csomagpiac-woocommerce' ),
				'id'                => SettingsPage::field( 'packeta_point_countries' ),
				'type'              => 'multiselect',
				'class'             => 'wc-enhanced-select',
				'css'               => 'min-width:420px',
				'default'           => array(),
				'options'           => $this->packeta_point_country_options(),
				'custom_attributes' => array( 'data-placeholder' => __( 'All available countries', 'csomagpiac-woocommerce' ) ),
			),
			$size_field( 'packeta_size_length', __( 'Default package length (cm)', 'csomagpiac-woocommerce' ), __( 'Used when the products have no dimensions. Leave all three empty to send no size.', 'csomagpiac-woocommerce' ) ),
			$size_field( 'packeta_size_width', __( 'Default package width (cm)', 'csomagpiac-woocommerce' ) ),
			$size_field( 'packeta_size_height', __( 'Default package height (cm)', 'csomagpiac-woocommerce' ) ),
			array(
				'type' => 'sectionend',
				'id'   => 'csp_packeta',
			),
		);
	}

	/**
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_settings_for_tracking_section() {
		return array(
			array(
				'title' => __( 'Tracking in emails', 'csomagpiac-woocommerce' ),
				'type'  => 'title',
				'id'    => 'csp_tracking',
			),
			array(
				'title'    => __( 'Emails', 'csomagpiac-woocommerce' ),
				'desc'     => __( 'The tracking text is added to these WooCommerce emails once the shipment exists.', 'csomagpiac-woocommerce' ),
				'desc_tip' => true,
				'id'       => SettingsPage::field( 'email_tracking_targets' ),
				'type'     => 'multiselect',
				'class'    => 'wc-enhanced-select',
				'css'      => 'min-width:420px',
				'default'  => array(),
				'options'  => self::emails(),
			),
			array(
				'title'   => __( 'Tracking text', 'csomagpiac-woocommerce' ),
				'desc'    => __( 'Use {trackinglink} where the tracking link should appear.', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'email_tracking_text' ),
				'type'    => 'textarea',
				'css'     => 'min-width:420px;min-height:80px',
				'default' => Settings::defaults()['email_tracking_text'],
			),
			array(
				'type' => 'sectionend',
				'id'   => 'csp_tracking',
			),
			array(
				'title' => __( 'Shipment status sync', 'csomagpiac-woocommerce' ),
				'type'  => 'title',
				'desc'  => __( 'The shipment statuses of the last 60 days are refreshed automatically, and the order status can follow them.', 'csomagpiac-woocommerce' ),
				'id'    => 'csp_status',
			),
			array(
				'type' => 'csp_status_sync_status',
				'id'   => 'csp_status_sync_status',
			),
			array(
				'title'   => __( 'Automatic sync', 'csomagpiac-woocommerce' ),
				'id'      => SettingsPage::field( 'status_sync' ),
				'type'    => 'select',
				'default' => 'disabled',
				'options' => array(
					'disabled'      => __( 'Disabled', 'csomagpiac-woocommerce' ),
					'once_per_day'  => __( 'Once a day', 'csomagpiac-woocommerce' ),
					'twice_per_day' => __( 'Twice a day', 'csomagpiac-woocommerce' ),
					'hourly'        => __( 'Every hour', 'csomagpiac-woocommerce' ),
				),
			),
			array(
				'title'    => __( 'Skip orders with status', 'csomagpiac-woocommerce' ),
				'desc'     => __( 'Orders with these statuses are not synced.', 'csomagpiac-woocommerce' ),
				'desc_tip' => true,
				'id'       => SettingsPage::field( 'status_sync_excluded' ),
				'type'     => 'multiselect',
				'class'    => 'wc-enhanced-select',
				'css'      => 'min-width:420px',
				'default'  => array(),
				'options'  => wc_get_order_statuses(),
			),
			array(
				'title' => __( 'Order status by shipment status', 'csomagpiac-woocommerce' ),
				'id'    => SettingsPage::field( 'status_mapping' ),
				'type'  => 'csp_status_mapping',
			),
			array(
				'type' => 'sectionend',
				'id'   => 'csp_status',
			),
		);
	}

	/**
	 * @param array<string, mixed> $field
	 */
	public function render_connection( array $field ): void {
		$settings = $this->plugin->settings();
		$account  = $this->plugin->account();
		$snapshot = $settings->has_token() ? $account->snapshot() : null;
		$error    = $account->last_error();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Status', 'csomagpiac-woocommerce' ); ?></th>
			<td class="forminp">
				<div class="csp-status-card">
					<?php if ( ! $settings->has_token() ) : ?>
						<p><span class="csp-badge csp-badge--neutral"><?php esc_html_e( 'Not connected', 'csomagpiac-woocommerce' ); ?></span></p>
						<p class="description"><?php esc_html_e( 'Save your API token to connect.', 'csomagpiac-woocommerce' ); ?></p>
					<?php elseif ( null === $snapshot ) : ?>
						<p><span class="csp-badge csp-badge--danger"><?php esc_html_e( 'Connection failed', 'csomagpiac-woocommerce' ); ?></span></p>
						<?php if ( $error ) : ?>
							<p class="description"><?php echo esc_html( $error ); ?></p>
						<?php endif; ?>
					<?php else : ?>
						<p>
							<span class="csp-badge csp-badge--success"><?php esc_html_e( 'Connected', 'csomagpiac-woocommerce' ); ?></span>
							<?php if ( $settings->is_dev_mode() ) : ?>
								<span class="csp-badge csp-badge--pending"><?php esc_html_e( 'Test mode', 'csomagpiac-woocommerce' ); ?></span>
							<?php endif; ?>
						</p>
						<p>
							<strong><?php esc_html_e( 'Enabled carriers:', 'csomagpiac-woocommerce' ); ?></strong>
							<?php echo esc_html( implode( ', ', array_map( 'strtoupper', AccountCache::carrier_codes( $snapshot ) ) ) ?: '—' ); ?>
						</p>
						<p class="description">
							<?php
							echo esc_html(
								sprintf(
									/* translators: %s: date and time */
									__( 'Account data refreshed: %s', 'csomagpiac-woocommerce' ),
									wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $snapshot['refreshed_at'] )
								)
							);
							?>
							<?php if ( $error ) : ?>
								<br><?php echo esc_html( sprintf( /* translators: %s: error */ __( 'Last error: %s', 'csomagpiac-woocommerce' ), $error ) ); ?>
							<?php endif; ?>
						</p>
					<?php endif; ?>
					<?php if ( $settings->has_token() ) : ?>
						<p>
							<button type="button" class="button csp-js-action" data-action="csp_refresh_account"><?php esc_html_e( 'Test connection & refresh account data', 'csomagpiac-woocommerce' ); ?></button>
							<span class="csp-js-result" aria-live="polite"></span>
						</p>
					<?php endif; ?>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * @param array<string, mixed> $field
	 */
	/**
	 * A Packeta pontok háttérben futó letöltésének állapota.
	 */
	private function render_packeta_sync_status(): void {
		$packeta = $this->plugin->points_sync()->packeta_state();

		if ( null === $packeta ) {
			return;
		}

		$countries = count( $packeta['countries'] );

		if ( PointsSync::PACKETA_RUNNING === $packeta['status'] ) {
			$text = sprintf(
				/* translators: 1: number of countries done, 2: number of countries */
				__( 'Packeta pickup points: downloading in the background (%1$s of %2$s countries done).', 'csomagpiac-woocommerce' ),
				number_format_i18n( $packeta['index'] ),
				number_format_i18n( $countries )
			);
			echo '<br>' . esc_html( $text );
		} elseif ( PointsSync::PACKETA_FAILED === $packeta['status'] ) {
			$text = sprintf(
				/* translators: %s: error */
				__( 'Packeta pickup points: the last download failed (%s); the existing points are kept and the next sync tries again.', 'csomagpiac-woocommerce' ),
				(string) $packeta['error']
			);
			echo '<br><span class="csp-text-danger">' . esc_html( $text ) . '</span>';
		} elseif ( PointsSync::PACKETA_DONE === $packeta['status'] && $packeta['finished_at'] ) {
			$text = sprintf(
				/* translators: 1: number of countries, 2: date and time */
				__( 'Packeta pickup points: %1$s countries, last downloaded %2$s.', 'csomagpiac-woocommerce' ),
				number_format_i18n( $countries ),
				wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $packeta['finished_at'] )
			);
			echo '<br>' . esc_html( $text );
		}
	}

	public function render_points_status( array $field ): void {
		$state  = $this->plugin->points_sync()->state();
		$counts = $this->plugin->points()->counts();
		$labels = \Csomagpiac\WooCommerce\Carriers\CarrierRegistry::point_type_labels();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Status', 'csomagpiac-woocommerce' ); ?></th>
			<td class="forminp">
				<div class="csp-status-card">
					<p>
						<?php if ( $state['count'] > 0 ) : ?>
							<span class="csp-badge csp-badge--success">
								<?php echo esc_html( sprintf( /* translators: %s: number of pickup points */ _n( '%s pickup point', '%s pickup points', $state['count'], 'csomagpiac-woocommerce' ), number_format_i18n( $state['count'] ) ) ); ?>
							</span>
						<?php else : ?>
							<span class="csp-badge csp-badge--neutral"><?php esc_html_e( 'No pickup points yet', 'csomagpiac-woocommerce' ); ?></span>
						<?php endif; ?>
					</p>
					<?php
					$packeta_types = PointsSync::packeta_types();
					$domestic      = array_diff_key( $counts, array_flip( $packeta_types ) );
					$abroad        = $this->plugin->points()->country_counts( $packeta_types );
					$country_names = WC()->countries ? WC()->countries->get_countries() : array();
					?>
					<?php if ( $domestic ) : ?>
						<?php if ( $abroad ) : ?>
							<p class="csp-point-counts__title"><?php esc_html_e( 'Hungary', 'csomagpiac-woocommerce' ); ?></p>
						<?php endif; ?>
						<ul class="csp-point-counts">
							<?php foreach ( $domestic as $type_id => $count ) : ?>
								<li><?php echo esc_html( ( $labels[ $type_id ] ?? '#' . $type_id ) . ': ' . number_format_i18n( $count ) ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<?php if ( $abroad ) : ?>
						<p class="csp-point-counts__title"><?php esc_html_e( 'Packeta abroad (by country)', 'csomagpiac-woocommerce' ); ?></p>
						<ul class="csp-point-counts">
							<?php foreach ( $abroad as $code => $count ) : ?>
								<li><?php echo esc_html( ( $country_names[ $code ] ?? $code ) . ': ' . number_format_i18n( $count ) ); ?></li>
							<?php endforeach; ?>
						</ul>
					<?php endif; ?>
					<p class="description">
						<?php
						echo esc_html(
							$state['synced_at']
								/* translators: %s: date and time */
								? sprintf( __( 'Last sync: %s', 'csomagpiac-woocommerce' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $state['synced_at'] ) )
								: __( 'Not synced yet.', 'csomagpiac-woocommerce' )
						);
						?>
						<?php if ( $state['error'] ) : ?>
							<br><span class="csp-text-danger"><?php echo esc_html( sprintf( /* translators: %s: error */ __( 'Last error: %s', 'csomagpiac-woocommerce' ), $state['error'] ) ); ?></span>
						<?php endif; ?>
						<?php $this->render_packeta_sync_status(); ?>
					</p>
					<p>
						<button type="button" class="button csp-js-action" data-action="csp_sync_points" <?php disabled( ! $this->plugin->settings()->has_token() ); ?>><?php esc_html_e( 'Sync pickup points now', 'csomagpiac-woocommerce' ); ?></button>
						<span class="csp-js-result" aria-live="polite"></span>
					</p>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * @param array<string, mixed> $field
	 */
	public function render_pannonxp_status( array $field ): void {
		$handler = $this->plugin->account()->large_handler( LargePayloadBuilder::HANDLER );
		$limits  = (array) ( $handler['limits'] ?? array() );
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Availability', 'csomagpiac-woocommerce' ); ?></th>
			<td class="forminp">
				<div class="csp-status-card">
					<?php if ( $handler ) : ?>
						<p><span class="csp-badge csp-badge--success"><?php esc_html_e( 'Enabled in your account', 'csomagpiac-woocommerce' ); ?></span></p>
						<p class="description">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: max weight, 2: max length, 3: max width, 4: max height, 5: max cash on delivery */
									__( 'Limits per box: %1$s kg, %2$s × %3$s × %4$s cm. Cash on delivery up to %5$s Ft.', 'csomagpiac-woocommerce' ),
									number_format_i18n( LargePayloadBuilder::max_box_weight_kg( $handler ) ),
									number_format_i18n( (float) ( $limits['maxItemLengthCm'] ?? 0 ) ),
									number_format_i18n( (float) ( $limits['maxItemWidthCm'] ?? 0 ) ),
									number_format_i18n( (float) ( $limits['maxItemHeightCm'] ?? 0 ) ),
									number_format_i18n( (float) ( $limits['maxCashOnDelivery'] ?? 0 ) )
								)
							);
							?>
						</p>
						<p class="description">
							<?php
							printf(
								/* translators: %s: link to shipping zones */
								esc_html__( 'Add the "Csomagpiac – Pannon XP" method to a shipping zone in %s.', 'csomagpiac-woocommerce' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ) . '">' . esc_html__( 'WooCommerce → Settings → Shipping', 'csomagpiac-woocommerce' ) . '</a>'
							);
							?>
						</p>
					<?php else : ?>
						<p><span class="csp-badge csp-badge--neutral"><?php esc_html_e( 'Not enabled in your account', 'csomagpiac-woocommerce' ); ?></span></p>
						<p class="description"><?php esc_html_e( 'Ask Csomagpiac to enable large parcel (Pannon XP) shipping for your account, then refresh the account data on the General tab.', 'csomagpiac-woocommerce' ); ?></p>
					<?php endif; ?>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * A Packeta elérhetősége a fiókban (a packeta/options alapján; a Packeta a külföldi csomagkezelők között
	 * engedélyezett, ezért a handlers listában nem szerepel).
	 *
	 * @param array<string, mixed> $field
	 */
	public function render_packeta_status( array $field ): void {
		$options     = Packeta::options();
		$cod_blocked = $options ? Packeta::cod_blocked_labels( $options ) : array();
		$no_cod      = $options && count( $cod_blocked ) >= count( array_unique( array_column( $options, 'label' ) ) );
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Availability', 'csomagpiac-woocommerce' ); ?></th>
			<td class="forminp">
				<div class="csp-status-card">
					<?php if ( $options ) : ?>
						<p>
							<span class="csp-badge csp-badge--success"><?php esc_html_e( 'Enabled in your account', 'csomagpiac-woocommerce' ); ?></span>
							<?php if ( $no_cod ) : ?>
								<span class="csp-badge csp-badge--pending"><?php esc_html_e( 'Cash on delivery not available', 'csomagpiac-woocommerce' ); ?></span>
							<?php endif; ?>
						</p>
						<?php if ( $no_cod ) : ?>
							<p class="description"><?php esc_html_e( 'Cash on delivery is not enabled for Packeta shipments in your Csomagpiac account. When a Packeta shipping method is chosen, the cash on delivery payment method is hidden at checkout, and orders paid by cash on delivery cannot be sent with Packeta.', 'csomagpiac-woocommerce' ); ?></p>
						<?php elseif ( $cod_blocked ) : ?>
							<p class="description">
								<?php
								echo esc_html(
									sprintf(
										/* translators: %s: list of delivery options */
										__( 'Cash on delivery is not available with these delivery options: %s. For them, the cash on delivery payment method is hidden at checkout.', 'csomagpiac-woocommerce' ),
										implode( '; ', $cod_blocked )
									)
								);
								?>
							</p>
						<?php endif; ?>
						<p class="description">
							<?php
							echo esc_html(
								sprintf(
									/* translators: 1: number of countries with home delivery, 2: number of countries with pickup points, 3: max weight */
									__( 'Home delivery to %1$s countries, pickup points in %2$s countries. One package per shipment, up to %3$s kg.', 'csomagpiac-woocommerce' ),
									number_format_i18n( count( Packeta::countries( array( Packeta::MODE_HOME ) ) ) ),
									number_format_i18n( count( Packeta::countries( array( Packeta::MODE_POINT, Packeta::MODE_PARTNER_POINT ) ) ) ),
									number_format_i18n( Packeta::MAX_WEIGHT_KG )
								)
							);
							?>
						</p>
						<p class="description">
							<?php
							printf(
								/* translators: %s: link to shipping zones */
								esc_html__( 'Add the "Csomagpiac – Packeta home delivery (abroad)" and "Csomagpiac – Packeta pickup point (abroad)" methods to a shipping zone in %s.', 'csomagpiac-woocommerce' ),
								'<a href="' . esc_url( admin_url( 'admin.php?page=wc-settings&tab=shipping' ) ) . '">' . esc_html__( 'WooCommerce → Settings → Shipping', 'csomagpiac-woocommerce' ) . '</a>'
							);
							?>
						</p>
					<?php else : ?>
						<p><span class="csp-badge csp-badge--neutral"><?php esc_html_e( 'Not enabled in your account', 'csomagpiac-woocommerce' ); ?></span></p>
						<p class="description"><?php esc_html_e( 'Ask Csomagpiac to enable Packeta shipping abroad for your account, then refresh the account data on the General tab.', 'csomagpiac-woocommerce' ); ?></p>
					<?php endif; ?>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * @param array<string, mixed> $field
	 */
	/**
	 * A Frissítések rész állapotsora: telepített verzió, a legutóbbi ellenőrzés és az elérhető új verzió.
	 *
	 * @param array<string, mixed> $field
	 */
	public function render_update_status( array $field ): void {
		$updater = $this->plugin->updater();
		$check   = $updater->last_check();
		$latest  = (string) ( $check['release']['version'] ?? '' );
		$format  = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$newer   = $updater->is_enabled() && GitHubUpdater::is_newer( $latest, Plugin::VERSION );
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Status', 'csomagpiac-woocommerce' ); ?></th>
			<td class="forminp">
				<div class="csp-status-card csp-update-status">
					<p>
						<?php if ( ! $updater->is_enabled() ) : ?>
							<span class="csp-badge csp-badge--neutral"><?php esc_html_e( 'Update check is off', 'csomagpiac-woocommerce' ); ?></span>
						<?php elseif ( $newer ) : ?>
							<span class="csp-badge csp-badge--info"><?php echo esc_html( sprintf( /* translators: %s: version number */ __( 'New version available: %s', 'csomagpiac-woocommerce' ), $latest ) ); ?></span>
						<?php elseif ( $check && empty( $check['ok'] ) ) : ?>
							<span class="csp-badge csp-badge--pending"><?php esc_html_e( 'The last check failed', 'csomagpiac-woocommerce' ); ?></span>
						<?php elseif ( $check ) : ?>
							<span class="csp-badge csp-badge--success"><?php esc_html_e( 'Up to date', 'csomagpiac-woocommerce' ); ?></span>
						<?php else : ?>
							<span class="csp-badge csp-badge--neutral"><?php esc_html_e( 'Not checked yet', 'csomagpiac-woocommerce' ); ?></span>
						<?php endif; ?>
					</p>
					<p class="description">
						<?php echo esc_html( sprintf( /* translators: %s: version number */ __( 'Installed version: %s', 'csomagpiac-woocommerce' ), Plugin::VERSION ) ); ?>
						<?php if ( $check ) : ?>
							<br><?php echo esc_html( sprintf( /* translators: %s: date and time */ __( 'Last check: %s', 'csomagpiac-woocommerce' ), wp_date( $format, (int) $check['checked_at'] ) ) ); ?>
							<?php if ( ! empty( $check['error'] ) ) : ?>
								<br><?php echo esc_html( sprintf( /* translators: %s: error message */ __( 'Error: %s', 'csomagpiac-woocommerce' ), $check['error'] ) ); ?>
							<?php endif; ?>
						<?php endif; ?>
					</p>
					<p>
						<?php if ( $newer && current_user_can( 'update_plugins' ) ) : ?>
							<a class="button button-primary" href="<?php echo esc_url( admin_url( 'plugins.php?plugin_status=upgrade' ) ); ?>"><?php esc_html_e( 'Update on the Plugins page', 'csomagpiac-woocommerce' ); ?></a>
						<?php endif; ?>
						<?php if ( $updater->is_enabled() && current_user_can( 'update_plugins' ) ) : ?>
							<a class="button" href="<?php echo esc_url( admin_url( 'update-core.php?force-check=1' ) ); ?>"><?php esc_html_e( 'Check now', 'csomagpiac-woocommerce' ); ?></a>
						<?php endif; ?>
						<a class="button-link" href="<?php echo esc_url( GitHubUpdater::RELEASES_URL ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'All releases', 'csomagpiac-woocommerce' ); ?></a>
					</p>
				</div>
			</td>
		</tr>
		<?php
	}

	public function render_status_sync_status( array $field ): void {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		$last   = (int) get_option( 'csp_status_sync_last_run', 0 );
		$next   = function_exists( 'as_next_scheduled_action' ) ? as_next_scheduled_action( StatusSync::HOOK ) : false;
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php esc_html_e( 'Status', 'csomagpiac-woocommerce' ); ?></th>
			<td class="forminp">
				<div class="csp-status-card">
					<p>
						<?php if ( is_int( $next ) ) : ?>
							<span class="csp-badge csp-badge--success"><?php esc_html_e( 'Scheduled', 'csomagpiac-woocommerce' ); ?></span>
						<?php elseif ( true === $next ) : ?>
							<span class="csp-badge csp-badge--info"><?php esc_html_e( 'Running', 'csomagpiac-woocommerce' ); ?></span>
						<?php else : ?>
							<span class="csp-badge csp-badge--neutral"><?php esc_html_e( 'Automatic sync is off', 'csomagpiac-woocommerce' ); ?></span>
						<?php endif; ?>
					</p>
					<p class="description">
						<?php
						echo esc_html(
							$last
								/* translators: %s: date and time */
								? sprintf( __( 'Last sync: %s', 'csomagpiac-woocommerce' ), wp_date( $format, $last ) )
								: __( 'Not synced yet.', 'csomagpiac-woocommerce' )
						);
						?>
						<?php if ( is_int( $next ) ) : ?>
							<br><?php echo esc_html( sprintf( /* translators: %s: date and time */ __( 'Next sync: %s', 'csomagpiac-woocommerce' ), wp_date( $format, $next ) ) ); ?>
						<?php endif; ?>
					</p>
					<p>
						<button type="button" class="button csp-js-action" data-action="csp_sync_statuses" <?php disabled( ! $this->plugin->settings()->has_token() ); ?>><?php esc_html_e( 'Sync now', 'csomagpiac-woocommerce' ); ?></button>
						<span class="csp-js-result" aria-live="polite"></span>
					</p>
				</div>
			</td>
		</tr>
		<?php
	}

	/**
	 * @param array<string, mixed> $field
	 */
	public function render_status_mapping( array $field ): void {
		$mapping  = $this->plugin->settings()->status_mapping();
		$statuses = wc_get_order_statuses();
		?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php echo esc_html( $field['title'] ); ?></th>
			<td class="forminp">
				<table class="csp-mapping-table">
					<?php foreach ( ShipmentStatus::MAPPABLE as $status ) : ?>
						<tr>
							<td><span class="csp-badge csp-badge--<?php echo esc_attr( ShipmentStatus::tone( $status ) ); ?>"><?php echo esc_html( ShipmentStatus::label( $status ) ); ?></span></td>
							<td>→</td>
							<td>
								<select name="<?php echo esc_attr( $field['id'] . '[' . $status . ']' ); ?>">
									<option value=""><?php esc_html_e( '— Do not change —', 'csomagpiac-woocommerce' ); ?></option>
									<?php foreach ( $statuses as $key => $label ) : ?>
										<option value="<?php echo esc_attr( $key ); ?>" <?php selected( $mapping[ $status ] ?? '', $key ); ?>><?php echo esc_html( $label ); ?></option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
					<?php endforeach; ?>
				</table>
			</td>
		</tr>
		<?php
	}

	/**
	 * @return array<string, string>
	 */
	private static function payment_gateways(): array {
		$gateways = array();

		foreach ( WC()->payment_gateways()->payment_gateways() as $id => $gateway ) {
			$gateways[ $id ] = wp_strip_all_tags( $gateway->get_method_title() ?: $gateway->get_title() );
		}

		return $gateways;
	}

	/**
	 * @return array<string, string>
	 */
	private static function emails(): array {
		$emails = array();

		foreach ( WC()->mailer()->get_emails() as $email ) {
			$emails[ $email->id ] = $email->get_title();
		}

		return $emails;
	}
}
