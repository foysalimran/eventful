<?php
/**
 * Snapshot harness — execute one request case (see cases.php) and write its
 * normalized output to EVF_CASE_OUT/<name>.html.
 *
 * Output is captured from a shutdown function, because Eventful's AJAX
 * handlers end in die().
 *
 * Env: EVF_EDITION, EVF_CASE_FILE (read by case-pre.php), EVF_CASE_OUT.
 *
 * @package Eventful\Tools\Snapshots
 */

require __DIR__ . '/lib.php';
evfsnap_require_isolated( 'case.php' );

$case = $GLOBALS['evfsnap_case'];
$ed   = evfsnap_edition();
$fx   = get_option( 'evfsnap_fixtures' );
$dest = rtrim( (string) getenv( 'EVF_CASE_OUT' ), '/' ) . '/' . $case['name'] . '.html';

$layout_names = array();
foreach ( $case['layout_ids'] as $id => $key ) {
	$layout_names[ $id ] = 'L:' . $key;
}

// Settings are pinned as the admin (REST needs the capability); the request
// itself then runs as a logged-out visitor, like a real front-end call.
evfsnap_pin_settings();
wp_set_current_user( 0 );

$redirects = array();
add_filter( 'wp_redirect', static function ( $location ) use ( &$redirects ) {
	$redirects[] = $location;
	return false;
}, PHP_INT_MAX );

// Capture on the `shutdown` action, ahead of WordPress's own
// wp_ob_end_flush_all (priority 1), which would print the buffers instead.
$level = ob_get_level();
ob_start();
add_action( 'shutdown', static function () use ( $level, $dest, $fx, $layout_names, &$redirects ) {
	$html = '';
	while ( ob_get_level() > $level ) {
		$html = ob_get_clean() . $html;
	}
	if ( $redirects ) {
		$html = 'REDIRECT ' . $redirects[0] . "\n" . $html;
	}
	file_put_contents( $dest, evfsnap_normalize( $html, $fx, $layout_names ) );
}, -1000 );

if ( 'ajax' === $case['type'] ) {
	require_once ABSPATH . 'wp-admin/includes/admin.php';
	delete_transient( 'eventful_activation_redirect' );
	$_POST['nonce']    = wp_create_nonce( $ed['nonce'] );
	$_REQUEST['nonce'] = $_POST['nonce'];
	do_action( 'admin_init' );
	do_action( 'wp_ajax_nopriv_' . $case['action'] );
	// admin-ajax.php ends with wp_die( '0' ) when a handler returns.
	echo '0';
	return;
}

// WP-CLI resets REQUEST_URI from --url while booting; restore the case's.
$parts                     = explode( '?', $case['path'], 2 );
$_SERVER['REQUEST_URI']    = $case['path'];
$_SERVER['QUERY_STRING']   = isset( $parts[1] ) ? $parts[1] : '';
$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET                      = array();
if ( isset( $parts[1] ) ) {
	parse_str( $parts[1], $_GET );
}
$_REQUEST = $_GET;

wp();
do_action( 'template_redirect' );
if ( $redirects ) {
	return;
}

if ( 'standalone_page' === $case['type'] ) {
	echo \ThemeAtelier\EventfulCore\Standalone\Frontend\Router::view_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- captured for a snapshot.
	return;
}
if ( 'standalone_single' === $case['type'] ) {
	$evf_post = get_queried_object();
	echo \ThemeAtelier\EventfulCore\Standalone\Frontend\Single::render( $evf_post, apply_filters( 'the_content', $evf_post->post_content ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- captured for a snapshot.
	return;
}
if ( 'standalone_related' === $case['type'] ) {
	do_action( 'eventful_standalone_single_after_details', get_queried_object_id() );
	return;
}
if ( 'related' === $case['type'] ) {
	do_action( 'tribe_events_single_event_after_the_meta' );
	return;
}

echo tribe( \Tribe\Events\Views\V2\Template_Bootstrap::class )->get_view_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- captured for a snapshot.
