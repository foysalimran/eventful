<?php
/**
 * D-69: The Events Calendar Pro's venue and organizer categories
 * (tec_venue_category / tec_organizer_category) move with the venues and
 * organizers: terms copied once (with their parents), assigned to the copies,
 * a category of the same name used as it is, a second run unchanged, The Events
 * Calendar's terms only read, and a rollback deletes the copied categories that
 * no longer label anything.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Migration\Copier;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

$fx = evfm_fx();
evfm_reset();
$vtax = Ids::tec( 'VENUE_CATEGORY' );
$otax = Ids::tec( 'ORGANIZER_CATEGORY' );
$ev   = Ids::eventful( 'VENUE_CATEGORY' );
$eo   = Ids::eventful( 'ORGANIZER_CATEGORY' );
evft_ok( "Eventful's taxonomies are registered and private", taxonomy_exists( $ev ) && taxonomy_exists( $eo ) && ! get_taxonomy( $ev )->public && ! is_taxonomy_viewable( $eo ) );

// The Events Calendar Pro's taxonomies (registered here only to make the terms).
register_taxonomy( $vtax, Ids::tec( 'VENUE' ), array( 'hierarchical' => true ) );
register_taxonomy( $otax, Ids::tec( 'ORGANIZER' ), array( 'hierarchical' => true ) );
$indoor  = wp_insert_term( 'Indoor', $vtax, array( 'slug' => 'evfm-indoor', 'description' => 'Under a roof' ) );
$theatre = wp_insert_term( 'Theatre', $vtax, array( 'slug' => 'evfm-theatre', 'parent' => $indoor['term_id'] ) );
$partner = wp_insert_term( 'Partner', $otax, array( 'slug' => 'evfm-partner' ) );
$hall    = (int) $fx['venues']['hall'];
$park    = (int) $fx['venues']['park'];
$org     = (int) $fx['orgs']['a'];
wp_set_object_terms( $hall, array( (int) $theatre['term_id'] ), $vtax );
wp_set_object_terms( $org, array( (int) $partner['term_id'] ), $otax );
// An Eventful organizer category of the same name already exists.
$own = wp_insert_term( 'Partner', $eo, array( 'slug' => 'evfm-own-partner' ) );
$before = evfm_tec_checksum();

$run = evfm_migrate();
evft_ok( 'migration done', 'done' === $run['status'] );
$hall_copy = Map::new_id( 'venue', $hall );
$park_copy = Map::new_id( 'venue', $park );
$org_copy  = Map::new_id( 'organizer', $org );
$got       = wp_get_object_terms( $hall_copy, $ev );
$t         = $got ? $got[0] : null;
$parent    = $t ? get_term( $t->parent, $ev ) : null;
evft_ok( 'venue category copied with its parent, slug and description', $t && 'Theatre' === $t->name && 'evfm-theatre' === $t->slug && $parent instanceof WP_Term && 'Indoor' === $parent->name && 'Under a roof' === $parent->description, wp_json_encode( $got ) );
evft_ok( 'copies are marked with the source term', $t && (int) $theatre['term_id'] === (int) get_term_meta( $t->term_id, Copier::MARKER, true ) );
evft_ok( 'a venue without categories gets none', array() === wp_get_object_terms( $park_copy, $ev, array( 'fields' => 'ids' ) ) );
evft_ok( 'same-named organizer category used as it is', array( (int) $own['term_id'] ) === array_map( 'intval', wp_get_object_terms( $org_copy, $eo, array( 'fields' => 'ids' ) ) ) && 1 === count( get_terms( array( 'taxonomy' => $eo, 'hide_empty' => false ) ) ) );
evft_ok( "The Events Calendar's terms unchanged", evfm_tec_checksum() === $before && array( (int) $theatre['term_id'] ) === wp_get_object_terms( $hall, $vtax, array( 'fields' => 'ids' ) ) );

// Second run: nothing new.
Migration::return_now();
$again = evfm_migrate();
evft_ok( 'second run: same copies, no new categories', 'done' === $again['status'] && 2 === count( get_terms( array( 'taxonomy' => $ev, 'hide_empty' => false ) ) ) && Map::new_id( 'venue', $hall ) === $hall_copy );

// Rollback: copied categories no longer used are deleted; the own one stays.
Migration::return_now();
$r = Engine::rollback();
evft_ok( 'rollback done', ! is_wp_error( $r ), is_wp_error( $r ) ? $r->get_error_message() : '' );
evft_ok( 'rollback: copied venue categories deleted, own organizer category kept', 0 === count( get_terms( array( 'taxonomy' => $ev, 'hide_empty' => false ) ) ) && get_term( (int) $own['term_id'], $eo ) instanceof WP_Term );

// Clean up.
foreach ( array( $ev, $eo ) as $tax ) {
	foreach ( get_terms( array( 'taxonomy' => $tax, 'hide_empty' => false, 'fields' => 'ids' ) ) as $id ) {
		wp_delete_term( $id, $tax );
	}
}
wp_delete_object_term_relationships( $hall, $vtax );
wp_delete_object_term_relationships( $org, $otax );
foreach ( array( array( $theatre, $vtax ), array( $indoor, $vtax ), array( $partner, $otax ) ) as $x ) {
	wp_delete_term( (int) $x[0]['term_id'], $x[1] );
}
unregister_taxonomy( $vtax );
unregister_taxonomy( $otax );
evfm_reset();
evft_done( 'venue and organizer categories migration' );
