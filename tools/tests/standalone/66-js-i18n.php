<?php
/**
 * JavaScript strings (gulp makepot-js, I18n::script_fallback).
 *
 * The edition's .pot holds the admin app's strings with a reference to the
 * shipped bundle (the file whose md5 names the JSON translation), and every
 * .js reference is a file the plugin ships. script_fallback() fills the
 * `eventful` JS strings from the eventful-pro translation: from a JSON file
 * (a core script such as the block editor panel) or from the eventful-pro
 * locale data the page already has (Pro's admin app). The JS itself was
 * checked in a browser (Pro admin app and block editor panel, de_DE).
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\I18n;

$pro  = 'pro' === getenv( 'EVF_EDITION' );
$dir  = $pro ? EVENTFUL_PRO_DIR_PATH : EVENTFUL_DIR_PATH;
$pot  = (string) file_get_contents( $dir . ( $pro ? 'languages/eventful-pro.pot' : 'languages/eventful.pot' ) );
$app  = $pro ? 'src/Admin/assets/app/eventful-pro-admin-app.js' : 'src/Admin/assets/app/eventful-admin-app.js';
$refs = array();
$php  = array();
foreach ( explode( "\n\n", $pot ) as $block ) {
	if ( preg_match( '/^msgid "(.+)"$/m', $block, $m ) ) {
		preg_match_all( '/^#: (\S+\.(?:js|jsx|mjs))(?::\d+)?$/m', $block, $r );
		$refs[ $m[1] ] = $r[1];
		$php[ $m[1] ]  = (bool) preg_match( '/^#: \S+\.php:\d+$/m', $block );
	}
}
$js = array_unique( array_merge( array(), ...array_values( $refs ) ) );
sort( $js );
evft_ok( 'the .pot has JS references', count( $js ) >= 2, implode( ', ', $js ) );
evft_ok( 'every JS reference is a shipped file', array() === array_filter( $js, static function ( $f ) use ( $dir ) {
	return ! is_file( $dir . $f );
} ), implode( ', ', $js ) );
evft_ok( 'no source path in the references', array() === array_filter( $js, static function ( $f ) {
	return 0 === strpos( $f, 'eventful-admin/' ) || false !== strpos( $f, 'admin-src/' );
} ) );
evft_ok( 'app string → the bundle', in_array( $app, $refs['Toggle theme'] ?? array(), true ) );
evft_ok( 'core screen string → the bundle', in_array( $app, $refs['Hidden from lists'] ?? array(), true ) );
evft_ok( 'block editor panel string → its script', in_array( 'core/assets/admin/event-panel.js', $refs['Site time zone'] ?? array(), true ) );
evft_ok( 'string used in PHP and JS keeps both references', in_array( $app, $refs['Download diagnostic report'] ?? array(), true ) && ! empty( $php['Download diagnostic report'] ) );
if ( $pro ) {
	evft_ok( 'Pro widget block string → its script', in_array( 'src/Frontend/assets/js/eventful-widget-blocks.js', array_merge( array(), ...array_values( $refs ) ), true ) );
}

// script_fallback().
$handle = 'evft-i18n';
wp_register_script( $handle, plugins_url( 'assets/admin/event-panel.js', EVENTFUL_CORE_DIR . '/load.php' ), array( 'wp-i18n' ), '1', true );
$before = static function () use ( $handle ) {
	$b = wp_scripts()->get_data( $handle, 'before' );
	wp_scripts()->add_data( $handle, 'before', array() );
	return is_array( $b ) ? implode( "\n", array_filter( $b ) ) : '';
};
$json  = '{"domain":"messages","locale_data":{"messages":{"":{"domain":"messages","lang":"de_DE"},"Time zone":["Zeitzone"]}}}';
$serve = static function ( $t, $file, $h, $domain ) use ( $handle, $json ) {
	return $h === $handle && 'eventful-pro' === $domain ? $json : $t;
};
$de = static function () {
	return 'de_DE';
};

I18n::script_fallback( $handle, '/nowhere' );
evft_ok( 'en_US: nothing added', '' === $before() );

add_filter( 'determine_locale', $de );
I18n::script_fallback( $handle, '/nowhere' );
evft_ok( 'no eventful-pro translation: nothing added', '' === $before() );

add_filter( 'pre_load_script_translations', $serve, 10, 4 );
I18n::script_fallback( $handle, '/nowhere' );
$b = $before();
evft_ok( 'with a path: the eventful-pro JSON is passed in', false !== strpos( $b, '"Time zone":["Zeitzone"]' ) && false !== strpos( $b, 'i.setLocaleData(a,"eventful")' ), substr( $b, 0, 200 ) );
evft_ok( 'an eventful translation is kept (only missing strings are copied)', false !== strpos( $b, '!(e[k]&&e[k][0])' ) );
remove_filter( 'pre_load_script_translations', $serve, 10 );

I18n::script_fallback( $handle );
$b = $before();
evft_ok( 'without a path: the loaded eventful-pro data is used', false !== strpos( $b, 'i.getLocaleData("eventful-pro")' ) && '(window.wp&&window.wp.i18n,null);' === substr( $b, -strlen( '(window.wp&&window.wp.i18n,null);' ) ), substr( $b, -80 ) );
remove_filter( 'determine_locale', $de );
wp_deregister_script( $handle );
evft_done( 'JS strings: .pot references and the eventful-pro fallback' );
