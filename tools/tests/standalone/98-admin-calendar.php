<?php
/**
 * TEC Pro parity, step 7 (D-75): the admin calendar (The Events Calendar
 * Pro's "Events Manager"). Core: the Events list REST takes a day range
 * (`from`, `to`: events on any of those days, any status) and each row has
 * its end and all-day. Pro's Calendar → Calendar View screen was removed
 * (owner, 2026-12-18): no menu item, screen or Events list button in either
 * edition; the core REST range stays.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;

$pro = 'pro' === getenv( 'EVF_EDITION' );
$me  = get_user_by( 'login', 'evfsnap' )->ID;
wp_set_current_user( $me );

$call = static function ( $method, $path, $query = array(), $body = null ) {
	$req = new WP_REST_Request( $method, '/eventful/v1' . $path );
	$req->set_query_params( $query );
	if ( null !== $body ) {
		$req->set_header( 'content-type', 'application/json' );
		$req->set_body( wp_json_encode( $body ) );
	}
	return rest_do_request( $req );
};
$make = static function ( $title, $s, $e, $status = 'publish', $all_day = false ) use ( $call ) {
	return (int) $call( 'POST', '/admin/events', array(), array( 'title' => $title, 'status' => $status, 'details' => array( 'start_date' => substr( $s, 0, 10 ), 'start_time' => substr( $s, 11, 5 ), 'end_date' => substr( $e, 0, 10 ), 'end_time' => substr( $e, 11, 5 ), 'all_day' => $all_day, 'timezone' => 'UTC' ) ) )->get_data()['id'];
};

$before = $make( 'Cal Before', '2031-01-30 10:00', '2031-01-31 12:00' );
$across = $make( 'Cal Across', '2031-01-31 20:00', '2031-02-02 09:00' );
$inside = $make( 'Cal Inside', '2031-02-14 09:00', '2031-02-14 10:00', 'draft' );
$allday = $make( 'Cal All Day', '2031-02-28 00:00', '2031-02-28 23:59', 'publish', true );
$after  = $make( 'Cal After', '2031-03-01 09:00', '2031-03-01 10:00' );

$res   = $call( 'GET', '/admin/events', array( 'from' => '2031-02-01', 'to' => '2031-02-28', 'when' => '', 'status' => 'all', 'per_page' => 100, 'orderby' => 'start', 'order' => 'asc' ) );
$items = $res->get_data()['items'];
$ids   = wp_list_pluck( $items, 'id' );
evft_ok( 'range: events on any day of it (one that starts before), drafts too, by start', array( $across, $inside, $allday ) === $ids, wp_json_encode( wp_list_pluck( $items, 'title' ) ) );
$row = $items[0];
evft_ok( 'row: start, end and all-day', '2031-01-31 20:00' === $row['start'] && '2031-02-02 09:00' === $row['end'] && false === $row['all_day'] && true === $items[2]['all_day'], wp_json_encode( $row ) );
$ids = wp_list_pluck( $call( 'GET', '/admin/events', array( 'from' => '2031-03-01', 'when' => '', 'status' => 'all' ) )->get_data()['items'], 'id' );
evft_ok( 'range: only a start day', array( $after ) === array_values( array_intersect( $ids, array( $before, $across, $inside, $allday, $after ) ) ) );
$ids = wp_list_pluck( $call( 'GET', '/admin/events', array( 'from' => 'yesterday', 'to' => '2031-1-1', 'when' => '', 'status' => 'all', 'per_page' => 100 ) )->get_data()['items'], 'id' );
evft_ok( 'range: bad days are ignored', count( array_intersect( $ids, array( $before, $across, $inside, $allday, $after ) ) ) === 5 );

$menu = apply_filters( 'eventful_calendar_admin_menu', array( 'events' => array( 'Events', 'event' ), 'venues' => array( 'Venues', 'venue' ) ) );
evft_ok( 'no Calendar View menu item', ! isset( $menu['events-calendar'] ) );
if ( $pro ) {
	$js = (string) file_get_contents( EVENTFUL_PRO_DIR_PATH . 'src/Admin/assets/app/eventful-pro-admin-app.js' );
	evft_ok( 'Pro: the app has no Calendar View screen or list button', false === strpos( $js, 'Calendar view' ) && false === strpos( $js, 'Calendar View' ) && false === strpos( $js, '"calendar-view"' ) );
	evft_ok( 'Pro: an old #/events-calendar link opens Events', 1 === preg_match( '~path:"/events-calendar",slug:`\$\{\w+\}#/events`~', $js ) );
}

foreach ( array( $before, $across, $inside, $allday, $after ) as $id ) {
	wp_delete_post( $id, true );
}
evft_ok( 'clean', 0 === (int) ( new WP_Query( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post_status' => 'any', 's' => 'Cal ', 'title' => 'Cal Across', 'fields' => 'ids' ) ) )->found_posts );
evft_done( 'admin calendar' );
