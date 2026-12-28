<?php
/**
 * The event form's Summary is a rich text editor (2026-12-18, owner: the same
 * editor as Domain For Sale's description). The admin REST keeps its HTML
 * through wp_kses_post (it used to strip every tag) and drops what posts may
 * not hold; backslashes survive the save. The event card shows the HTML, the
 * JSON-LD descriptions are plain text, and the app renders the editor.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Standalone\Frontend\Schema;

wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
$call = static function ( $method, $path, $body ) {
	$req = new WP_REST_Request( $method, '/eventful/v1' . $path );
	$req->set_header( 'content-type', 'application/json' );
	$req->set_body( wp_json_encode( $body ) );
	return rest_do_request( $req );
};
$d    = gmdate( 'Y-m-d', time() + 9 * DAY_IN_SECONDS );
$html = '<p><strong>Bold</strong> and <a href="https://example.org/a">a link</a> in C:\\tmp</p><ul><li>One</li></ul><script>alert(1)</script>';

$res = $call( 'POST', '/admin/events', array( 'title' => 'Summary test', 'status' => 'publish', 'excerpt' => $html, 'details' => array( 'start_date' => $d, 'start_time' => '10:00', 'end_date' => $d, 'end_time' => '11:00', 'all_day' => false, 'timezone' => 'UTC' ) ) );
$id  = (int) ( $res->get_data()['id'] ?? 0 );
$raw = (string) get_post_field( 'post_excerpt', $id );
evft_ok( 'create: formatting and links kept', $id > 0 && false !== strpos( $raw, '<strong>Bold</strong>' ) && false !== strpos( $raw, '<a href="https://example.org/a">a link</a>' ) && false !== strpos( $raw, '<ul><li>One</li></ul>' ), $raw );
evft_ok( 'create: script removed', false === strpos( $raw, '<script' ) );
evft_ok( 'create: a backslash survives the save', false !== strpos( $raw, 'C:\\tmp' ), $raw );

$call( 'POST', '/admin/events/' . $id, array( 'excerpt' => '<p>Changed <em>text</em> D:\\x</p>' ) );
$raw = (string) get_post_field( 'post_excerpt', $id );
evft_ok( 'update: HTML kept, backslash kept', '<p>Changed <em>text</em> D:\\x</p>' === $raw, $raw );
evft_ok( 'the form reads it back as saved', '<p>Changed <em>text</em> D:\\x</p>' === ( $call( 'GET', '/admin/events/' . $id, null )->get_data()['excerpt'] ?? null ) );

$ld = Schema::event( get_post( $id ) );
evft_ok( 'core JSON-LD description is plain text', isset( $ld['description'] ) && false === strpos( $ld['description'], '<' ) && false !== strpos( $ld['description'], 'Changed text' ), wp_json_encode( $ld['description'] ?? null ) );
$card = (string) ThemeAtelier\EventfulCore\Standalone\Frontend\Template::render( 'event-card', array( 'event' => get_post( $id ), 'context' => 'list' ) );
evft_ok( 'event card shows the formatting', false !== strpos( $card, '<em>text</em>' ), substr( $card, 0, 300 ) );

if ( 'pro' === getenv( 'EVF_EDITION' ) ) {
	ob_start();
	\ThemeAtelier\EventfulPro\Frontend\Helpers\EventfulFunctions::eventful_pro_seo_schema_script( array( get_post( $id ) ), array( 'seo_schema' => true ) );
	$script = (string) ob_get_clean();
	evft_ok( 'Pro layouts JSON-LD description is plain text', false !== strpos( $script, '"description":"Changed text D:\\\\x"' ), substr( $script, 0, 400 ) );
}
$js = (string) file_get_contents( ( 'pro' === getenv( 'EVF_EDITION' ) ? EVENTFUL_PRO_DIR_PATH . 'src/Admin/assets/app/eventful-pro-admin-app.js' : EVENTFUL_DIR_PATH . 'src/Admin/assets/app/eventful-admin-app.js' ) );
evft_ok( 'the app renders the Summary with the rich text editor', 1 === preg_match( '~id:"evf-event-excerpt",label:\w+\("Summary","eventful"\)~', $js ) );

wp_delete_post( $id, true );
evft_done( 'event summary (rich text)' );
