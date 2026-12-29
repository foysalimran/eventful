<?php
/**
 * Eventful on a site with the trash switched off (EMPTY_TRASH_DAYS 0). There
 * wp_trash_post() deletes for good, so the MCP tool trash-items must refuse,
 * dry run included, and the admin's REST routes must refuse a move to the
 * trash and still delete when asked to delete.
 *
 * Run by mcp-write.sh inside the isolated evfsnap_ install (throwaway data),
 * with EMPTY_TRASH_DAYS defined as 0 before WordPress loads.
 */
require dirname( __DIR__ ) . '/snapshots/lib.php';
evfsnap_require_isolated( 'trash-off.php' );

use ThemeAtelier\EventfulCore\Mcp\Helper;

$fail = 0;
$ok   = static function ( $label, $cond, $extra = '' ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . ( $cond || '' === $extra ? '' : '  -> ' . $extra ) . "\n";
	if ( ! $cond ) {
		$fail++;
	}
};
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
$ok( 'trash off: EMPTY_TRASH_DAYS is 0 in this run', defined( 'EMPTY_TRASH_DAYS' ) && ! EMPTY_TRASH_DAYS );

// One new item of every type.
$new = static function ( $type, $post_type ) {
	return array(
		'type' => $type,
		'id'   => (int) wp_insert_post( array( 'post_type' => $post_type, 'post_status' => 'publish', 'post_title' => "Trash off: $type" ) ),
	);
};
$items = array(
	$new( 'event', Helper::name( 'event' ) ),
	$new( 'venue', Helper::name( 'venue' ) ),
	$new( 'organizer', Helper::name( 'organizer' ) ),
);
$view  = wp_get_ability( 'eventful/upsert-view' )->execute( array( 'title' => 'Trash off: view', 'layout' => 'grid_layout' ) );
$ok( 'trash off: a view to test with', ! is_wp_error( $view ), is_wp_error( $view ) ? $view->get_error_message() : '' );
if ( ! is_wp_error( $view ) ) {
	$items[] = array( 'type' => 'view', 'id' => (int) $view['view']['view']['id'] );
}

$tool = wp_get_ability( 'eventful/trash-items' );
$all  = array( 'the dry run' => array( 'items' => $items ) );
foreach ( $items as $item ) {
	$all[ "a real run, {$item['type']}" ] = array( 'items' => array( $item ), 'dry_run' => false );
}
foreach ( $all as $label => $input ) {
	$r    = $tool->execute( $input );
	$json = is_wp_error( $r ) ? json_decode( $r->get_error_message(), true ) : array();
	$ok( "trash off: $label is refused with trash_disabled", 'trash_disabled' === ( $json['error']['code'] ?? '' ), substr( is_wp_error( $r ) ? $r->get_error_message() : wp_json_encode( $r ), 0, 300 ) );
}
foreach ( $items as $item ) {
	clean_post_cache( $item['id'] );
	$ok( "trash off: the {$item['type']} is still there", $item['id'] && in_array( get_post_status( $item['id'] ), array( 'publish', 'draft' ), true ), var_export( get_post_status( $item['id'] ), true ) );
}

// The admin's own routes: layouts in both modes, the calendar's in Standalone.
$rest = static function ( $method, $route, array $params = array() ) {
	$req = new WP_REST_Request( $method, $route );
	foreach ( $params as $k => $v ) {
		$req->set_param( $k, $v );
	}
	return rest_do_request( $req )->get_status();
};
$tec  = 'tec' === getenv( 'EVF_MODE' );
$ns   = 'pro' === getenv( 'EVF_EDITION' ) ? '/eventful-pro/v1' : '/eventful/v1';
$base = array(
	'event'     => '/eventful/v1/admin/events',
	'venue'     => '/eventful/v1/admin/venues',
	'organizer' => '/eventful/v1/admin/organizers',
	'view'      => $ns . '/posts/layout',
);
foreach ( $items as $item ) {
	$type = $item['type'];
	$id   = $item['id'];
	if ( $tec && 'view' !== $type ) {
		wp_delete_post( $id, true );
		continue;
	}
	$there = static function () use ( $id ) {
		clean_post_cache( $id );
		return in_array( get_post_status( $id ), array( 'publish', 'draft' ), true );
	};
	$code  = $rest( 'DELETE', "{$base[ $type ]}/$id" );
	$ok( "trash off: the admin's move to the trash is refused, the $type stays", 501 === $code && $there(), (string) $code );
	$code = $rest( 'POST', "{$base[ $type ]}/bulk", array( 'action' => 'trash', 'ids' => array( $id ) ) );
	$ok( "trash off: the bulk move to the trash is refused, the $type stays", 501 === $code && $there(), (string) $code );
	$code = 'venue' === $type
		? $rest( 'POST', "{$base[ $type ]}/bulk", array( 'action' => 'delete', 'ids' => array( $id ) ) )
		: $rest( 'DELETE', "{$base[ $type ]}/$id", array( 'force' => '1' ) );
	clean_post_cache( $id );
	$ok( "trash off: \"Delete permanently\" deletes the $type", 200 === $code && ! get_post( $id ), (string) $code );
}

echo $fail ? "FAILED: $fail\n" : "all ok\n";
if ( $fail ) {
	exit( 1 );
}
