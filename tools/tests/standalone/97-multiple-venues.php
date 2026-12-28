<?php
/**
 * TEC Pro parity, step 7 (D-75): more than one venue per event, Standalone
 * mode. Core: `venue_id` sets the first venue and keeps the others (copied
 * from The Events Calendar Pro), "no venue" removes them all; `venue_ids`
 * only when multiple venues are allowed. Pro: the form's `venue_ids`, the
 * event page (one section per venue), JSON-LD (one Place each, then the
 * online location of a hybrid event), the Events list badge, the venue
 * filter and venue pages, every date of a recurring event. Free: one venue.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Schema;
use ThemeAtelier\EventfulCore\Standalone\Records;
use ThemeAtelier\EventfulCore\Standalone\Recurrence;

$pro = 'pro' === getenv( 'EVF_EDITION' );
$me  = get_user_by( 'login', 'evfsnap' )->ID;
wp_set_current_user( $me );

$call    = static function ( $method, $path, $body = null ) {
	$query = '';
	if ( false !== strpos( $path, '?' ) ) {
		list( $path, $query ) = explode( '?', $path, 2 );
	}
	$req = new WP_REST_Request( $method, '/eventful/v1' . $path );
	if ( '' !== $query ) {
		parse_str( $query, $q );
		$req->set_query_params( $q );
	}
	if ( null !== $body ) {
		$req->set_header( 'content-type', 'application/json' );
		$req->set_body( wp_json_encode( $body ) );
	}
	return rest_do_request( $req );
};
$details = static function ( $date, $more = array() ) {
	return array_merge( array( 'start_date' => $date, 'start_time' => '10:00', 'end_date' => $date, 'end_time' => '12:00', 'all_day' => false, 'timezone' => 'UTC' ), $more );
};
$venue   = static function ( $title, $city ) use ( $call ) {
	return (int) $call( 'POST', '/admin/venues', array( 'title' => $title, 'status' => 'publish', 'fields' => array( 'city' => $city, 'address' => '1 Main St' ) ) )->get_data()['id'];
};
$rows    = static function ( $id ) {
	return array_map( 'intval', get_post_meta( $id, Ids::eventful( 'META_VENUE_ID' ) ) );
};
$page    = static function ( $id ) {
	global $wp_query, $wp_the_query, $post;
	$wp_query     = new WP_Query( array( 'p' => $id, 'post_type' => Ids::eventful( 'EVENT' ) ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	$wp_the_query = $wp_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	$wp_query->the_post();
	$html = ThemeAtelier\EventfulCore\Standalone\Frontend\Template::render( 'single', array( 'event' => get_post( $id ), 'content' => '', 'adjacent' => array() ) );
	wp_reset_query();
	return $html;
};
$ld      = static function ( $id ) {
	return apply_filters( 'eventful_standalone_json_ld', array( Schema::event( get_post( $id ) ) ), array( $id ) )[0];
};

$a = $venue( 'Hall A', 'Alpha' );
$b = $venue( 'Hall B', 'Beta' );
$c = $venue( 'Hall C', 'Gamma' );

// Core, both editions: an event with venues copied from The Events Calendar Pro.
$id = (int) $call( 'POST', '/admin/events', array( 'title' => 'Two Halls', 'status' => 'publish', 'details' => $details( '2030-05-04', array( 'venue_id' => $a ) ) ) )->get_data()['id'];
add_post_meta( $id, Ids::eventful( 'META_VENUE_ID' ), $b );
$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'venue_id' => $c ) ) );
evft_ok( 'core: a new first venue keeps the other venues', array( $c, $b ) === $rows( $id ), wp_json_encode( $rows( $id ) ) );
$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'venue_id' => $c, 'cost' => '5' ) ) );
evft_ok( 'core: saving the same venue changes nothing', array( $c, $b ) === $rows( $id ) );
$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'venue_id' => $b ) ) );
evft_ok( 'core: an extra venue made the first is not listed twice', array( $b ) === $rows( $id ), wp_json_encode( $rows( $id ) ) );
add_post_meta( $id, Ids::eventful( 'META_VENUE_ID' ), $a );
$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'venue_id' => 0 ) ) );
evft_ok( 'core: "no venue" removes every venue', array() === $rows( $id ) );

if ( ! $pro ) {
	$conf = apply_filters( 'eventful_calendar_admin_config', array() );
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'venue_id' => $a, 'venue_ids' => array( $a, $b ) ) ) );
	evft_ok( 'Free: "venue_ids" ignored, one venue; no admin flag, no detail', array( $a ) === $rows( $id ) && empty( $conf['multipleVenues'] ) && ! array_key_exists( 'venue_ids', Records::event_details( $id ) ) );
	add_post_meta( $id, Ids::eventful( 'META_VENUE_ID' ), $b );
	$h = $page( $id );
	evft_ok( 'Free: the event page shows the first venue only', 1 === substr_count( $h, 'eventful-single__venue"' ) && false !== strpos( $h, '<h2>Venue</h2>' ) && false === strpos( $h, 'Hall B' ), $h );
	evft_ok( 'Free: JSON-LD has the first venue', 'Hall A' === $ld( $id )['location']['name'] );
} else {
	$conf = apply_filters( 'eventful_calendar_admin_config', array() );
	evft_ok( 'Pro: admin flag', ! empty( $conf['multipleVenues'] ) );
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'venue_id' => $a, 'venue_ids' => array( $a, $b, $b, $id, 999999 ) ) ) );
	evft_ok( 'Pro: "venue_ids" saved in order, once each, venues only', array( $a, $b ) === $rows( $id ) && array( $a, $b ) === Records::event_details( $id )['venue_ids'] && $a === Records::event_details( $id )['venue_id'], wp_json_encode( $rows( $id ) ) );
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'venue_ids' => array( $c, $a, $b ) ) ) );
	evft_ok( 'Pro: reorder, the first is the main venue', array( $c, $a, $b ) === $rows( $id ) && $c === Records::event_details( $id )['venue_id'] );

	$h = $page( $id );
	evft_ok( 'event page: a section per venue, numbered', 3 === substr_count( $h, 'class="eventful-single__venue"' ) && false !== strpos( $h, 'Venue 1 of 3' ) && false !== strpos( $h, 'Venue 3 of 3' ) && strpos( $h, 'Hall C' ) < strpos( $h, 'Hall A' ) && strpos( $h, 'Hall A' ) < strpos( $h, 'Hall B' ) && false !== strpos( $h, 'Beta' ), $h );
	$e = $ld( $id );
	evft_ok( 'JSON-LD: one Place per venue', 3 === count( $e['location'] ) && 'Hall C' === $e['location'][0]['name'] && 'Beta' === $e['location'][2]['address']['addressLocality'], wp_json_encode( $e['location'] ) );
	update_post_meta( $id, Ids::eventful( 'META_IS_VIRTUAL' ), 'yes' );
	update_post_meta( $id, Ids::eventful( 'META_VIRTUAL_TYPE' ), 'hybrid' );
	$e = $ld( $id );
	evft_ok( 'JSON-LD: hybrid: the online location, then the places', 4 === count( $e['location'] ) && 'VirtualLocation' === $e['location'][0]['@type'] && 'Place' === $e['location'][3]['@type'] && 'https://schema.org/MixedEventAttendanceMode' === $e['eventAttendanceMode'], wp_json_encode( $e['location'] ) );
	delete_post_meta( $id, Ids::eventful( 'META_IS_VIRTUAL' ) );
	delete_post_meta( $id, Ids::eventful( 'META_VIRTUAL_TYPE' ) );

	$row = new ReflectionMethod( 'ThemeAtelier\EventfulCore\Standalone\Admin\Rest\Records_Rest', 'event_row' );
	$row->setAccessible( true );
	$r = $row->invoke( null, get_post( $id ) );
	evft_ok( 'Events list: the main venue and "+2 venues"', $c === $r['venue']['id'] && in_array( array( 'venues', '+2 venues' ), $r['badges'], true ), wp_json_encode( $r['badges'] ) );
	$ids = wp_list_pluck( $call( 'GET', '/admin/events?venue=' . $b . '&when=' )->get_data()['items'], 'id' );
	evft_ok( 'Events list: the venue filter finds an event by any of its venues', in_array( $id, $ids, true ) );

	$root  = (int) $call( 'POST', '/admin/events', array( 'title' => 'Touring', 'status' => 'publish', 'details' => $details( '2030-06-03', array( 'venue_ids' => array( $b, $a ), 'recurrence' => array( 'rules' => array( array( 'type' => 'weekly', 'end' => array( 'type' => 'after', 'count' => 2 ) ) ) ) ) ) ) )->get_data()['id'];
	$dates = Recurrence::occurrences( $root );
	evft_ok( 'recurring: every date has every venue', 1 === count( $dates ) && array( $b, $a ) === $rows( $dates[0] ), wp_json_encode( array_map( $rows, $dates ) ) );
	$copy = (int) $call( 'POST', '/admin/events/' . $id . '/duplicate' )->get_data()['id'];
	evft_ok( 'duplicate: every venue', array( $c, $a, $b ) === $rows( $copy ), wp_json_encode( $rows( $copy ) ) );
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'venue_ids' => array() ) ) );
	evft_ok( 'Pro: no venues', array() === $rows( $id ) && 0 === Records::event_details( $id )['venue_id'] && false === strpos( $page( $id ), 'eventful-single__venue' ) );
	foreach ( array_merge( array( $root, $copy ), $dates ) as $p ) {
		wp_delete_post( $p, true );
	}
}

wp_delete_post( $id, true );
foreach ( array( $a, $b, $c ) as $v ) {
	wp_delete_post( $v, true );
}
evft_done( 'multiple venues' );
