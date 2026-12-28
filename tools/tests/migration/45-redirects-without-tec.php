<?php
/**
 * D-38: with The Events Calendar deactivated after a full migration, every
 * public TEC address recorded by 44-redirects-prepare.php still works (the
 * same address, or a 301 to the copy / the calendar), and none is a 404.
 * Requests are run through WordPress (parse_request, the main query,
 * handle_404, template_redirect), redirects are followed.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Router;
use ThemeAtelier\EventfulCore\Standalone\Migration\Copier;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

$fx = evfm_fx();
evft_ok( 'TEC inactive, Standalone, Eventful serves the calendar', ! class_exists( 'Tribe__Events__Main', false ) && Mode::STANDALONE === Mode::provider() && Router::active() );
flush_rewrite_rules( false );

final class Evfm_Redirect extends Exception {
	public $to;
	public $code_;
	public function __construct( $to, $code ) {
		parent::__construct( 'redirect' );
		$this->to    = $to;
		$this->code_ = $code;
	}
}
remove_all_filters( 'wp_redirect' ); // WP-CLI's own handler only warns.
add_filter( 'wp_redirect', static function ( $to, $code ) {
	throw new Evfm_Redirect( $to, $code );
}, PHP_INT_MAX, 2 );

/**
 * One front-end request. Returns [ status, location|queried object ].
 */
$base    = clone $GLOBALS['wp']; // Keeps the query vars post types added.
$request = static function ( $url ) use ( $base ) {
	$parts = wp_parse_url( $url );
	$query = isset( $parts['query'] ) ? $parts['query'] : '';
	$_GET  = array();
	parse_str( $query, $_GET );
	$_SERVER['REQUEST_URI']    = ( isset( $parts['path'] ) ? $parts['path'] : '/' ) . ( '' !== $query ? '?' . $query : '' );
	$_SERVER['HTTP_HOST']      = $parts['host'];
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$GLOBALS['wp_the_query']   = new WP_Query();
	$GLOBALS['wp_query']       = $GLOBALS['wp_the_query'];
	$GLOBALS['wp']             = clone $base;
	$GLOBALS['wp']->parse_request();
	$GLOBALS['wp']->query_posts();
	$GLOBALS['wp']->handle_404();
	try {
		do_action( 'template_redirect' );
	} catch ( Evfm_Redirect $r ) {
		return array( $r->code_, $r->to );
	}
	return array( is_404() ? 404 : 200, get_queried_object() );
};
$follow = static function ( $url ) use ( $request ) {
	$hops = array();
	for ( $i = 0; $i < 5; $i++ ) {
		$r = $request( $url );
		if ( 301 !== $r[0] && 302 !== $r[0] ) {
			return array( $r[0], $r[1], $hops, $url );
		}
		$hops[] = $r[0];
		$url    = $r[1];
	}
	return array( 'loop', null, $hops, $url );
};

/**
 * The request is Eventful's calendar view (its virtual page) filtered by the
 * copy of TEC category $old.
 */
$cat_view = static function ( $old ) {
	$path = (string) get_query_var( Ids::eventful( 'CATEGORY' ) );
	$term = get_term_by( 'slug', (string) basename( $path ), Ids::eventful( 'CATEGORY' ) );
	return Router::VIRTUAL_ID === (int) get_queried_object_id()
		&& $term && (int) get_term_meta( $term->term_id, Copier::MARKER, true ) === $old;
};

$pro_pages = class_exists( '\\ThemeAtelier\\EventfulPro\\Calendar\\Linked' );
$no_404    = 0;
foreach ( $fx['old_urls'] as $label => $u ) {
	list( $status, $obj, $hops, $final ) = $follow( $u[0] );
	$ok = 200 === $status;
	if ( 0 === strpos( $label, 'event ' ) ) {
		$key  = substr( $label, 6 );
		$want = (int) $fx['copies'][ $key ]; // Also the slug clash: the copy keeps the address (D-43).
		$ok   = $ok && $obj instanceof WP_Post && $want === (int) $obj->ID;
	} elseif ( 0 === strpos( $label, 'category ' ) ) {
		$ok = $ok && $cat_view( (int) $fx['cats'][ substr( $label, 9 ) ] );
	} elseif ( $pro_pages && preg_match( '/^(venue|organizer) (\w+)$/', $label, $m ) ) {
		// Eventful Pro: the copy answers the same address (no redirect).
		$old = 'venue' === $m[1] ? $fx['venues'][ $m[2] ] : $fx['orgs'][ $m[2] ];
		$ok  = $ok && ! $hops && $obj instanceof WP_Post && Map::new_id( $m[1], (int) $old ) === (int) $obj->ID;
	} else {
		$ok = $ok && untrailingslashit( Events::archive_url() ) === untrailingslashit( $final );
	}
	$no_404 += 404 === $status ? 1 : 0;
	evft_ok( "old address works: {$label} ({$u[0]}" . ( $hops ? ' → ' . implode( '→', $hops ) . ' ' . $final : '' ) . ')', $ok, wp_json_encode( array( $status, is_object( $obj ) ? get_class( $obj ) : $obj, $final ) ) );
}
evft_ok( 'no old address is a 404', 0 === $no_404 );

// Old query-string links.
$home  = home_url( '/' );
$links = array(
	'?p={old ID}'                    => array( add_query_arg( 'p', $fx['events']['full'], $home ), (int) $fx['copies']['full'] ),
	'?tribe_events={slug}'           => array( add_query_arg( Ids::tec( 'EVENT' ), 'evfm-full-event', $home ), (int) $fx['copies']['full'] ),
	'?p={old ID} of the slug clash'  => array( add_query_arg( 'p', $fx['events']['conflict'], $home ), (int) $fx['copies']['conflict'] ),
	'?tribe_events_cat=jazz'         => array( add_query_arg( Ids::tec( 'CATEGORY' ), 'jazz', $home ), 'jazz' ),
	'?tribe_venue={slug}'            => array( add_query_arg( Ids::tec( 'VENUE' ), 'evfm-hall', $home ), $pro_pages ? 'venue' : 'archive' ),
);
foreach ( $links as $label => $l ) {
	list( $status, $obj, $hops, $final ) = $follow( $l[0] );
	if ( is_int( $l[1] ) ) {
		$ok = $obj instanceof WP_Post && $l[1] === (int) $obj->ID;
	} elseif ( 'venue' === $l[1] ) {
		$ok = $obj instanceof WP_Post && Map::new_id( 'venue', (int) $fx['venues']['hall'] ) === (int) $obj->ID;
	} elseif ( 'archive' === $l[1] ) {
		$ok = untrailingslashit( Events::archive_url() ) === untrailingslashit( $final );
	} else {
		$ok = $cat_view( (int) $fx['cats'][ $l[1] ] );
	}
	evft_ok( "old link: {$label} → 301", 200 === $status && array( 301 ) === array_unique( $hops ) && $ok, wp_json_encode( array( $status, $hops, $final ) ) );
}

// An address that never existed is still a 404 (no catch-all redirect).
$r = $follow( home_url( '/event/never-existed/' ) );
evft_ok( 'unknown event address: 404, not redirected', 404 === $r[0] && ! $r[2], wp_json_encode( array( $r[0], $r[2], $r[3] ) ) );

evft_done( 'redirects without TEC (' . getenv( 'EVF_FIXTURE' ) . ')' );
