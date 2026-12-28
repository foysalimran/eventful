<?php
/**
 * TEC Pro parity, step 5.1 (D-71): recurring events in Standalone mode.
 * In both editions since D-88 (core Standalone\Recurring): rules (sanitize, dates, words), the dates as event posts made
 * from the event form, "this / this and following / all events", trash,
 * restore and delete, the settings window, the preview route, the Events list
 * badge and the event page. Free saves one daily, weekly or monthly rule; a
 * series with other rules keeps them, and its dates stay up to date.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Recurrence;
use ThemeAtelier\EventfulCore\Standalone\Records;
use ThemeAtelier\EventfulCore\Standalone\Recurring\Recurring;
use ThemeAtelier\EventfulCore\Standalone\Recurring\Rules;
use ThemeAtelier\EventfulCore\Standalone\Recurring\Series_Sync;
use ThemeAtelier\EventfulCore\Standalone\Settings;

$pro = 'pro' === getenv( 'EVF_EDITION' );
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
$orig = get_option( Settings::OPTION, false );

$post = static function ( $path, array $body ) {
	$req = new WP_REST_Request( 'POST', '/eventful/v1' . $path );
	$req->set_header( 'content-type', 'application/json' );
	$req->set_body( wp_json_encode( $body ) );
	return rest_do_request( $req );
};
$details = static function ( $date, $more = array() ) {
	return array_merge( array( 'start_date' => $date, 'start_time' => '10:00', 'end_date' => $date, 'end_time' => '12:00', 'all_day' => false ), $more );
};
$cat  = wp_insert_term( 'Recurring Test', Ids::eventful( 'CATEGORY' ), array( 'slug' => 'evft-recurring' ) );
$cid  = (int) $cat['term_id'];
$made = array();

// Rules: pure functions.
$s = Rules::sanitize( array( 'rules' => array( array( 'type' => 'weekly', 'interval' => '200', 'days' => array( 9, 2, '4', 2 ) ), array( 'type' => 'nope' ), array( 'type' => 'monthly', 'on' => array( 'mode' => 'weekday', 'nth' => -1, 'weekday' => 5 ), 'end' => array( 'type' => 'on', 'date' => '2030-02-30' ) ) ), 'exclusions' => array( array( 'type' => 'date', 'date' => '2030-01-15', 'time' => array( 'same' => false ) ) ) ) );
evft_ok( 'sanitize: interval capped, days cleaned, unknown types and bad dates dropped, exclusions have no time', 99 === $s['rules'][0]['interval'] && array( 2, 4 ) === $s['rules'][0]['days'] && 2 === count( $s['rules'] ) && 'never' === $s['rules'][1]['end']['type'] && ! isset( $s['exclusions'][0]['time'] ), wp_json_encode( $s ) );
evft_ok( 'sanitize: no rules → no exclusions', array( 'rules' => array(), 'exclusions' => array() ) === Rules::sanitize( array( 'exclusions' => array( array( 'type' => 'date', 'date' => '2030-01-01' ) ) ) ) );
$d = Rules::dates( Rules::sanitize( array( 'rules' => array( array( 'type' => 'weekly', 'days' => array( 2, 4 ), 'interval' => 2, 'end' => array( 'type' => 'after', 'count' => 5 ) ) ) ) ), '2030-01-01 10:00:00', '2030-01-01 12:00:00', '2031-12-31' );
evft_ok( 'dates: every 2 weeks Tue/Thu, 5 times with the first', array( '2030-01-03 10:00:00', '2030-01-15 10:00:00', '2030-01-17 10:00:00', '2030-01-29 10:00:00' ) === array_column( $d, 0 ) && '2030-01-03 12:00:00' === $d[0][1], wp_json_encode( $d ) );
$d = Rules::dates( Rules::sanitize( array( 'rules' => array( array( 'type' => 'monthly', 'on' => array( 'mode' => 'day', 'day' => 31 ) ) ) ) ), '2030-01-31 09:00:00', '2030-01-31 10:00:00', '2030-08-31' );
evft_ok( 'dates: monthly on the 31st skips short months', array( '2030-03-31', '2030-05-31', '2030-07-31', '2030-08-31' ) === array_map( static function ( $x ) {
	return substr( $x[0], 0, 10 );
}, $d ) );
$d = Rules::dates( Rules::sanitize( array( 'rules' => array( array( 'type' => 'monthly', 'on' => array( 'mode' => 'weekday', 'nth' => -1, 'weekday' => 5 ) ) ) ) ), '2030-01-25 18:00:00', '2030-01-25 20:00:00', '2030-04-30' );
evft_ok( 'dates: last Friday of the month', array( '2030-02-22', '2030-03-29', '2030-04-26' ) === array_map( static function ( $x ) {
	return substr( $x[0], 0, 10 );
}, $d ) );
$d = Rules::dates( Rules::sanitize( array( 'rules' => array( array( 'type' => 'yearly', 'months' => array( 3, 9 ), 'on' => array( 'mode' => 'weekday', 'nth' => 2, 'weekday' => 1 ) ) ) ) ), '2030-03-11 09:00:00', '2030-03-11 10:00:00', '2031-12-31' );
evft_ok( 'dates: yearly, March and September, second Monday', array( '2030-09-09', '2031-03-10', '2031-09-08' ) === array_map( static function ( $x ) {
	return substr( $x[0], 0, 10 );
}, $d ) );
$d = Rules::dates( Rules::sanitize( array( 'rules' => array( array( 'type' => 'daily', 'end' => array( 'type' => 'on', 'date' => '2030-01-05' ), 'time' => array( 'same' => false, 'start' => '19:00', 'end' => '01:00', 'end_day' => 1 ) ), array( 'type' => 'date', 'date' => '2030-02-01' ) ), 'exclusions' => array( array( 'type' => 'date', 'date' => '2030-01-03' ) ) ) ), '2030-01-01 10:00:00', '2030-01-01 11:00:00', '2030-12-31' );
evft_ok( 'dates: own time past midnight, an extra date, an exclusion; the first day not repeated', array( '2030-01-02 19:00:00', '2030-01-04 19:00:00', '2030-01-05 19:00:00', '2030-02-01 10:00:00' ) === array_column( $d, 0 ) && '2030-01-03 01:00:00' === $d[0][1], wp_json_encode( $d ) );
evft_ok( 'dates: a daily rule stops at the window and the cap', 99 === count( Rules::dates( Rules::sanitize( array( 'rules' => array( array( 'type' => 'daily' ) ) ) ), '2030-01-01 10:00:00', '2030-01-01 11:00:00', '2099-01-01', 100 ) ) );
$d = Rules::dates( Rules::sanitize( array( 'rules' => array( array( 'type' => 'weekly', 'days' => array( 3 ), 'end' => array( 'type' => 'after', 'count' => 3 ) ) ) ) ), '2030-01-07 10:00:00', '2030-01-07 11:00:00', '2031-12-31' );
evft_ok( 'dates: "after 3" counts the first event even off the pattern (Monday, then 2 Wednesdays)', array( '2030-01-09', '2030-01-16' ) === array_map( static function ( $x ) {
	return substr( $x[0], 0, 10 );
}, $d ) );
evft_ok( 'words', 'Every 2 weeks on Tuesday and Thursday, 5 times' === Rules::describe( Rules::sanitize( array( 'rules' => array( array( 'type' => 'weekly', 'days' => array( 2, 4 ), 'interval' => 2, 'end' => array( 'type' => 'after', 'count' => 5 ) ) ) ) )['rules'][0], '2030-01-01 10:00:00' ) );

// A weekly event made in the event form (the REST route).
$rules = array( 'rules' => array( array( 'type' => 'weekly', 'end' => array( 'type' => 'after', 'count' => 4 ) ) ) );
$res   = $post( '/admin/events', array( 'title' => 'Weekly Talk', 'status' => 'publish', 'categories' => array( $cid ), 'details' => $details( '2030-01-07', array( 'recurrence' => $rules, 'cost' => '10' ) ) ) );
$root  = (int) $res->get_data()['id'];
$made[] = $root;
$occs  = Recurrence::occurrences( $root );
$starts = array_map( static function ( $o ) {
	return get_post_meta( $o, Ids::eventful( 'META_START' ), true );
}, $occs );
evft_ok( 'form: the first event and 3 more weekly dates', Recurrence::is_root( $root ) && array( '2030-01-14 10:00:00', '2030-01-21 10:00:00', '2030-01-28 10:00:00' ) === $starts, wp_json_encode( $starts ) );
$o1 = $occs[0];
evft_ok( 'dates copy the content: title, cost, category, status, parent, slug', 'Weekly Talk' === get_the_title( $o1 ) && '10' === get_post_meta( $o1, Ids::eventful( 'META_COST' ), true ) && array( $cid ) === wp_get_object_terms( $o1, Ids::eventful( 'CATEGORY' ), array( 'fields' => 'ids' ) ) && 'publish' === get_post_status( $o1 ) && $root === (int) get_post_field( 'post_parent', $o1 ) && 0 === strpos( get_post_field( 'post_name', $o1 ), get_post_field( 'post_name', $root ) . '-2030-01-14' ) );
evft_ok( 'dates have UTC times and the end', '' !== get_post_meta( $o1, Ids::eventful( 'META_START_UTC' ), true ) && '2030-01-14 12:00:00' === get_post_meta( $o1, Ids::eventful( 'META_END' ), true ) );
$det = Records::event_details( $o1 );
evft_ok( 'details of a date: the series rules and info', 'weekly' === $det['recurrence']->rules[0]['type'] && $det['recurrence_info']->is_occurrence && $root === $det['recurrence_info']->root && 4 === $det['recurrence_info']->count );
$row = ( new ReflectionMethod( 'ThemeAtelier\EventfulCore\Standalone\Admin\Rest\Records_Rest', 'event_row' ) );
$row->setAccessible( true );
evft_ok( 'Events list: "Recurring" badge', array( array( 'recurring', 'Recurring' ) ) === $row->invoke( null, get_post( $o1 ) )['badges'] );

// Edit the first event: all dates follow (title, time, rules).
$res = $post( "/admin/events/{$root}", array( 'title' => 'Weekly Talk Renamed', 'details' => $details( '2030-01-07', array( 'start_time' => '11:00', 'end_time' => '13:00', 'recurrence' => array( 'rules' => array( array( 'type' => 'weekly', 'end' => array( 'type' => 'after', 'count' => 3 ) ) ) ) ) ) ) );
$occs = Recurrence::occurrences( $root );
evft_ok( 'first event saved: renamed, new time on every date, one date fewer (same posts kept)', 2 === count( $occs ) && $o1 === $occs[0] && 'Weekly Talk Renamed' === get_the_title( $occs[1] ) && '2030-01-21 11:00:00' === get_post_meta( $occs[1], Ids::eventful( 'META_START' ), true ) && ! get_post( $starts && isset( $occs[2] ) ? $occs[2] : 0 ) );

// "This event" on a date: it leaves the series and its day is excluded.
$o2  = $occs[1];
$res = $post( "/admin/events/{$o1}", array( 'title' => 'Special Edition', 'details' => array( 'recurrence_scope' => 'this' ) ) );
evft_ok( '"this event": the date is a single event with its own title', ! Recurrence::is_occurrence( $o1 ) && 0 === (int) get_post_field( 'post_parent', $o1 ) && 'Special Edition' === get_the_title( $o1 ) && 'Weekly Talk Renamed' === get_the_title( $root ) );
evft_ok( '"this event": its day is excluded, the series keeps its other date', array( array( 'type' => 'date', 'date' => '2030-01-14' ) ) === Recurrence::rules( $root )['exclusions'] && array( $o2 ) === Recurrence::occurrences( $root ) );
$made[] = $o1;
Series_Sync::update_all( $root );
evft_ok( 'a later sync does not make the excluded date again', array( $o2 ) === Recurrence::occurrences( $root ) );

// "All events" from a date.
$res = $post( "/admin/events/{$o2}", array( 'title' => 'Weekly Talk Again', 'details' => array( 'start_date' => '2030-01-21', 'start_time' => '09:30', 'end_date' => '2030-01-21', 'end_time' => '10:30', 'recurrence_scope' => 'all' ) ) );
evft_ok( '"all events" from a date: the first event takes its title and time', 'Weekly Talk Again' === get_the_title( $root ) && '2030-01-07 09:30:00' === get_post_meta( $root, Ids::eventful( 'META_START' ), true ) && '2030-01-21 09:30:00' === get_post_meta( $o2, Ids::eventful( 'META_START' ), true ) && '2030-01-21 10:30:00' === get_post_meta( $o2, Ids::eventful( 'META_END' ), true ) );

// "This and following events": a split.
$res   = $post( '/admin/events', array( 'title' => 'Daily Class', 'status' => 'publish', 'details' => $details( '2030-03-01', array( 'recurrence' => array( 'rules' => array( array( 'type' => 'daily', 'end' => array( 'type' => 'on', 'date' => '2030-03-06' ) ) ) ) ) ) ) );
$daily = (int) $res->get_data()['id'];
$made[] = $daily;
$dd    = Recurrence::occurrences( $daily );
$d4    = $dd[2]; // March 4.
$res   = $post( "/admin/events/{$d4}", array( 'title' => 'Daily Class (new room)', 'details' => array( 'recurrence_scope' => 'upcoming', 'recurrence' => array( 'rules' => array( array( 'type' => 'daily', 'end' => array( 'type' => 'on', 'date' => '2030-03-08' ) ) ) ) ) ) );
$old   = Recurrence::occurrences( $daily );
$new   = Recurrence::occurrences( $d4 );
$made[] = $d4;
evft_ok( '"this and following": the old series ends the day before', '2030-03-03' === Recurrence::rules( $daily )['rules'][0]['end']['date'] && 2 === count( $old ) );
evft_ok( '"this and following": a new series from this date, later dates kept and renamed, extended', Recurrence::is_root( $d4 ) && in_array( $dd[3], $new, true ) && 4 === count( $new ) && 'Daily Class (new room)' === get_the_title( $dd[3] ) && 'Daily Class' === get_the_title( $daily ), wp_json_encode( array( $new, $dd ) ) );

// A split of "after N" keeps the total.
$res   = $post( '/admin/events', array( 'title' => 'Five Mondays', 'status' => 'publish', 'details' => $details( '2030-06-03', array( 'recurrence' => array( 'rules' => array( array( 'type' => 'weekly', 'end' => array( 'type' => 'after', 'count' => 5 ) ) ) ) ) ) ) );
$five  = (int) $res->get_data()['id'];
$made[] = $five;
$fo    = Recurrence::occurrences( $five );
$made[] = $fo[2];
$post( "/admin/events/{$fo[2]}", array( 'details' => array( 'recurrence_scope' => 'upcoming', 'recurrence' => Recurrence::rules( $five ) ) ) );
evft_ok( '"this and following" on "after 5" at the 4th date: 3 + 2 dates, still 5', 2 === count( Recurrence::occurrences( $five ) ) && 1 === count( Recurrence::occurrences( $fo[2] ) ) && 2 === Recurrence::rules( $fo[2] )['rules'][0]['end']['count'] );

// "This event" on the first event: the next date becomes the first.
$res  = $post( "/admin/events/{$daily}", array( 'title' => 'Opening Class', 'details' => array( 'recurrence_scope' => 'this' ) ) );
$next = $old[0];
evft_ok( '"this event" on the first event: the next date leads the series', ! Recurrence::is_root( $daily ) && Recurrence::is_root( $next ) && array( $old[1] ) === Recurrence::occurrences( $next ) && 'Opening Class' === get_the_title( $daily ) );
$made[] = $next;

// "This event" on the first event with another status: only that date.
$days  = static function ( array $ids ) {
	return array_map( static function ( $o ) {
		return substr( (string) get_post_meta( $o, Ids::eventful( 'META_START' ), true ), 0, 10 );
	}, $ids );
};
$weeks = static function ( $title, array $more = array() ) use ( $post, $details, &$made ) {
	$res = $post( '/admin/events', array( 'title' => $title, 'status' => 'publish', 'details' => $details( '2030-09-02', array( 'recurrence' => array( 'rules' => array_merge( array( array( 'type' => 'weekly', 'end' => array( 'type' => 'after', 'count' => 5 ) ) ), $more ) ) ) ) ) );
	$id  = (int) $res->get_data()['id'];
	$ids = array_merge( array( $id ), Recurrence::occurrences( $id ) );
	$made = array_merge( $made, $ids );
	return $ids;
};
foreach ( array( 'draft', 'private' ) as $want ) {
	$w = $weeks( "First to $want" );
	$post( "/admin/events/{$w[0]}", array( 'title' => 'Not this time', 'status' => $want, 'details' => array( 'recurrence_scope' => 'this' ) ) );
	evft_ok( "\"this event\" on the first event, $want: the other dates stay published", array( $want, 'publish', 'publish', 'publish', 'publish' ) === array_map( 'get_post_status', $w ) && array( $w[2], $w[3], $w[4] ) === Recurrence::occurrences( $w[1] ), implode( ' ', array_map( 'get_post_status', $w ) ) );
}
$w = $weeks( 'All to draft' );
$post( "/admin/events/{$w[0]}", array( 'title' => 'All to draft', 'status' => 'draft', 'details' => array( 'recurrence_scope' => 'all' ) ) );
evft_ok( '"all events" on the first event, draft: every date', array( 'draft' ) === array_values( array_unique( array_map( 'get_post_status', $w ) ) ) );
$post( "/admin/events/{$w[0]}", array( 'title' => 'All to draft', 'status' => 'publish', 'details' => array( 'cost' => '5' ) ) );
evft_ok( 'the first event published without a scope: every date', array( 'publish' ) === array_values( array_unique( array_map( 'get_post_status', $w ) ) ) );
$w = $weeks( 'Bad save' );
$res = $post( "/admin/events/{$w[0]}", array( 'title' => 'Bad save', 'status' => 'draft', 'details' => array( 'start_date' => 'nope', 'recurrence_scope' => 'this' ) ) );
evft_ok( '"this event" that is refused (bad date): the other dates stay published and in the series', 400 === $res->get_status() && 'publish' === get_post_status( $w[1] ) && 4 === count( Recurrence::occurrences( $w[0] ) ) );

// "After 5" with a date changed on its own: that date is one of the 5.
$w = $weeks( 'Split later' );
$post( "/admin/events/{$w[2]}", array( 'title' => 'Alone', 'details' => array( 'recurrence_scope' => 'this' ) ) );
$post( "/admin/events/{$w[3]}", array( 'title' => 'Second half', 'details' => array( 'recurrence_scope' => 'upcoming' ) ) );
evft_ok( '"this and following" after a date changed on its own: no extra date', array( '2030-09-30' ) === $days( Recurrence::occurrences( $w[3] ) ) && array( $w[4] ) === Recurrence::occurrences( $w[3] ) && array( $w[1] ) === Recurrence::occurrences( $w[0] ), wp_json_encode( $days( Recurrence::occurrences( $w[3] ) ) ) );
Series_Sync::sync( $w[3] );
evft_ok( 'a later sync makes no extra date either', array( $w[4] ) === Recurrence::occurrences( $w[3] ) );
$w = $weeks( 'First leaves later' );
$post( "/admin/events/{$w[1]}", array( 'title' => 'Alone', 'details' => array( 'recurrence_scope' => 'this' ) ) );
$post( "/admin/events/{$w[0]}", array( 'title' => 'Moved', 'details' => $details( '2030-12-02', array( 'recurrence_scope' => 'this' ) ) ) );
evft_ok( '"this event" on the first event (moved to December) after another date left: no extra date', array( '2030-09-23', '2030-09-30' ) === $days( Recurrence::occurrences( $w[2] ) ) && array( $w[3], $w[4] ) === Recurrence::occurrences( $w[2] ) && '2030-12-02' === $days( array( $w[0] ) )[0], wp_json_encode( $days( Recurrence::occurrences( $w[2] ) ) ) );
// Two rules, each with its own N: five Mondays, three Thursdays with the first (several rules: Eventful Pro).
if ( $pro ) {
	$w = $weeks( 'Two rules', array( array( 'type' => 'weekly', 'days' => array( 4 ), 'end' => array( 'type' => 'after', 'count' => 3 ) ) ) );
	$was = $days( $w );
	evft_ok( 'two rules: Mondays and two Thursdays', array( '2030-09-02', '2030-09-05', '2030-09-09', '2030-09-12', '2030-09-16', '2030-09-23', '2030-09-30' ) === $was, wp_json_encode( $was ) );
	$post( "/admin/events/{$w[2]}", array( 'title' => 'Two rules, new room', 'details' => array( 'recurrence_scope' => 'upcoming' ) ) );
	evft_ok( 'two rules: a split keeps the same dates', $was === $days( array_merge( array( $w[0] ), Recurrence::occurrences( $w[0] ), array( $w[2] ), Recurrence::occurrences( $w[2] ) ) ), wp_json_encode( $days( Recurrence::occurrences( $w[2] ) ) ) );
}

// Trash, restore, delete.
wp_trash_post( $d4 );
evft_ok( 'trashing the first event trashes its dates', 'trash' === get_post_status( $dd[3] ) );
wp_untrash_post( $d4 );
evft_ok( 'restoring it restores them', 'trash' !== get_post_status( $dd[3] ) && 4 === count( Recurrence::occurrences( $d4 ) ) );
$one = Recurrence::occurrences( $d4 )[1];
wp_trash_post( $one );
evft_ok( 'trashing one date takes it out of the series', ! Recurrence::is_occurrence( $one ) && 3 === count( Recurrence::occurrences( $d4 ) ) && 1 === count( Recurrence::rules( $d4 )['exclusions'] ) );
wp_delete_post( $one, true );
$left = Recurrence::occurrences( $d4 );
wp_delete_post( $d4, true );
evft_ok( 'deleting the first event deletes its dates', ! array_filter( array_map( 'get_post', $left ) ) );

// Unpublishing the first event unpublishes its dates.
wp_update_post( array( 'ID' => $root, 'post_status' => 'draft' ) );
evft_ok( 'status follows the first event', 'draft' === get_post_status( $o2 ) );

// Removing the rules ends the series.
$post( "/admin/events/{$root}", array( 'details' => array( 'recurrence' => array( 'rules' => array() ) ) ) );
evft_ok( 'no rules: the other dates are deleted, the first stays', ! Recurrence::is_root( $root ) && ! get_post( $o2 ) && get_post( $root ) );

// The window (Events → Recurring Events) and the scheduled rest.
update_option( Settings::OPTION, array( Settings::PREFIX . 'recurrence_months_after' => 2 ) );
Settings::flush();
$res  = $post( '/admin/events', array( 'title' => 'Endless Daily', 'status' => 'publish', 'details' => $details( current_time( 'Y-m-d' ), array( 'recurrence' => array( 'rules' => array( array( 'type' => 'daily' ) ) ) ) ) ) );
$endl = (int) $res->get_data()['id'];
$made[] = $endl;
$n    = count( Recurrence::occurrences( $endl ) );
evft_ok( 'a never-ending daily event: dates for about 2 months, the rest scheduled', $n === Series_Sync::PER_RUN || ( $n >= 58 && $n <= 62 ), (string) $n );
update_option( Settings::OPTION, array( Settings::PREFIX . 'recurrence_months_after' => 12 ) );
Settings::flush();
$st = Series_Sync::sync( $endl );
evft_ok( 'a longer window: more dates in batches, a run scheduled for the rest', Series_Sync::PER_RUN === $st['created'] && $st['pending'] > 0 && wp_next_scheduled( Series_Sync::HOOK, array( $endl ) ) );
wp_clear_scheduled_hook( Series_Sync::HOOK, array( $endl ) );
// A shorter window again: dates already made stay (D-72).
$n = count( Recurrence::occurrences( $endl ) );
update_option( Settings::OPTION, array( Settings::PREFIX . 'recurrence_months_after' => 2 ) );
Settings::flush();
$st = Series_Sync::sync( $endl );
evft_ok( 'a shorter window keeps the dates already made', 0 === $st['deleted'] && count( Recurrence::occurrences( $endl ) ) === $n, wp_json_encode( $st ) );
$clean = Settings::sanitize( array( 'recurrence_months_after' => 500 ) );
evft_ok( 'setting capped at 60 months', 60 === $clean['recurrence_months_after'] );
$ids = array();
$sections = ThemeAtelier\EventfulCore\Standalone\Admin\Settings_Section::sections();
array_walk_recursive( $sections, static function ( $v, $k ) use ( &$ids ) {
	if ( 'id' === $k && is_string( $v ) ) {
		$ids[] = $v;
	}
} );
evft_ok( 'Events → Recurring Events section', in_array( 'events_recurring', $ids, true ) );

// Preview route.
$res = $post( '/admin/recurrence/preview', array( 'start' => '2030-01-07 10:00', 'end' => '2030-01-07 12:00', 'recurrence' => array( 'rules' => array( array( 'type' => 'weekly', 'end' => array( 'type' => 'after', 'count' => 3 ) ) ) ) ) );
$p   = $res->get_data();
evft_ok( 'preview: words, count, first dates', 200 === $res->get_status() && array( 'Every week on Monday, 3 times' ) === $p['rules'] && 3 === $p['count'] && 3 === count( $p['first'] ), wp_json_encode( $p ) );
$p = $post( '/admin/recurrence/preview', array( 'start' => '2030-01-07 10:00', 'end' => '2030-01-07 12:00', 'recurrence' => array( 'rules' => array( array( 'type' => 'weekly' ) ), 'exclusions' => array( array( 'type' => 'date', 'date' => '2030-01-14' ) ) ) ) )->get_data();
evft_ok( 'preview: a date left out is only the date', array( date_i18n( get_option( 'date_format' ), strtotime( '2030-01-14' ) ) ) === $p['exclusions'], wp_json_encode( $p['exclusions'] ) );
wp_set_current_user( 0 );
evft_ok( 'preview: not for visitors', 401 === $post( '/admin/recurrence/preview', array() )->get_status() );
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );

// The event page.
ob_start();
Recurring::single( $endl );
$h = ob_get_clean();
evft_ok( 'event page: "Recurring event", the rule, five other dates and "more"', false !== strpos( $h, 'Recurring event' ) && false !== strpos( $h, 'Every day' ) && 5 === substr_count( $h, '<li>' ) && false !== strpos( $h, 'more dates' ) );

// What each edition may change (D-88).
$basic = static function ( $set ) {
	return Rules::is_basic( Rules::sanitize( $set ) );
};
$date = static function ( $d ) {
	return array( 'type' => 'date', 'date' => $d );
};
evft_ok(
	'basic rules: one daily, weekly or monthly rule, dates left out, none at all',
	$basic( array( 'rules' => array( array( 'type' => 'daily' ) ) ) )
	&& $basic( array( 'rules' => array( array( 'type' => 'weekly', 'days' => array( 1, 3 ), 'interval' => 2 ) ), 'exclusions' => array( $date( '2030-01-09' ), $date( '2030-01-23' ) ) ) )
	&& $basic( array( 'rules' => array( array( 'type' => 'monthly', 'on' => array( 'mode' => 'weekday', 'nth' => 2, 'weekday' => 2 ) ) ) ) )
	&& $basic( array() )
);
evft_ok(
	'not basic: yearly, extra dates, two rules, an own time, a pattern left out',
	! $basic( array( 'rules' => array( array( 'type' => 'yearly' ) ) ) )
	&& ! $basic( array( 'rules' => array( $date( '2030-01-09' ) ) ) )
	&& ! $basic( array( 'rules' => array( array( 'type' => 'daily' ), array( 'type' => 'weekly' ) ) ) )
	&& ! $basic( array( 'rules' => array( array( 'type' => 'daily', 'time' => array( 'same' => false, 'start' => '09:00', 'end' => '10:00' ) ) ) ) )
	&& ! $basic( array( 'rules' => array( array( 'type' => 'daily' ) ), 'exclusions' => array( array( 'type' => 'weekly', 'days' => array( 7 ) ) ) ) )
);
evft_ok( 'edition: every rule only with Eventful Pro', $pro === Recurring::full() && $pro === apply_filters( 'eventful_calendar_admin_config', array() )['recurrenceFull'] );
update_option( Settings::OPTION, array( Settings::PREFIX . 'recurrence_months_after' => 36 ) );
Settings::flush();
$yearly = array( 'rules' => array( array( 'type' => 'yearly', 'end' => array( 'type' => 'after', 'count' => 3 ) ) ) );
$res    = $post( '/admin/events', array( 'title' => 'Yearly Fair', 'status' => 'publish', 'details' => $details( '2030-05-04', array( 'recurrence' => $yearly ) ) ) );
$yr     = (int) $res->get_data()['id'];
$made[] = $yr;
if ( $pro ) {
	evft_ok( 'Pro: a yearly rule is saved', 2 === count( Recurrence::occurrences( $yr ) ) );
} else {
	evft_ok( 'Free: the event is saved, a yearly rule is not', $yr && 'Yearly Fair' === get_the_title( $yr ) && ! Recurrence::is_root( $yr ) && ! Recurrence::occurrences( $yr ) );
}
// A series made with Pro (or copied): Free keeps its rules and its dates, the rest can be edited.
Recurrence::set_rules( $yr, Rules::sanitize( $yearly ) );
Series_Sync::sync( $yr );
$ys  = Recurrence::rules( $yr );
$inf = Records::event_details( $yr )['recurrence_info'];
evft_ok( 'details: locked without Pro only', ! $pro === $inf->locked && false === Records::event_details( $endl )['recurrence_info']->locked, wp_json_encode( $inf ) );
$post( "/admin/events/{$yr}", array( 'title' => 'Yearly Fair Renamed', 'details' => $details( '2030-05-04', array( 'start_time' => '09:00', 'recurrence' => $ys, 'recurrence_scope' => 'all' ) ) ) );
$yo = Recurrence::occurrences( $yr );
evft_ok( 'a yearly series: title and time change on every date, rules kept', 2 === count( $yo ) && 'Yearly Fair Renamed' === get_the_title( $yo[1] ) && '2032-05-04 09:00:00' === get_post_meta( $yo[1], Ids::eventful( 'META_START' ), true ) && Recurrence::rules( $yr ) === $ys, wp_json_encode( Recurrence::rules( $yr ) ) );
if ( ! $pro ) {
	$more                             = $ys;
	$more['rules'][0]['end']['count'] = 9;
	$post( "/admin/events/{$yr}", array( 'details' => array( 'recurrence' => $more, 'recurrence_scope' => 'all' ) ) );
	evft_ok( 'Free: a changed yearly rule is not saved; the series stays as it was', Recurrence::rules( $yr ) === $ys && Recurrence::occurrences( $yr ) === $yo );
	$post( "/admin/events/{$yo[1]}", array( 'title' => 'Last Fair', 'details' => array( 'recurrence' => $more, 'recurrence_scope' => 'this' ) ) );
	evft_ok( 'Free: one date can leave such a series', 'Last Fair' === get_the_title( $yo[1] ) && array( $yo[0] ) === Recurrence::occurrences( $yr ) );
	$made[] = $yo[1];
	$post( "/admin/events/{$yr}", array( 'details' => array( 'recurrence' => array( 'rules' => array( array( 'type' => 'monthly', 'end' => array( 'type' => 'after', 'count' => 4 ) ) ) ), 'recurrence_scope' => 'all' ) ) );
	evft_ok( 'Free: such a series can get a simple rule instead', 3 === count( Recurrence::occurrences( $yr ) ) && 'monthly' === Recurrence::rules( $yr )['rules'][0]['type'] );
}
evft_ok( 'daily run scheduled', false !== wp_next_scheduled( Recurring::DAILY ) );

// Clean up.
foreach ( $made as $id ) {
	foreach ( Recurrence::occurrences( $id, array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ) ) as $o ) {
		wp_delete_post( $o, true );
	}
	wp_delete_post( $id, true );
}
wp_delete_term( $cid, Ids::eventful( 'CATEGORY' ) );
false === $orig ? delete_option( Settings::OPTION ) : update_option( Settings::OPTION, $orig );
Settings::flush();
evft_done( 'recurring events' );
