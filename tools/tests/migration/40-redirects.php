<?php
/**
 * D-38: where each old address goes (Redirects::target), after a migration.
 * The real requests with The Events Calendar deactivated are tested by
 * 44-redirects-prepare.php + 45-redirects-without-tec.php.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;
use ThemeAtelier\EventfulCore\Standalone\Migration\Redirects;

$fx = evfm_fx();
evfm_reset();
$s = evfm_migrate();
evft_ok( 'migrated', 'done' === $s['status'] );

$copy     = static function ( $key ) use ( $fx ) {
	return Map::new_id( 'event', (int) $fx['events'][ $key ] );
};
$archive  = Events::archive_url();
// With Eventful Pro (and the Standalone front end) venues and organizers have pages.
$page     = static function ( $kind, $old ) use ( $archive ) {
	$url = \ThemeAtelier\EventfulCore\Standalone\Frontend\Format::linked_url( Map::new_id( $kind, (int) $old ) );
	return '' !== $url ? $url : $archive;
};
$pro_page = class_exists( '\\ThemeAtelier\\EventfulPro\\Calendar\\Linked' ) && \ThemeAtelier\EventfulCore\Standalone\Frontend\Router::active();
evft_ok( $pro_page ? 'Pro: venues have pages' : 'no venue pages (Free, or TEC serves the calendar)', $pro_page === ( $archive !== $page( 'venue', $fx['venues']['hall'] ) ) );
$full     = get_permalink( $copy( 'full' ) );
$cases    = array(
	// array( label, vars, not_found, expected )
	array( '?p={old event ID}', array( 'p' => (string) $fx['events']['full'] ), false, $full ),
	array( '?post_type=tribe_events&p={old ID}', array( 'post_type' => Ids::tec( 'EVENT' ), 'p' => (string) $fx['events']['full'] ), true, $full ),
	array( '?p={old venue ID} → its page or the calendar', array( 'p' => (string) $fx['venues']['hall'] ), true, $page( 'venue', $fx['venues']['hall'] ) ),
	array( '?p={old organizer ID} → its page or the calendar', array( 'p' => (string) $fx['orgs']['a'] ), true, $page( 'organizer', $fx['orgs']['a'] ) ),
	array( '?p={draft event} → nothing', array( 'p' => (string) $fx['events']['draft'] ), true, null ),
	array( '?p={trashed event} → nothing', array( 'p' => (string) $fx['events']['trash'] ), true, null ),
	array( '?p={unrelated post} → nothing', array( 'p' => '999999' ), true, null ),
	array( '?tribe_events={slug}', array( Ids::tec( 'EVENT' ) => 'evfm-full-event' ), false, $full ),
	array( '?tribe_events={unknown} → nothing', array( Ids::tec( 'EVENT' ) => 'no-such-event' ), true, null ),
	array( '?tribe_events_cat=jazz', array( Ids::tec( 'CATEGORY' ) => 'jazz' ), false, get_term_link( 'jazz', Ids::eventful( 'CATEGORY' ) ) ),
	array( '?tribe_events_cat=music/jazz/bebop', array( Ids::tec( 'CATEGORY' ) => 'music/jazz/bebop' ), false, get_term_link( 'bebop', Ids::eventful( 'CATEGORY' ) ) ),
	array( '?tribe_venue={slug} → its page or the calendar', array( Ids::tec( 'VENUE' ) => 'evfm-hall' ), true, $page( 'venue', $fx['venues']['hall'] ) ),
	array( '?tribe_venue={unknown} → calendar', array( Ids::tec( 'VENUE' ) => 'no-such-venue' ), true, $archive ),
	array( '?tribe_organizer={slug} → its page or the calendar', array( Ids::tec( 'ORGANIZER' ) => 'evfm-org-a' ), true, $page( 'organizer', $fx['orgs']['a'] ) ),
	array( '/event/evfm-conflict/ (the copy kept the slug, D-43): no redirect', array( Ids::eventful( 'EVENT' ) => 'evfm-conflict' ), false, null ),
	array( '/event/{slug} unchanged: no redirect', array( Ids::eventful( 'EVENT' ) => 'evfm-full-event' ), false, null ),
	array( '/event/{unknown}/ 404: no redirect', array( Ids::eventful( 'EVENT' ) => 'nothing-here' ), true, null ),
	array( 'plain blog request: nothing', array( 'name' => 'evfm-blog-post' ), false, null ),
);
foreach ( $cases as $c ) {
	$got = Redirects::target( $c[1], $c[2] );
	evft_ok( 'target: ' . $c[0], $c[3] === $got, var_export( $got, true ) . ' ≠ ' . var_export( $c[3], true ) );
}
$row = Map::get( 'event', (int) $fx['events']['conflict'] );
evft_ok( 'the conflicting copy kept its slug (D-43)', 'evfm-conflict' === get_post_field( 'post_name', $copy( 'conflict' ) ) && 'evfm-conflict' === $row['old_slug'] && 'evfm-conflict' === $row['new_slug'] );

// A slug that changed in the copy (the copy renamed after the migration
// stands in for "had to change"): the old /event/{slug}/ 404 is redirected.
global $wpdb;
$wpdb->update( Map::table(), array( 'new_slug' => 'evfm-money-renamed' ), array( 'kind' => 'event', 'old_id' => (int) $fx['events']['money'] ) );
wp_update_post( array( 'ID' => $copy( 'money' ), 'post_name' => 'evfm-money-renamed' ) );
$got = Redirects::target( array( Ids::eventful( 'EVENT' ) => 'evfm-money' ), true );
evft_ok( 'changed slug: old /event/{slug}/ → new address', get_permalink( $copy( 'money' ) ) === $got, (string) $got );
$got = Redirects::target( array( 'post_type' => Ids::eventful( 'EVENT' ), 'name' => 'evfm-money' ), true );
evft_ok( 'changed slug via name + post_type', get_permalink( $copy( 'money' ) ) === $got, (string) $got );
evft_ok( 'changed slug but the request found something: no redirect', null === Redirects::target( array( Ids::eventful( 'EVENT' ) => 'evfm-money' ), false ) );

// No mapping table: nothing.
Map::drop();
evft_ok( 'no mapping table: no redirects', null === Redirects::target( array( 'p' => (string) $fx['events']['full'] ), true ) );
Map::install();

evfm_reset();
evft_done( 'redirect targets (' . getenv( 'EVF_FIXTURE' ) . ')' );
