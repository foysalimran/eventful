<?php
/**
 * View saving through the admin REST routes (create, edit, partial save,
 * retired keys, legacy presets, duplicate, bulk, preview, trash/restore/delete).
 *
 * Writes a normalized transcript of every response and every stored value to
 * the file named by EVF_OUT, so a refactor of the save path can be checked
 * byte for byte against a run on the code before it. Also prints ok/FAIL
 * checks of the shared ViewStore service where the edition has one.
 *
 * Run by view-store.sh inside the isolated evfsnap_ install.
 */
require dirname( __DIR__ ) . '/snapshots/lib.php';
evfsnap_require_isolated( 'view-store.php' );

$ed   = evfsnap_edition();
$ns   = '/' . $ed['ns'];
$out  = getenv( 'EVF_OUT' );
$fail = 0;
$ok   = static function ( $label, $cond ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $cond ) {
		$fail++;
	}
};

// ─── Transcript helpers ────────────────────────────────────────────────────

$log  = array();
$ids  = array(); // post id => token
$tok  = static function ( $id ) use ( &$ids ) {
	$id = (int) $id;
	if ( ! isset( $ids[ $id ] ) ) {
		$ids[ $id ] = 'V' . ( count( $ids ) + 1 );
	}
	return '{{' . $ids[ $id ] . '}}';
};
$norm = static function ( $data ) use ( &$norm, &$ids, $tok ) {
	if ( is_array( $data ) ) {
		$clean = array();
		foreach ( $data as $k => $v ) {
			if ( in_array( $k, array( 'date', 'modified' ), true ) ) {
				$v = '{{time}}';
			} elseif ( 'id' === $k && is_int( $v ) && $v > 0 ) {
				$v = $tok( $v );
			} else {
				$v = $norm( $v );
			}
			$clean[ $k ] = $v;
		}
		return $clean;
	}
	if ( is_string( $data ) ) {
		$data = str_replace( home_url(), '{{home}}', $data );
		$data = preg_replace( '/_wpnonce=[0-9a-f]+/', '_wpnonce={{nonce}}', $data );
		foreach ( $ids as $id => $name ) {
			$data = preg_replace( '/(?<![0-9])' . $id . '(?![0-9])/', '{{' . $name . '}}', $data );
		}
	}
	return $data;
};
$state = static function ( $id ) use ( $norm ) {
	$post = get_post( $id );
	if ( ! $post ) {
		return 'gone';
	}
	$meta = array();
	foreach ( get_post_meta( $id ) as $key => $values ) {
		if ( '_' === substr( $key, 0, 1 ) && '_wp_trash_meta_status' !== $key ) {
			continue;
		}
		$meta[ $key ] = array_map( 'maybe_unserialize', $values );
	}
	ksort( $meta );
	return $norm( array(
		'title'  => $post->post_title,
		'status' => $post->post_status,
		'type'   => $post->post_type,
		'author' => (int) $post->post_author,
		'meta'   => $meta,
	) );
};
$call = static function ( $label, $method, $route, array $params = array(), array $watch = array() ) use ( &$log, $ns, $norm, $state, $tok ) {
	$req = new WP_REST_Request( $method, $ns . $route );
	foreach ( $params as $k => $v ) {
		$req->set_param( $k, $v );
	}
	$res  = rest_do_request( $req );
	$data = $res->get_data();
	if ( is_array( $data ) && isset( $data['id'] ) && is_int( $data['id'] ) ) {
		$tok( $data['id'] );
	}
	$entry = array(
		'step'   => $label,
		'call'   => $method . ' ' . $norm( $route ),
		'status' => $res->get_status(),
		'data'   => $norm( $data ),
	);
	foreach ( $watch as $id ) {
		$entry['state'][ $norm( (string) $id ) ] = $state( $id );
	}
	$log[] = $entry;
	return $data;
};

// ─── Input built from the edition's own schema ─────────────────────────────

$schema = evfsnap_rest( 'GET', "{$ns}/schema/layout" );
$log[]  = array( 'step' => 'schema hash', 'sha1' => sha1( wp_json_encode( $schema ) ) );

