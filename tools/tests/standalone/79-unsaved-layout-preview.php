<?php
/**
 * Preview before publishing (owner request, 2026-12-15, as in ShopShelf):
 * Add New Layout can be previewed before it is saved. POST /preview/layout
 * parks the editor's values under the reserved id 0 (Preview::UNSAVED_ID)
 * for the current user, creates no post, and returns a preview address; the
 * preview screen and its AJAX (filters, pagination) render from that draft.
 */
require __DIR__ . '/_lib.php';

$pro     = class_exists( '\ThemeAtelier\EventfulPro\Admin\Preview\Preview' );
$preview = $pro ? '\ThemeAtelier\EventfulPro\Admin\Preview\Preview' : '\ThemeAtelier\Eventful\Admin\Preview\Preview';
$ns      = $pro ? '/eventful-pro/v1' : '/eventful/v1';
global $wpdb;

evft_ok( 'UNSAVED_ID is 0', 0 === $preview::UNSAVED_ID );
do_action( 'rest_api_init' );
$count = static function () use ( $wpdb ) {
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'eventful'" );
};
$before = $count();
$uid    = get_current_user_id();
delete_transient( $preview::draft_key( 0, $uid ) );

$req = new WP_REST_Request( 'POST', $ns . '/preview/layout' );
$req->set_header( 'content-type', 'application/json' );
$req->set_body( wp_json_encode( array(
	'title'   => 'My <b>new</b> layout',
	'layouts' => array( 'eventful_layout_preset' => 'grid_layout' ),
	'options' => array( 'eventful_post_limit' => 3, 'not_a_field' => '<script>alert(1)</script>kept' ),
) ) );
$res  = rest_do_request( $req );
$data = $res->get_data();
evft_ok( 'POST /preview/layout answers 200 with a preview address for id 0', 200 === $res->get_status() && ! empty( $data['parked'] ) && false !== strpos( (string) $data['preview_url'], 'layout=0' ), wp_json_encode( $data ) );
evft_ok( 'no layout is created', $count() === $before );

$draft = get_transient( $preview::draft_key( 0, $uid ) );
evft_ok( 'draft parked for this user, title sanitized', is_array( $draft ) && 'My new layout' === $draft['title'] && is_array( $draft['layouts'] ) && is_array( $draft['options'] ), wp_json_encode( $draft ) );
evft_ok( 'values sanitized as on save (no script tags)', false === stripos( wp_json_encode( $draft ), '<script' ), wp_json_encode( $draft['options'] ) );

// The preview's AJAX (filters, pagination) reads the same draft for id 0.
$s = $preview::ajax_settings( 0, '' );
evft_ok( 'AJAX settings for id 0 come from the draft', $s['eventful_view_options'] === $draft['options'] && $s['eventful_layouts'] === $draft['layouts'] );

// The preview document renders from the draft.
$html = $preview::render_preview_html( $draft['options'], $draft['layouts'], 0, false );
evft_ok( 'the unsaved layout renders', is_string( $html ) && strlen( $html ) > 200 && false !== stripos( $html, 'eventful' ), substr( (string) $html, 0, 200 ) );

// The preview screen's id-0 path: reads the draft, never a post.
$src = file_get_contents( ( new ReflectionClass( ltrim( $preview, '\\' ) ) )->getFileName() );
evft_ok( 'preview screen: id 0 is served from the draft, expired draft → 410', false !== strpos( $src, 'self::UNSAVED_ID === $layout_id' ) && false !== strpos( $src, '410' ) );

// Another user cannot see it; a subscriber cannot park one.
$sub = wp_insert_user( array( 'user_login' => 'evft_sub_' . wp_rand(), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
evft_ok( "another user's draft key is different", $preview::draft_key( 0, $sub ) !== $preview::draft_key( 0, $uid ) && false === get_transient( $preview::draft_key( 0, $sub ) ) );
wp_set_current_user( $sub );
$res = rest_do_request( $req );
evft_ok( 'subscriber: refused', in_array( $res->get_status(), array( 401, 403 ), true ), (string) $res->get_status() );
wp_set_current_user( $uid );
wp_delete_user( $sub );

delete_transient( $preview::draft_key( 0, $uid ) );
evft_done( 'unsaved layout preview' );
