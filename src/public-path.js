/**
 * A lazán betöltött chunkok (térkép) helye: a plugin build mappája, a PHP adja át.
 */
/* global __webpack_public_path__:writable */
if ( window.cspPicker && window.cspPicker.publicPath ) {
	// eslint-disable-next-line no-undef, camelcase
	__webpack_public_path__ = window.cspPicker.publicPath;
}