// Dirty every string default (markup, a script tag, surrounding space) and add
// keys the schema does not have, so the sanitizer's work shows in the transcript.
$dirty = static function ( array $values ) {
	$n = 0;
	foreach ( $values as $k => $v ) {
		if ( is_string( $v ) && $n < 12 ) {
			$values[ $k ] = "  {$v} <b>bold</b><script>alert(1)</script>\n";
			$n++;
		}
	}
	$values['zz_unknown_key'] = '<i>kept?</i>';
	$values['zz_unknown_arr'] = array( 'a' => '<script>x</script>', 'b' => 2 );
	return $values;
};
$layouts = $dirty( $schema['layouts']['defaults'] );
$options = $dirty( $schema['options']['defaults'] );

// ─── Creates ───────────────────────────────────────────────────────────────

$a = $call( 'create, full payload, draft', 'POST', '/posts/layout', array(
	'title'   => ' My <b>view</b> ',
	'status'  => 'draft',
	'layouts' => $layouts,
	'options' => $options,
) );
$a = (int) $a['id'];
$log[ count( $log ) - 1 ]['state'][ $tok( $a ) ] = $state( $a );

$b = $call( 'create, no title, bad status', 'POST', '/posts/layout', array( 'status' => 'future' ) );
$b = (int) $b['id'];
$log[ count( $log ) - 1 ]['state'][ $tok( $b ) ] = $state( $b );

$c = $call( 'create, layouts only, private status refused', 'POST', '/posts/layout', array(
	'title'   => 'Layouts only',
	'status'  => 'private',
	'layouts' => array( 'eventful_layout_preset' => 'grid_layout' ),
	'options' => 'not-an-array',
) );
$c = (int) $c['id'];
$log[ count( $log ) - 1 ]['state'][ $tok( $c ) ] = $state( $c );

$call( 'create, unknown type', 'POST', '/posts/nope', array( 'title' => 'x' ) );

// ─── Reads ─────────────────────────────────────────────────────────────────

$item = $call( 'get item', 'GET', "/posts/layout/{$a}" );
$log[ count( $log ) - 1 ]['data'] = array(
	'post'        => $norm( $item['post'] ),
	'values_sha1' => sha1( wp_json_encode( $item['values'] ) ),
	'shortcode'   => $norm( $item['shortcode'] ),
	'preview_url' => $norm( $item['preview_url'] ),
);
$list = $call( 'list', 'GET', '/posts/layout', array( 'per_page' => 50, 'orderby' => 'ID', 'order' => 'ASC' ) );

// ─── Updates ───────────────────────────────────────────────────────────────

// A key the schema no longer declares, stored by an older release.
$stored                     = get_post_meta( $a, 'eventful_layouts', true );
$stored['zz_retired_field'] = 'old value';
update_post_meta( $a, 'eventful_layouts', $stored );
$stored_opts                     = get_post_meta( $a, 'eventful_view_options', true );
$stored_opts['zz_retired_opt']   = array( 'nested' => 'old' );
update_post_meta( $a, 'eventful_view_options', $stored_opts );

$call( 'update, layouts only (options untouched, retired key kept)', 'PUT', "/posts/layout/{$a}", array(
	'layouts' => array_merge( $schema['layouts']['defaults'], array( 'zz_new' => 'n' ) ),
), array( $a ) );

$call( 'update, options sent with retired key cleared', 'PUT', "/posts/layout/{$a}", array(
	'options' => array_merge( $schema['options']['defaults'], array( 'zz_retired_opt' => '' ) ),
), array( $a ) );

$call( 'update, title + private status', 'PUT', "/posts/layout/{$a}", array(
	'title'  => 'Renamed <em>view</em>',
	'status' => 'private',
), array( $a ) );

$call( 'update, bad status ignored, empty title', 'PUT', "/posts/layout/{$a}", array(
	'title'  => '',
	'status' => 'trash',
), array( $a ) );

$call( 'update, wrong id', 'PUT', '/posts/layout/99999999', array( 'title' => 'x' ) );
$page = wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'A page', 'post_status' => 'publish' ) );
$tok( $page );
$call( 'update, id of a page', 'PUT', "/posts/layout/{$page}", array( 'title' => 'x' ), array( $page ) );

// ─── Legacy carousel presets (read side only) ──────────────────────────────

