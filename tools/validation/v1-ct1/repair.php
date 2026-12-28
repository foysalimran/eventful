<?php
/**
 * Candidate repairs (TEC active). EVF_REPAIR = a | b | c | c2.
 *  a  — public API re-save: tribe_update_event() with the event's current values.
 *  b  — meta nudge: delete + re-add _EventStartDate (same value) → TEC's meta watcher.
 *  c  — ORM: tribe_events()->where('id', $id)->save() with no changes.
 *  c2 — ORM: re-set start/end/timezone to current values, then save().
 *  b2 — like b, but skip events whose occurrence row already matches post meta,
 *       and restore TEC's `_tribe_modified_fields` bookkeeping afterwards.
 * Targets: events with _EventOrigin = eventful, plus events modified after the
 * provider switch (here: c1). Trashed/deleted events are not touched.
 */
require __DIR__ . '/lib.php';
evflab_guard();
global $wpdb;
$switch  = get_option( 'evflab_switch_time' );
$targets = $wpdb->get_col( $wpdb->prepare(
	"SELECT DISTINCT p.ID FROM {$wpdb->posts} p
	 LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_EventOrigin' AND m.meta_value = 'eventful'
	 WHERE p.post_type = 'tribe_events' AND p.post_status NOT IN ('trash','auto-draft')
	   AND ( m.meta_id IS NOT NULL OR p.post_modified_gmt >= %s )", $switch ) );
$method = getenv( 'EVF_REPAIR' );
foreach ( $targets as $id ) {
	$id    = (int) $id;
	$start = get_post_meta( $id, '_EventStartDate', true );
	$end   = get_post_meta( $id, '_EventEndDate', true );
	$tz    = get_post_meta( $id, '_EventTimezone', true ) ?: 'America/Chicago';
	$all   = tribe_is_truthy( get_post_meta( $id, '_EventAllDay', true ) );
	switch ( $method ) {
		case 'a':
			tribe_update_event( $id, array(
				'EventStartDate'   => substr( $start, 0, 10 ),
				'EventEndDate'     => substr( $end, 0, 10 ),
				'EventStartHour'   => substr( $start, 11, 2 ),
				'EventStartMinute' => substr( $start, 14, 2 ),
				'EventEndHour'     => substr( $end, 11, 2 ),
				'EventEndMinute'   => substr( $end, 14, 2 ),
				'EventAllDay'      => $all,
				'EventTimezone'    => $tz,
			) );
			break;
		case 'b':
			delete_post_meta( $id, '_EventStartDate' );
			add_post_meta( $id, '_EventStartDate', $start );
			break;
		case 'b2':
			$occ = $wpdb->get_row( $wpdb->prepare( "SELECT start_date, end_date FROM {$wpdb->prefix}tec_occurrences WHERE post_id = %d", $id ), ARRAY_A );
			if ( $occ && $occ['start_date'] === $start && $occ['end_date'] === $end ) {
				break; // Already in sync: nothing to do.
			}
			$had_fields = metadata_exists( 'post', $id, '_tribe_modified_fields' );
			$fields     = get_post_meta( $id, '_tribe_modified_fields', true );
			delete_post_meta( $id, '_EventStartDate' );
			add_post_meta( $id, '_EventStartDate', $start );
			if ( $had_fields ) {
				update_post_meta( $id, '_tribe_modified_fields', $fields );
			} else {
				delete_post_meta( $id, '_tribe_modified_fields' );
			}
			break;
		case 'c':
			tribe_events()->where( 'id', $id )->save();
			break;
		case 'c2':
			tribe_events()->where( 'id', $id )->set( 'start_date', $start )->set( 'end_date', $end )->set( 'timezone', $tz )->save();
			break;
	}
}
WP_CLI::success( "Repair {$method} applied to " . count( $targets ) . ' events: ' . implode( ',', $targets ) );
