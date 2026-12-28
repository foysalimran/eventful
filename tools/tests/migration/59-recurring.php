<?php
/**
 * D-72: The Events Calendar Pro's recurring events in the migration.
 *
 * The data is made the way The Events Calendar Pro stores it (shapes taken
 * from a site with Pro 7.8 active): the series' post with `_EventRecurrence`,
 * and either one custom-table row per date (ct1 fixture) or child event posts
 * (legacy fixture, older Pro). It is removed at the end, so The Events
 * Calendar's data is as before.
 *
 * Both editions (Free since D-88): every date is
 * copied as an event of its series, with rules (exact, or fixed dates when
 * Eventful's rules would make other dates), old dated addresses redirect, a
 * re-run and the daily run change nothing, a rollback removes every date.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;
use ThemeAtelier\EventfulCore\Standalone\Migration\Occurrences;
use ThemeAtelier\EventfulCore\Standalone\Migration\Preflight;
use ThemeAtelier\EventfulCore\Standalone\Migration\Redirects;
use ThemeAtelier\EventfulCore\Standalone\Recurrence;
use ThemeAtelier\EventfulCore\Standalone\Settings;

global $wpdb;
$fx     = evfm_fx();
$pro    = 'pro' === getenv( 'EVF_EDITION' );
$ct1    = 'ct1' === getenv( 'EVF_FIXTURE' );
$label  = ( $pro ? 'pro' : 'free' ) . ', ' . getenv( 'EVF_FIXTURE' );
evfm_reset();
$start  = evfm_tec_checksum();
// The Events Calendar's own options before the test makes its data (its
// save hooks note the last save); put back at the end.
$opts0  = $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE 'tribe%' OR option_name LIKE 'tec\\_%'", ARRAY_A );
$occ_t  = $wpdb->prefix . 'tec_occurrences';
$ev_t   = $wpdb->prefix . 'tec_events';
$made   = array( 'posts' => array(), 'events' => array() );

// A series as The Events Calendar Pro stores it.
$series = static function ( $slug, $title, array $dates, array $rule ) use ( $wpdb, $ct1, $occ_t, $ev_t, $fx, &$made ) {
	$tz   = 'UTC';
	$meta = static function ( $id, $s, $e ) use ( $tz, $fx ) {
		update_post_meta( $id, '_EventStartDate', $s );
		update_post_meta( $id, '_EventEndDate', $e );
		update_post_meta( $id, '_EventStartDateUTC', $s );
		update_post_meta( $id, '_EventEndDateUTC', $e );
		update_post_meta( $id, '_EventDuration', strtotime( $e ) - strtotime( $s ) );
		update_post_meta( $id, '_EventTimezone', $tz );
		update_post_meta( $id, '_EventVenueID', (int) $fx['venues']['hall'] );
	};
	$id = wp_insert_post( array( 'post_type' => 'tribe_events', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => $slug, 'post_content' => 'Body of ' . $title ) );
	$made['posts'][] = $id;
	$meta( $id, $dates[0][0], $dates[0][1] );
	update_post_meta( $id, '_EventRecurrence', $rule );
	wp_set_object_terms( $id, array( (int) $fx['cats']['bebop'] ), 'tribe_events_cat' );
	if ( $ct1 ) {
		$wpdb->insert( $ev_t, array( 'post_id' => $id, 'start_date' => $dates[0][0], 'end_date' => $dates[0][1], 'timezone' => $tz, 'start_date_utc' => $dates[0][0], 'end_date_utc' => $dates[0][1], 'duration' => strtotime( $dates[0][1] ) - strtotime( $dates[0][0] ), 'hash' => md5( $slug ) ) );
		$event_id = (int) $wpdb->insert_id;
		$made['events'][] = $event_id;
		foreach ( $dates as $d ) {
			$wpdb->insert( $occ_t, array( 'event_id' => $event_id, 'post_id' => $id, 'start_date' => $d[0], 'start_date_utc' => $d[0], 'end_date' => $d[1], 'end_date_utc' => $d[1], 'duration' => strtotime( $d[1] ) - strtotime( $d[0] ), 'hash' => md5( $slug . $d[0] ) ) );
		}
	} else {
		// Older Pro: each other date is a child event post (same slug).
		foreach ( array_slice( $dates, 1 ) as $d ) {
			$c = wp_insert_post( array( 'post_type' => 'tribe_events', 'post_status' => 'publish', 'post_title' => $title, 'post_name' => $slug . '-' . substr( $d[0], 0, 10 ), 'post_content' => 'Body of ' . $title, 'post_parent' => $id ) );
			$made['posts'][] = $c;
			$meta( $c, $d[0], $d[1] );
			wp_set_object_terms( $c, array( (int) $fx['cats']['bebop'] ), 'tribe_events_cat' );
		}
	}
	return $id;
};

// Every other Monday and Wednesday, 5 events (Eventful's rules make the same dates).
$weekly_dates = array( array( '2031-01-06 10:00:00', '2031-01-06 12:00:00' ), array( '2031-01-08 10:00:00', '2031-01-08 12:00:00' ), array( '2031-01-20 10:00:00', '2031-01-20 12:00:00' ), array( '2031-01-22 10:00:00', '2031-01-22 12:00:00' ), array( '2031-02-03 10:00:00', '2031-02-03 12:00:00' ) );
$weekly       = $series( 'evfm-weekly', 'EVFM Weekly', $weekly_dates, array( 'rules' => array( array( 'type' => 'Custom', 'end-type' => 'After', 'end-count' => 5, 'custom' => array( 'type' => 'Weekly', 'interval' => 2, 'week' => array( 'day' => array( 1, 3 ) ), 'same-time' => 'yes' ), 'EventStartDate' => '2031-01-06 10:00:00', 'EventEndDate' => '2031-01-06 12:00:00' ) ), 'exclusions' => array(), 'description' => null ) );
// Yearly in March and September, the rule asks for "day 2" but Pro made the 11th (as it does): fixed dates.
$yearly_dates = array( array( '2031-03-11 09:00:00', '2031-03-11 10:00:00' ), array( '2031-09-11 09:00:00', '2031-09-11 10:00:00' ), array( '2032-03-11 09:00:00', '2032-03-11 10:00:00' ) );
$yearly       = $series( 'evfm-yearly', 'EVFM Yearly', $yearly_dates, array( 'rules' => array( array( 'type' => 'Custom', 'end-type' => 'After', 'end-count' => 3, 'custom' => array( 'type' => 'Yearly', 'interval' => 1, 'year' => array( 'month' => array( 3, 9 ), 'filter' => 1, 'number' => 2, 'day' => 1 ), 'same-time' => 'yes' ) ) ), 'exclusions' => array() ) );
// The Events Calendar Pro's "create recurring events N months ahead".
update_option( 'tribe_events_calendar_options', array_merge( (array) get_option( 'tribe_events_calendar_options', array() ), array( 'recurrenceMaxMonthsAfter' => 36 ) ) );
wp_cache_flush();
$before = evfm_tec_checksum();
$parts0 = evfm_tec_parts();

$codes = wp_list_pluck( Preflight::run()['blockers'], 0 );
$pre  = Preflight::run();
$info = wp_list_filter( $pre['warnings'], array( 0 => 'recurring-info' ) );
evft_ok( 'no recurring blocker; a note with the dates to copy', ! in_array( 'recurring', $codes, true ) && $info && false !== strpos( (string) reset( $info )[1], '2 recurring events' ) && false !== strpos( (string) reset( $info )[1], '(6 more dates' ), wp_json_encode( array( $codes, $info ) ) );

evft_ok( 'the note says which rules need Eventful Pro (Free only)', $pro === ( false === strpos( (string) reset( $info )[1], 'need Eventful Pro' ) ) );

$s = evfm_migrate();
$checks = is_array( $s ) && isset( $s['verify']['checks'] ) ? wp_list_pluck( $s['verify']['checks'], 'ok', 'id' ) : array();
evft_ok( 'migration done and verified, dates counted', is_array( $s ) && 'done' === $s['status'] && ! empty( $checks['count_occurrence'] ) && 6 === (int) $s['counts']['occurrence']['created'] + (int) $s['counts']['occurrence']['updated'], wp_json_encode( is_array( $s ) ? array( $s['status'], $s['counts'], $s['verify'] ) : $s ) );
evft_ok( 'setting: recurrence window from The Events Calendar Pro', 36 === (int) Settings::get( 'recurrence_months_after' ) );

$dates_of = static function ( $root ) {
	$out = array( array( get_post_meta( $root, '_eventful_start_date', true ), get_post_meta( $root, '_eventful_end_date', true ) ) );
	foreach ( Recurrence::occurrences( $root ) as $o ) {
		$out[] = array( get_post_meta( $o, '_eventful_start_date', true ), get_post_meta( $o, '_eventful_end_date', true ) );
	}
	return $out;
};
$w = Map::new_id( 'event', $weekly );
$y = Map::new_id( 'event', $yearly );
evft_ok( 'weekly: every date, exactly', $dates_of( $w ) === $weekly_dates, wp_json_encode( $dates_of( $w ) ) );
evft_ok( 'weekly: rules that make these dates (not fixed)', ! Recurrence::fixed( $w ) && array( 1, 3 ) === Recurrence::rules( $w )['rules'][0]['days'] && 2 === (int) Recurrence::rules( $w )['rules'][0]['interval'] && 'after' === Recurrence::rules( $w )['rules'][0]['end']['type'], wp_json_encode( Recurrence::rules( $w ) ) );
$o2 = Recurrence::occurrences( $w )[0];
$p2 = get_post( $o2 );
evft_ok( 'a date: in the series, its content, venue and category, its own slug', $w === (int) get_post_meta( $o2, Recurrence::META_OF, true ) && $w === (int) $p2->post_parent && 'Body of EVFM Weekly' === $p2->post_content && 'publish' === $p2->post_status && (int) get_post_meta( $w, Ids::eventful( 'META_VENUE_ID' ), true ) > 0 && (int) get_post_meta( $w, Ids::eventful( 'META_VENUE_ID' ), true ) === (int) get_post_meta( $o2, Ids::eventful( 'META_VENUE_ID' ), true ) && wp_get_object_terms( $w, Ids::eventful( 'CATEGORY' ), array( 'fields' => 'ids' ) ) === wp_get_object_terms( $o2, Ids::eventful( 'CATEGORY' ), array( 'fields' => 'ids' ) ) && ( $ct1 ? 'evfm-weekly-2031-01-08' === $p2->post_name : '' !== $p2->post_name ), wp_json_encode( array( $p2->post_name, $p2->post_parent ) ) );
evft_ok( 'yearly: every date as copied, fixed', $dates_of( $y ) === $yearly_dates && Recurrence::fixed( $y ), wp_json_encode( $dates_of( $y ) ) );
evft_ok( 'report: one series keeps fixed dates; no recurrence meta listed as not copied', 1 === (int) $s['report']['recurrence_fixed']['events'] && ! isset( $s['report']['unmapped_meta']['_EventRecurrence'] ), wp_json_encode( $s['report'] ) );

// Old addresses of a date.
$t = Redirects::target( array( 'eventful_request' => 'event/evfm-weekly/2031-01-08' ), true );
evft_ok( 'redirect: /event/{slug}/{date}/ to that date', get_permalink( $o2 ) === $t, (string) $t );
evft_ok( 'redirect: the first date to the first event', get_permalink( $w ) === Redirects::target( array( 'eventful_request' => 'event/evfm-weekly/2031-01-06' ), true ) );
evft_ok( 'redirect: a dated address of something else is left alone', null === Redirects::target( array( 'eventful_request' => 'blog/not-an-event/2031-01-08' ), true ) );
if ( $ct1 ) {
	$oid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT occurrence_id FROM {$occ_t} WHERE post_id = %d ORDER BY start_date LIMIT 1, 1", $weekly ) );
	evft_ok( 'redirect: The Events Calendar Pro\'s ?p= ID of a date', get_permalink( $o2 ) === Redirects::target( array( 'p' => (string) ( Occurrences::BASE_DEFAULT + $oid ) ), true ) );
}

// Again: nothing changes; the daily run neither.
$n = evfm_eventful_posts();
$r = Occurrences::copy_series( $weekly, 'again' );
\ThemeAtelier\EventfulCore\Standalone\Recurring\Recurring::extend();
evft_ok( 're-sync and daily run change nothing', $n === evfm_eventful_posts() && 0 === $r['created'] + $r['deleted'] && $dates_of( $w ) === $weekly_dates && $dates_of( $y ) === $yearly_dates, wp_json_encode( $r ) );
if ( $ct1 ) {
	// A date gone from the source: the re-sync deletes its copy.
	$last = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$occ_t} WHERE post_id = %d ORDER BY start_date DESC LIMIT 1", $weekly ), ARRAY_A );
	$wpdb->delete( $occ_t, array( 'occurrence_id' => $last['occurrence_id'] ) );
	$r = Occurrences::copy_series( $weekly, 'again' );
	$wpdb->insert( $occ_t, $last );
	evft_ok( 're-sync: a date gone from the source is deleted', 1 === $r['deleted'] && 4 === count( $dates_of( $w ) ), wp_json_encode( $r ) );
	Occurrences::copy_series( $weekly, 'again' );
	evft_ok( 're-sync: and made again when it is back', $dates_of( $w ) === $weekly_dates );
}

// Fixed dates follow the first event's new time (each keeps its day).
Event_Writer::save( $y, array( 'start' => '2031-03-11 13:30:00', 'end' => '2031-03-11 15:00:00', 'all_day' => false, 'timezone' => 'UTC' ) );
\ThemeAtelier\EventfulCore\Standalone\Recurring\Series_Sync::update_all( $y );
evft_ok( 'fixed: a new time moves every date, days kept', array( array( '2031-03-11 13:30:00', '2031-03-11 15:00:00' ), array( '2031-09-11 13:30:00', '2031-09-11 15:00:00' ), array( '2032-03-11 13:30:00', '2032-03-11 15:00:00' ) ) === $dates_of( $y ), wp_json_encode( $dates_of( $y ) ) );
// Changed rules: dates made from the rules from then on.
$set = Recurrence::rules( $y );
$set['rules'][0]['on'] = array( 'mode' => 'same' );
\ThemeAtelier\EventfulCore\Standalone\Recurring\Recurring::apply( $y, array( 'recurrence' => $set ) );
if ( ! $pro ) {
	// A yearly rule is Eventful Pro's to change: nothing changes. A simple rule can replace it.
	evft_ok( 'Free: a changed yearly rule is not saved, the dates stay', Recurrence::fixed( $y ) && 3 === count( $dates_of( $y ) ) && '2031-09-11 13:30:00' === $dates_of( $y )[1][0] && 'same' !== Recurrence::rules( $y )['rules'][0]['on']['mode'], wp_json_encode( Recurrence::rules( $y ) ) );
	\ThemeAtelier\EventfulCore\Standalone\Recurring\Recurring::apply( $y, array( 'recurrence' => array( 'rules' => array( array( 'type' => 'monthly', 'interval' => 6, 'end' => array( 'type' => 'after', 'count' => 3 ) ) ) ) ) );
}
evft_ok( 'fixed: changing the rules makes the dates from them', ! Recurrence::fixed( $y ) && 3 === count( $dates_of( $y ) ) && '2031-09-11 13:30:00' === $dates_of( $y )[1][0], wp_json_encode( $dates_of( $y ) ) );

// Rollback: every date's copy is deleted.
$r = Engine::rollback();
$left = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_title IN ('EVFM Weekly', 'EVFM Yearly')", Ids::eventful( 'EVENT' ) ) );
evft_ok( "migration and rollback leave The Events Calendar's data as it was", evfm_tec_checksum() === $before, wp_json_encode( array_keys( array_diff_assoc( evfm_tec_parts(), $parts0 ) ) ) );
evft_ok( 'rollback removes every date', is_array( $r ) && 'rolled_back' === $r['status'] && 0 === $left && ! Map::get( Occurrences::KIND, 1 ) && 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Map::table() . ' WHERE kind = %s', Occurrences::KIND ) ), wp_json_encode( is_array( $r ) ? $r['counts'] : $r ) );

// The Events Calendar's data as before.
foreach ( array_reverse( $made['posts'] ) as $id ) {
	wp_delete_post( $id, true );
}
foreach ( $made['events'] as $e ) {
	$wpdb->delete( $occ_t, array( 'event_id' => $e ) );
	$wpdb->delete( $ev_t, array( 'event_id' => $e ) );
}
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'tribe%' OR option_name LIKE 'tec\\_%'" );
foreach ( $opts0 as $o ) {
	$wpdb->insert( $wpdb->options, $o );
}
evfm_reset();
wp_cache_flush();
evft_ok( 'test data removed: as at the start', evfm_tec_checksum() === $start );
evft_done( "recurring events in the migration ({$label})" );
