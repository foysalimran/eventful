<?php
/**
 * Restoring a trashed view brings it back with the status it had before the
 * trash (PLUGIN-ISSUES #47). It used to come back as a draft every time:
 * WordPress restores to "draft" and deletes _wp_trash_meta_status inside
 * wp_untrash_post(), so the code that read the meta afterwards never ran.
 * Covers the single restore route and the bulk "restore" action.
 */
require __DIR__ . '/_lib.php';

$pro = class_exists( '\ThemeAtelier\EventfulPro\Frontend\Frontend' );
$ns  = $pro ? '/eventful-pro/v1' : '/eventful/v1';

global $wp_rest_server;
$wp_rest_server = null;
rest_get_server();

wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
$call = static function ( $method, $route, array $params = array() ) use ( $ns ) {
	$req = new WP_REST_Request( $method, $ns . $route );
	foreach ( $params as $k => $v ) {
		$req->set_param( $k, $v );
	}
	$res = rest_do_request( $req );
	return array( $res->get_status(), $res->get_data() );
};

$made = array();
$view = static function ( $status, $title ) use ( &$made ) {
	$args = array( 'post_type' => 'eventful', 'post_title' => $title, 'post_status' => $status );
	if ( 'future' === $status ) {
		$args['post_date'] = gmdate( 'Y-m-d H:i:s', time() + 30 * DAY_IN_SECONDS );
	}
	$id     = wp_insert_post( $args );
	$made[] = $id;
	update_post_meta( $id, 'eventful_layouts', array( 'eventful_layout_preset' => 'grid_layout' ) );
	return $id;
};

// ── Single restore: every status comes back as it was ─────────────────────
foreach ( array( 'publish', 'private', 'pending', 'draft', 'future' ) as $status ) {
	$id = $view( $status, "Restore $status" );
	list( $code ) = $call( 'DELETE', "/posts/layout/$id" );
	evft_ok( "single: $status view trashed", 200 === $code && 'trash' === get_post_status( $id ) );
	list( $code, $data ) = $call( 'POST', "/posts/layout/$id/restore" );
	clean_post_cache( $id );
	evft_ok( "single: $status view restored as $status", 200 === $code && ! empty( $data['restored'] ) && $status === get_post_status( $id ), get_post_status( $id ) );
	evft_ok( "single: $status view keeps its meta", array( 'eventful_layout_preset' => 'grid_layout' ) === get_post_meta( $id, 'eventful_layouts', true ) );
}

// ── Bulk restore ──────────────────────────────────────────────────────────
$a = $view( 'publish', 'Bulk published' );
$b = $view( 'draft', 'Bulk draft' );
list( $code, $data ) = $call( 'POST', '/posts/layout/bulk', array( 'action' => 'trash', 'ids' => array( $a, $b ) ) );
evft_ok( 'bulk: both trashed', 200 === $code && 'trash' === get_post_status( $a ) && 'trash' === get_post_status( $b ) );
list( $code, $data ) = $call( 'POST', '/posts/layout/bulk', array( 'action' => 'restore', 'ids' => array( $a, $b ) ) );
clean_post_cache( $a );
clean_post_cache( $b );
evft_ok( 'bulk: restore affects both', 200 === $code && 2 === (int) $data['affected'], wp_json_encode( $data ) );
evft_ok( 'bulk: published view restored as published', 'publish' === get_post_status( $a ), get_post_status( $a ) );
evft_ok( 'bulk: draft view restored as draft', 'draft' === get_post_status( $b ), get_post_status( $b ) );

// ── Only this restore is changed: WordPress's own untrash still drafts ─────
$post   = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'Evft plain post', 'post_status' => 'publish' ) );
$made[] = $post;
wp_trash_post( $post );
wp_untrash_post( $post );
evft_ok( 'other posts: WordPress default (draft) is untouched', 'draft' === get_post_status( $post ), get_post_status( $post ) );

// Later tests check what a new install looks like: leave nothing behind.
foreach ( $made as $id ) {
	wp_delete_post( $id, true );
}
evft_done( 'view restore status' );
