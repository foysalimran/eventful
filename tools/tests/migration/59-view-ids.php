<?php
/**
 * BUG-021: a view saved before the move that picks events by ID ("Specific
 * events"), or filters by category, venue or organizer IDs, holds The Events
 * Calendar's IDs. After the switch the copies have new IDs and such a view
 * showed "No events found" (found on the owner's site: /specific-events/,
 * /events-from-taxonomies/, /events-ticker-carousel/).
 *
 * Standalone\Frontend\View_Ids translates the view's query (eventful_query_args
 * and eventful_pro_query_args): pre-move IDs become their copies, Eventful's own
 * IDs and unknown IDs stay as they are, nothing changes in TEC mode, and the
 * view settings themselves are not written.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Frontend\View_Ids;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

evfm_reset();
$s = evfm_migrate();
evft_ok( 'migration finished and switched', ! is_wp_error( $s ) && 'done' === $s['status'] && Mode::standalone_owns_data(), is_wp_error( $s ) ? $s->get_error_message() : (string) Mode::provider() );

$pair = static function ( $kind ) {
	$rows = Map::rows( $kind, 50 );
	foreach ( $rows as $r ) {
		$new = Map::new_id( $kind, (int) $r['old_id'] );
		if ( $new ) {
			return array( (int) $r['old_id'], $new );
		}
	}
	return array( 0, 0 );
};
list( $ev_old, $ev_new )   = $pair( 'event' );
list( $cat_old, $cat_new ) = $pair( 'category' );
list( $v_old, $v_new )     = $pair( 'venue' );
list( $o_old, $o_new )     = $pair( 'organizer' );
evft_ok( 'fixture has copied events, categories, venues and organizers', $ev_old && $cat_old && $v_old && $o_old, wp_json_encode( array( $ev_old, $cat_old, $v_old, $o_old ) ) );

$args = array(
	'post_type'    => Ids::eventful( 'EVENT' ),
	'post__in'     => array( (string) $ev_old, (string) $ev_new, '999999' ),
	'post__not_in' => array( $ev_old ),
	'tax_query'    => array(
		'relation' => 'AND',
		array( 'taxonomy' => Ids::eventful( 'CATEGORY' ), 'field' => 'term_id', 'terms' => array( (string) $cat_old ) ),
		array( 'taxonomy' => Ids::eventful( 'CATEGORY' ), 'field' => 'term_id', 'terms' => (string) $cat_old ),
		array( 'taxonomy' => Ids::eventful( 'CATEGORY' ), 'field' => 'slug', 'terms' => array( (string) $cat_old ) ),
	),
	'meta_query'   => array(
		array( 'key' => Ids::META_VENUE_ID(), 'value' => array( (string) $v_old ), 'compare' => 'IN' ),
		array(
			'relation' => 'OR',
			array( 'key' => Ids::META_ORGANIZER_ID(), 'value' => array( $o_old, $o_new ), 'compare' => 'IN' ),
		),
	),
);

foreach ( array( 'eventful_query_args', 'eventful_pro_query_args' ) as $hook ) {
	$out = apply_filters( $hook, $args, array(), 0, '', false );
	evft_ok( "$hook: picked events: the pre-move ID becomes the copy, Eventful's own and unknown IDs stay", array( $ev_new, $ev_new, 999999 ) === $out['post__in'], wp_json_encode( $out['post__in'] ) );
	evft_ok( "$hook: excluded events are translated too", array( $ev_new ) === $out['post__not_in'] );
	evft_ok( "$hook: category term IDs (array and single) become the copies", array( $cat_new ) === $out['tax_query'][0]['terms'] && $cat_new === $out['tax_query'][1]['terms'] && 'AND' === $out['tax_query']['relation'] );
	evft_ok( "$hook: a slug clause is left alone", array( (string) $cat_old ) === $out['tax_query'][2]['terms'] );
	evft_ok( "$hook: venue and organizer IDs (nested too) become the copies", array( $v_new ) === $out['meta_query'][0]['value'] && array( $o_new, $o_new ) === $out['meta_query'][1][0]['value'] );
}

// A real query with the old ID finds the copy.
$q = new WP_Query( apply_filters( 'eventful_query_args', array( 'post_type' => Ids::eventful( 'EVENT' ), 'post_status' => 'any', 'post__in' => array( $ev_old ), 'fields' => 'ids' ) ) );
evft_ok( 'WP_Query with the pre-move ID returns the copy', array( $ev_new ) === array_map( 'intval', $q->posts ), wp_json_encode( $q->posts ) );

// TEC mode: nothing is translated.
$st             = Mode::state();
$st['provider'] = Mode::TEC;
update_option( Mode::OPTION, $st );
wp_cache_flush();
evft_ok( 'TEC mode: the query is left as it is', $args === View_Ids::translate( $args ) );

// Negative control: an ID that was never copied isn't changed.
evft_ok( 'negative control: an unknown ID is left as it is', 999999 === View_Ids::event_id( 999999 ) && 'abc' === View_Ids::event_id( 'abc' ) );

evfm_reset();
evft_done( 'migration/59-view-ids (' . getenv( 'EVF_FIXTURE' ) . ')' );