$legacy = wp_insert_post( array( 'post_type' => 'eventful', 'post_title' => 'Legacy', 'post_status' => 'publish' ) );
$tok( $legacy );
update_post_meta( $legacy, 'eventful_layouts', array( 'eventful_layout_preset' => 'multi-rows', 'carousel_style' => 'standard' ) );
update_post_meta( $legacy, 'eventful_view_options', array( 'event_filter' => '_EventStartDate' ) );
$li = $call( 'get legacy item', 'GET', "/posts/layout/{$legacy}", array(), array( $legacy ) );
$log[ count( $log ) - 1 ]['data'] = array(
	'preset'       => $li['values']['layouts']['eventful_layout_preset'] ?? null,
	'style'        => $li['values']['layouts']['carousel_style'] ?? null,
	'event_filter' => $li['values']['options']['event_filter'] ?? null,
);
$legacy2 = wp_insert_post( array( 'post_type' => 'eventful', 'post_title' => 'Legacy 2', 'post_status' => 'publish' ) );
$tok( $legacy2 );
update_post_meta( $legacy2, 'eventful_layouts', array( 'eventful_layout_preset' => 'ticker' ) );
$li = $call( 'get legacy item, no style', 'GET', "/posts/layout/{$legacy2}" );
$log[ count( $log ) - 1 ]['data'] = array(
	'preset' => $li['values']['layouts']['eventful_layout_preset'] ?? null,
	'style'  => $li['values']['layouts']['carousel_style'] ?? null,
);
$rows = $call( 'list rows for legacy', 'GET', '/posts/layout', array( 'search' => 'Legacy', 'orderby' => 'ID', 'order' => 'ASC' ) );

// ─── Duplicate and bulk ────────────────────────────────────────────────────

add_post_meta( $a, 'zz_addon_meta', 'addon' );
add_post_meta( $a, '_zz_private_meta', 'private' );
$d = $call( 'duplicate', 'POST', "/posts/layout/{$a}/duplicate" );
$d = (int) $d['id'];
$log[ count( $log ) - 1 ]['state'][ $tok( $d ) ] = $state( $d );
$log[ count( $log ) - 1 ]['private_meta_copied'] = (bool) get_post_meta( $d, '_zz_private_meta', true );

$before = wp_count_posts( 'eventful' );
$call( 'bulk duplicate (one view, one page)', 'POST', '/posts/layout/bulk', array( 'action' => 'duplicate', 'ids' => array( $b, $page ) ) );
$copies = get_posts( array( 'post_type' => 'eventful', 'post_status' => 'any', 'title' => $b ? get_the_title( $b ) . ' (copy)' : '', 'fields' => 'ids' ) );
foreach ( $copies as $copy ) {
	$log[ count( $log ) - 1 ]['state'][ $tok( $copy ) ] = $state( $copy );
}
$call( 'bulk publish', 'POST', '/posts/layout/bulk', array( 'action' => 'publish', 'ids' => array( $a, $b, $d ) ), array( $a, $b, $d ) );
$call( 'bulk draft', 'POST', '/posts/layout/bulk', array( 'action' => 'draft', 'ids' => array( $d ) ), array( $d ) );
$call( 'bulk unknown action', 'POST', '/posts/layout/bulk', array( 'action' => 'explode', 'ids' => array( $a ) ) );

// ─── Preview ───────────────────────────────────────────────────────────────

$call( 'preview saved view', 'POST', "/posts/layout/{$a}/preview", array( 'layouts' => $layouts, 'options' => $options ) );
$key_class = $ed['pro'] ? '\\ThemeAtelier\\EventfulPro\\Admin\\Preview\\Preview' : '\\ThemeAtelier\\Eventful\\Admin\\Preview\\Preview';
$log[ count( $log ) - 1 ]['parked'] = $norm( get_transient( $key_class::draft_key( $a, get_current_user_id() ) ) );
$call( 'preview unsaved view', 'POST', '/preview/layout', array( 'title' => ' T <b>x</b>', 'layouts' => array( 'eventful_layout_preset' => 'center' ), 'options' => 'x' ) );
$log[ count( $log ) - 1 ]['parked'] = $norm( get_transient( $key_class::draft_key( $key_class::UNSAVED_ID, get_current_user_id() ) ) );

// ─── Trash, restore, delete ────────────────────────────────────────────────

