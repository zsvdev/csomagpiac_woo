/**
 * Build: npm run build (wp-scripts). A belépési pontok a build/ mappába kerülnek,
 * a WooCommerce és WordPress csomagok külső függőségként (wc.*, wp.*) maradnak.
 */
const path = require( 'path' );
const defaultConfig = require( '@wordpress/scripts/config/webpack.config' );
const WooCommerceDependencyExtractionWebpackPlugin = require( '@woocommerce/dependency-extraction-webpack-plugin' );

module.exports = {
	...defaultConfig,
	entry: {
		'classic-checkout': path.resolve( __dirname, 'src/classic-checkout.js' ),
		'blocks-checkout': path.resolve( __dirname, 'src/blocks-checkout.js' ),
		'admin-orders': path.resolve( __dirname, 'src/admin/admin-orders.js' ),
		'admin-settings': path.resolve( __dirname, 'src/admin/admin-settings.js' ),
		'admin-shipping': path.resolve( __dirname, 'src/admin/admin-shipping.js' ),
	},
	output: {
		...defaultConfig.output,
		path: path.resolve( __dirname, 'build' ),
		chunkFilename: 'chunks/[name].[contenthash:8].js',
	},
	plugins: [
		...defaultConfig.plugins.filter( ( plugin ) => plugin.constructor.name !== 'DependencyExtractionWebpackPlugin' ),
		new WooCommerceDependencyExtractionWebpackPlugin(),
	],
};
