<?php
/**
 * D-75: The Events Calendar Pro's venue coordinates and events with more than
 * one venue move with the migration. `_VenueLat` / `_VenueLng` are copied to
 * Eventful's keys (`_VenueGeoAddress` and `_VenueOverwriteCoords`, Pro's
 * geocoding bookkeeping, are skipped and not listed); every `_EventVenueID`
 * row is copied, in order, and the links check passes. Free keeps them too
 * (shown once Pro is active). TEC's meta is only read.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

$fx    = evfm_fx();
$pro   = 'pro' === getenv( 'EVF_EDITION' );
$label = ( $pro ? 'pro' : 'free' ) . ', ' . getenv( 'EVF_FIXTURE' );
evfm_reset();

$hall  = (int) $fx['venues']['hall'];
$park  = (int) $fx['venues']['park'];
$money = (int) $fx['events']['money'];
$first = (int) get_post_meta( $money, '_EventVenueID', true );
update_post_meta( $hall, '_VenueLat', '41.8781' );
update_post_meta( $hall, '_VenueLng', '-87.6298' );
update_post_meta( $hall, '_VenueGeoAddress', '1 Main St Chicago IL 60601 United States' );
update_post_meta( $hall, '_VenueOverwriteCoords', '1' );
delete_post_meta( $money, '_EventVenueID' );
add_post_meta( $money, '_EventVenueID', $park );
add_post_meta( $money, '_EventVenueID', $hall );
$before = evfm_tec_checksum();

$run    = evfm_migrate();
$checks = is_array( $run ) && isset( $run['verify']['checks'] ) ? wp_list_pluck( $run['verify']['checks'], 'ok', 'id' ) : array();
evft_ok( "migration done and verified, links check passes ({$label})", is_array( $run ) && 'done' === $run['status'] && ! empty( $checks['links'] ), wp_json_encode( is_array( $run ) ? array( $run['status'], $run['verify'] ) : $run ) );
$h = Map::new_id( 'venue', $hall );
evft_ok( 'coordinates copied', '41.8781' === get_post_meta( $h, Ids::eventful( 'VENUE_LAT' ), true ) && '-87.6298' === get_post_meta( $h, Ids::eventful( 'VENUE_LNG' ), true ) );
$unmapped = array_keys( (array) ( $run['report']['unmapped_meta'] ?? array() ) );
evft_ok( 'geocoding bookkeeping not copied nor listed', ! metadata_exists( 'post', $h, '_VenueGeoAddress' ) && ! array_intersect( array( '_VenueLat', '_VenueLng', '_VenueGeoAddress', '_VenueOverwriteCoords' ), $unmapped ), wp_json_encode( $unmapped ) );
$copy = Map::new_id( 'event', $money );
evft_ok( 'both venues, in order', array( Map::new_id( 'venue', $park ), $h ) === array_map( 'intval', get_post_meta( $copy, Ids::eventful( 'META_VENUE_ID' ) ) ), wp_json_encode( get_post_meta( $copy, Ids::eventful( 'META_VENUE_ID' ) ) ) );
if ( $pro ) {
	evft_ok( 'Pro: the event has both venues', array( Map::new_id( 'venue', $park ), $h ) === ThemeAtelier\EventfulPro\Calendar\Multiple_Venues::of( $copy ) );
}
evft_ok( "The Events Calendar's data unchanged by the move", evfm_tec_checksum() === $before );

Migration::return_now();
foreach ( array( '_VenueLat', '_VenueLng', '_VenueGeoAddress', '_VenueOverwriteCoords' ) as $k ) {
	delete_post_meta( $hall, $k );
}
delete_post_meta( $money, '_EventVenueID' );
if ( $first ) {
	add_post_meta( $money, '_EventVenueID', $first );
}
evfm_reset();
evft_done( "venue coordinates and several venues in the migration ({$label})" );