$call( 'trash', 'DELETE', "/posts/layout/{$d}", array(), array( $d ) );
$call( 'restore', 'POST', "/posts/layout/{$d}/restore", array(), array( $d ) );
$call( 'trash again', 'DELETE', "/posts/layout/{$d}", array(), array( $d ) );
$call( 'delete trashed', 'DELETE', "/posts/layout/{$d}", array(), array( $d ) );
$call( 'force delete', 'DELETE', "/posts/layout/{$c}", array( 'force' => 1 ), array( $c ) );

// ─── Write the transcript ──────────────────────────────────────────────────

if ( $out ) {
	file_put_contents( $out, wp_json_encode( $log, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n" );
	echo 'transcript ' . basename( $out ) . ' (' . count( $log ) . " steps)\n";
}

// ─── ViewStore service (after the extraction) ──────────────────────────────

$store_class = $ed['pro'] ? '\\ThemeAtelier\\EventfulPro\\Admin\\Views\\ViewStore' : '\\ThemeAtelier\\Eventful\\Admin\\Views\\ViewStore';
if ( ! class_exists( $store_class ) ) {
	echo "skip ViewStore checks (no {$store_class})\n";
	exit( $fail ? 1 : 0 );
}

$store = $store_class::instance();
$ok( 'ViewStore::instance() is shared', $store === $store_class::instance() );

$id = $store->create( array(
	'title'   => 'From the store',
	'status'  => 'draft',
	'layouts' => $layouts,
	'options' => $options,
) );
$ok( 'create() returns an id', is_int( $id ) && $id > 0 && 'eventful' === get_post_type( $id ) );

// The same payload through REST must store the same values.
$rest_id = evfsnap_rest( 'POST', "{$ns}/posts/layout", array( 'title' => 'From REST', 'status' => 'draft', 'layouts' => $layouts, 'options' => $options ) );
$rest_id = (int) $rest_id['id'];
foreach ( array( 'eventful_layouts', 'eventful_view_options' ) as $key ) {
	$ok( "create() stores {$key} exactly as REST does", get_post_meta( $id, $key, true ) === get_post_meta( $rest_id, $key, true ) );
}
$ok( 'create() keeps the status', 'draft' === get_post_status( $id ) );
$ok( 'create() defaults to publish and "Untitled view"', 'publish' === get_post_status( $n = $store->create( array() ) ) && '' !== get_the_title( $n ) );

$before_opts = get_post_meta( $id, 'eventful_view_options', true );
$res         = $store->update( $id, array( 'layouts' => array( 'eventful_layout_preset' => 'list_layout' ) ) );
$ok( 'update() returns true', true === $res );
$ok( 'update() leaves an unsent blob alone', get_post_meta( $id, 'eventful_view_options', true ) === $before_opts );
$ok( 'update() writes the sent blob', 'list_layout' === ( get_post_meta( $id, 'eventful_layouts', true )['eventful_layout_preset'] ?? '' ) );
$ok( 'update() refuses a non-view', is_wp_error( $store->update( $page, array( 'title' => 'x' ) ) ) );
$ok( 'update() refuses a missing id', is_wp_error( $store->update( 99999999, array( 'title' => 'x' ) ) ) );

$copy = $store->duplicate( $id );
$ok( 'duplicate() copies the blobs', is_int( $copy ) && get_post_meta( $copy, 'eventful_layouts', true ) === get_post_meta( $id, 'eventful_layouts', true ) );
$ok( 'duplicate() refuses a non-view', is_wp_error( $store->duplicate( $page ) ) );

$clean = $store->sanitize( 'layouts', array( 'zz' => '<script>x</script>' ) );
$ok( 'sanitize() cleans without saving', is_array( $clean ) && false === strpos( wp_json_encode( $clean ), '<script>' ) );
$ok( 'shortcode()', "[eventful id=\"{$id}\"]" === $store->shortcode( $id ) );
$ok( 'is_view()', $store->is_view( $id ) && ! $store->is_view( $page ) && ! $store->is_view( 0 ) );

$read = $store->read( $legacy );
$ok( 'read() normalizes a legacy preset', 'carousel_layout' === ( $read['layouts']['eventful_layout_preset'] ?? '' ) );

exit( $fail ? 1 : 0 );
