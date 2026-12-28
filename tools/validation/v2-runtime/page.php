<?php
/**
 * Render one front-end URL through the active theme (template-loader) and
 * report fatals/warnings, especially calls into missing TEC functions.
 * Env: EVF_PATH, EVF_THEME. Prints one JSON line.
 */
$path   = getenv( 'EVF_PATH' );
$issues = array();
set_error_handler( static function ( $no, $str, $file, $line ) use ( &$issues ) {
	if ( E_DEPRECATED === $no || E_USER_DEPRECATED === $no ) {
		return true;
	}
	$issues[] = array( 'type' => $no, 'msg' => $str, 'where' => str_replace( (string) getenv( 'EVF_V2_DIR' ), '', $file ) . ':' . $line );
	return true;
} );
$report = static function ( $html, $fatal = null ) use ( &$issues, $path ) {
	echo wp_json_encode( array(
		'theme'  => get_stylesheet(),
		'path'   => $path,
		'status' => $fatal ? 'FATAL' : ( $issues ? 'WARN' : 'OK' ),
		'bytes'  => strlen( (string) $html ),
		'title'  => preg_match( '/<title>([^<]*)/i', (string) $html, $m ) ? html_entity_decode( $m[1] ) : '',
		'fatal'  => $fatal,
		'issues' => array_slice( $issues, 0, 5 ),
	) ) . "\n";
};
add_action( 'shutdown', static function () use ( $report ) {
	$err = error_get_last();
	if ( $err && in_array( $err['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
		$html = '';
		while ( ob_get_level() > 0 ) {
			$html = ob_get_clean() . $html;
		}
		$report( $html, $err['message'] . ' @ ' . str_replace( (string) getenv( 'EVF_V2_DIR' ), '', $err['file'] ) . ':' . $err['line'] );
	}
}, -1000 );
if ( ! defined( 'WP_USE_THEMES' ) ) {
	define( 'WP_USE_THEMES', true ); // template-loader.php renders nothing without it.
}
$_SERVER['REQUEST_URI'] = $path;
$_SERVER['REQUEST_METHOD'] = 'GET';
ob_start();
wp();
add_filter( 'wp_redirect', '__return_false', PHP_INT_MAX );
do_action( 'template_redirect' );
require ABSPATH . WPINC . '/template-loader.php';
$html = ob_get_clean();
$report( $html );
