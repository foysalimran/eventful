<?php
/**
 * Snapshot harness — request setup for one case, loaded with `wp --require`
 * BEFORE WordPress boots, so the request looks the way a real one would from
 * the start (superglobals present at plugins_loaded, magic-quoted by WP).
 *
 * ajax:          like admin-ajax.php: DOING_AJAX + WP_ADMIN, POST fields set.
 * page, related: a GET request for the path.
 *
 * Env: EVF_CASE_FILE=<json written by render.php>.
 *
 * @package Eventful\Tools\Snapshots
 */

$evf_case = json_decode( (string) file_get_contents( (string) getenv( 'EVF_CASE_FILE' ) ), true );
if ( ! is_array( $evf_case ) ) {
	fwrite( STDERR, "Bad EVF_CASE_FILE\n" );
	exit( 1 );
}
$GLOBALS['evfsnap_case'] = $evf_case;

if ( 'ajax' === $evf_case['type'] ) {
	define( 'DOING_AJAX', true );
	define( 'WP_ADMIN', true );
	$_POST                     = array_merge( $evf_case['post'], array( 'action' => $evf_case['action'] ) );
	$_REQUEST                  = $_POST;
	$_GET                      = array();
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_SERVER['REQUEST_URI']    = '/wp-admin/admin-ajax.php';
	$_SERVER['QUERY_STRING']   = '';
} else {
	$parts                     = explode( '?', $evf_case['path'], 2 );
	$query                     = array();
	if ( isset( $parts[1] ) ) {
		parse_str( $parts[1], $query );
	}
	$_GET                      = $query;
	$_REQUEST                  = $query;
	$_POST                     = array();
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_SERVER['REQUEST_URI']    = $evf_case['path'];
	$_SERVER['QUERY_STRING']   = isset( $parts[1] ) ? $parts[1] : '';
}
