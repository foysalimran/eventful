<?php
/**
 * The event editor's Publishing card (2026-12-15): URL Slug is set and kept
 * through the REST API on create and on update (WordPress de-duplicates it),
 * and categories (by id) and tags (by name, created on save) still save.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;

$admin = get_user_by( 'login', 'evfsnap' )->ID;
$call  = static function ( $method, $route, array $params = array() ) use ( $admin ) {
	wp_set_current_user( $admin );
	$req = new WP_REST_Request( $method, '/eventful/v1/admin' . $route );
	foreach ( $params as $k => $v ) {
		$req->set_param( $k, $v );
	}
	$res = rest_do_request( $req );
	return array( $res->get_status(), $res->get_data() );
};
$details = array( 'start_date' => '2031-05-01', 'end_date' => '2031-05-01', 'start_time' => '10:00', 'end_time' => '11:00' );

// Create with a slug.
list( $st, $a ) = $call( 'POST', '/events', array( 'title' => 'Slug test A', 'status' => 'publish', 'slug' => 'My Custom Slug!', 'details' => $details ) );
evft_ok( 'create with a slug: saved, sanitized like WordPress', 200 === $st && 'my-custom-slug' === $a['slug'] && 'my-custom-slug' === get_post( $a['id'] )->post_name, $st . ' ' . wp_json_encode( $a['slug'] ?? $a ) );

// Without a slug, one comes from the title as before.
list( $st, $b ) = $call( 'POST', '/events', array( 'title' => 'Slug test B', 'status' => 'publish', 'details' => $details ) );
evft_ok( 'create without a slug: from the title', 200 === $st && 'slug-test-b' === $b['slug'], wp_json_encode( $b['slug'] ?? $b ) );

// Update to a slug another event has: WordPress makes it unique.
list( $st, $b2 ) = $call( 'POST', '/events/' . $b['id'], array( 'slug' => 'my-custom-slug' ) );
evft_ok( 'update to a taken slug: made unique', 200 === $st && 'my-custom-slug-2' === $b2['slug'], wp_json_encode( $b2['slug'] ?? $b2 ) );
list( $st, $b3 ) = $call( 'POST', '/events/' . $b['id'], array( 'slug' => 'another-one' ) );
evft_ok( 'update to a free slug', 200 === $st && 'another-one' === $b3['slug'] );
list( $st, $b4 ) = $call( 'POST', '/events/' . $b['id'], array( 'title' => 'Slug test B renamed' ) );
evft_ok( 'a save without a slug leaves it as it is', 200 === $st && 'another-one' === $b4['slug'] );

// Categories (a new one created first, as the picker does) and tags (by name).
list( $st, $cat ) = $call( 'POST', '/categories', array( 'name' => 'Picker Cat' ) );
evft_ok( 'Add Category: created, id returned', 200 === $st && $cat['id'] > 0 && 'Picker Cat' === $cat['name'] );
list( $st, $c ) = $call( 'POST', '/events/' . $a['id'], array( 'categories' => array( $cat['id'] ), 'tags' => array( 'brand-new-tag', 'second tag' ) ) );
$got_cats = wp_get_object_terms( $a['id'], Ids::eventful( 'CATEGORY' ), array( 'fields' => 'ids' ) );
$got_tags = wp_get_object_terms( $a['id'], Ids::eventful( 'TAG' ), array( 'fields' => 'names' ) );
sort( $got_tags );
evft_ok( 'category saved by id', array( (int) $cat['id'] ) === array_map( 'intval', $got_cats ) && array( (int) $cat['id'] ) === $c['categories'] );
evft_ok( 'new tags created on save, by name', array( 'brand-new-tag', 'second tag' ) === $got_tags, wp_json_encode( $got_tags ) );
list( $st, $l ) = $call( 'GET', '/lookups' );
$lc = wp_list_filter( $l['categories'], array( 'id' => (int) $cat['id'] ) );
evft_ok( 'lookups list categories with their parent (for the tree) and the tags', 1 === count( $lc ) && array_key_exists( 'parent', reset( $lc ) ) && in_array( 'brand-new-tag', $l['tags'], true ) );

foreach ( array( $a['id'], $b['id'] ) as $id ) {
	wp_delete_post( $id, true );
}
wp_delete_term( $cat['id'], Ids::eventful( 'CATEGORY' ) );
foreach ( array( 'brand-new-tag', 'second tag' ) as $n ) {
	$t = get_term_by( 'name', $n, Ids::eventful( 'TAG' ) );
	if ( $t ) {
		wp_delete_term( $t->term_id, Ids::eventful( 'TAG' ) );
	}
}
evft_done( 'event slug and terms' );
