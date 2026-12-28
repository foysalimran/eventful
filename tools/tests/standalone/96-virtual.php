<?php
/**
 * TEC Pro parity, step 6 (D-74): virtual and hybrid events in Standalone
 * mode. Pro: the event form's `virtual` (saved as The Events Calendar Pro
 * stores it; its defaults when never saved), every date of a recurring
 * event, the Events list badge, the calendar views' label, who sees the link
 * and when (editors, everyone, logged in, 15 minutes before, password), the
 * event page (button, embed, note, log-in link, label off), JSON-LD (online,
 * mixed), the link is never REST meta. Free: none of it.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Format;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Schema;
use ThemeAtelier\EventfulCore\Standalone\Records;
use ThemeAtelier\EventfulCore\Standalone\Recurrence;

$pro = 'pro' === getenv( 'EVF_EDITION' );
$me  = get_user_by( 'login', 'evfsnap' )->ID;
wp_set_current_user( $me );

$call    = static function ( $method, $path, $body = null ) {
	$req = new WP_REST_Request( $method, '/eventful/v1' . $path );
	if ( null !== $body ) {
		$req->set_header( 'content-type', 'application/json' );
		$req->set_body( wp_json_encode( $body ) );
	}
	return rest_do_request( $req );
};
$details = static function ( $date, $more = array() ) {
	return array_merge( array( 'start_date' => $date, 'start_time' => '10:00', 'end_date' => $date, 'end_time' => '12:00', 'all_day' => false, 'timezone' => 'UTC' ), $more );
};
$page    = static function ( $id ) {
	ob_start();
	do_action( 'eventful_standalone_single_meta', $id );
	return (string) ob_get_clean();
};
$ld      = static function ( $id ) {
	$data = apply_filters( 'eventful_standalone_json_ld', array( Schema::event( get_post( $id ) ) ), array( $id ) );
	return $data[0];
};
$url     = 'https://meet.example.com/room-42';
$all_on  = array( 'on' => true, 'type' => 'virtual', 'url' => $url, 'button' => true, 'button_text' => 'Join now', 'embed' => false, 'show_at' => 'immediately', 'show_to' => 'all', 'show_on_event' => true, 'show_on_views' => true );

$registered = array_keys( get_registered_meta_keys( 'post', Ids::eventful( 'EVENT' ) ) );
$leaks      = array_values( array_filter( $registered, static function ( $k ) {
	return false !== strpos( $k, 'virtual' );
} ) );
evft_ok( 'no virtual key is REST meta (the link stays private)', array() === $leaks, wp_json_encode( $leaks ) );

if ( ! $pro ) {
	$res = $call( 'POST', '/admin/events', array( 'title' => 'Free Online', 'status' => 'publish', 'details' => $details( '2030-03-04', array( 'virtual' => $all_on ) ) ) );
	$id  = (int) $res->get_data()['id'];
	evft_ok( 'Free: no "virtual" detail; the form\'s "virtual" is ignored', 200 === $res->get_status() && ! array_key_exists( 'virtual', Records::event_details( $id ) ) && '' === get_post_meta( $id, Ids::eventful( 'META_VIRTUAL_URL' ), true ) );
	update_post_meta( $id, Ids::eventful( 'META_IS_VIRTUAL' ), 'yes' );
	update_post_meta( $id, Ids::eventful( 'META_VIRTUAL_URL' ), $url );
	evft_ok( 'Free: a virtual event (migrated) shows no link, label or badge', false === strpos( $page( $id ), 'eventful-single__virtual' ) && '' === Format::badges( $id ) );
	evft_ok( 'Free: JSON-LD unchanged', ! isset( $ld( $id )['eventAttendanceMode'] ) && false === strpos( wp_json_encode( $ld( $id ) ), $url ) );
	wp_delete_post( $id, true );
	evft_done( 'virtual events' );
	return;
}

use ThemeAtelier\EventfulPro\Calendar\Virtual_Events;

// Never saved: off, The Events Calendar Pro's defaults.
$plain = (int) $call( 'POST', '/admin/events', array( 'title' => 'In Person', 'status' => 'publish', 'details' => $details( '2030-03-04' ) ) )->get_data()['id'];
$d     = Records::event_details( $plain );
evft_ok( 'details: "virtual" off, defaults (button on, embed off, labels on, everyone, at once, "Watch")', isset( $d['virtual'] ) && false === $d['virtual']['on'] && true === $d['virtual']['button'] && false === $d['virtual']['embed'] && true === $d['virtual']['show_on_event'] && true === $d['virtual']['show_on_views'] && 'all' === $d['virtual']['show_to'] && 'immediately' === $d['virtual']['show_at'] && 'Watch' === $d['virtual']['button_text'], wp_json_encode( $d['virtual'] ?? null ) );
evft_ok( 'not virtual: nothing on the page, no badge, no attendance mode', '' === trim( $page( $plain ) ) && '' === Format::badges( $plain ) && ! isset( $ld( $plain )['eventAttendanceMode'] ) );
update_post_meta( $plain, Ids::eventful( 'META_IS_VIRTUAL' ), 'yes' );
$v = Virtual_Events::get( $plain );
evft_ok( 'marked virtual elsewhere (only the flag): the defaults apply', $v['on'] && $v['button'] && ! $v['embed'] && $v['show_on_event'] && $v['show_on_views'] && 'virtual' === $v['type'] );
delete_post_meta( $plain, Ids::eventful( 'META_IS_VIRTUAL' ) );

// Save: as The Events Calendar Pro stores it.
$res = $call( 'POST', '/admin/events', array( 'title' => 'Online Talk', 'status' => 'publish', 'details' => $details( '2030-03-05', array( 'virtual' => $all_on ) ) ) );
$id  = (int) $res->get_data()['id'];
$m   = static function ( $name ) use ( &$id ) {
	return get_post_meta( $id, Ids::eventful( $name ), true );
};
evft_ok( 'save: stored as The Events Calendar Pro does', 'yes' === $m( 'META_IS_VIRTUAL' ) && 'virtual' === $m( 'META_VIRTUAL_TYPE' ) && $url === $m( 'META_VIRTUAL_URL' ) && 'yes' === $m( 'META_VIRTUAL_BUTTON' ) && 'no' === $m( 'META_VIRTUAL_EMBED' ) && 'Join now' === $m( 'META_VIRTUAL_BUTTON_TEXT' ) && 'immediately' === $m( 'META_VIRTUAL_SHOW_AT' ) && array( 'all' ) === $m( 'META_VIRTUAL_SHOW_TO' ) && 'yes' === $m( 'META_VIRTUAL_SHOW_ON_VIEWS' ), wp_json_encode( get_post_meta( $id ) ) );
$v = Records::event_details( $id )['virtual'];
evft_ok( 'save: the form reads it back', array_intersect_key( $v, $all_on ) == $all_on, wp_json_encode( $v ) ); // phpcs:ignore Universal.Operators.StrictComparisons -- key order.
$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'url' => 'javascript:alert(1)', 'button_text' => 'Watch', 'type' => 'odd', 'show_to' => 'odd', 'show_at' => 'odd' ) ) ) );
evft_ok( 'save: a bad link is dropped; the default label is not stored; odd values fall back', '' === $m( 'META_VIRTUAL_URL' ) && '' === $m( 'META_VIRTUAL_BUTTON_TEXT' ) && 'virtual' === $m( 'META_VIRTUAL_TYPE' ) && array( 'all' ) === $m( 'META_VIRTUAL_SHOW_TO' ) && 'immediately' === $m( 'META_VIRTUAL_SHOW_AT' ) && 'Watch' === Virtual_Events::get( $id )['button_text'] );
$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'title_only' => 1 ) ) );
evft_ok( 'save: a save without "virtual" leaves it as it was', 'yes' === $m( 'META_IS_VIRTUAL' ) && 'yes' === $m( 'META_VIRTUAL_BUTTON' ) );
$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'url' => $url, 'button_text' => 'Join now' ) ) ) );

// Badges.
$row = new ReflectionMethod( 'ThemeAtelier\EventfulCore\Standalone\Admin\Rest\Records_Rest', 'event_row' );
$row->setAccessible( true );
evft_ok( 'Events list: a "Virtual" badge', in_array( array( 'virtual', 'Virtual' ), $row->invoke( null, get_post( $id ) )['badges'], true ) );
evft_ok( 'views: a "Virtual" label', '<span class="eventful-event__badge eventful-event__badge--virtual">Virtual</span>' === Format::badges( $id ), Format::badges( $id ) );
$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'type' => 'hybrid' ) ) ) );
evft_ok( 'hybrid: "Hybrid" in the list and the views', in_array( array( 'virtual', 'Hybrid' ), $row->invoke( null, get_post( $id ) )['badges'], true ) && false !== strpos( Format::badges( $id ), 'eventful-event__badge--hybrid">Hybrid<' ) );
$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'type' => 'virtual', 'show_on_views' => false ) ) ) );
evft_ok( 'views: label turned off for the event', '' === Format::badges( $id ) && 'no' === $m( 'META_VIRTUAL_SHOW_ON_VIEWS' ) );
$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'show_on_views' => true ) ) ) );

// The event page, and who sees the link.
$h = $page( $id );
evft_ok( 'page (editor): label, sentence, the button opens in a new tab', false !== strpos( $h, 'eventful-single__virtual--virtual' ) && false !== strpos( $h, '>Virtual event</h2>' ) && false !== strpos( $h, 'This event takes place online.' ) && false !== strpos( $h, 'href="' . $url . '" target="_blank" rel="noopener noreferrer">Join now<' ) && false !== strpos( $h, '(opens in a new tab)' ), $h );
wp_set_current_user( 0 );
evft_ok( 'visitor, "everyone", at once: the button', false !== strpos( $page( $id ), 'href="' . $url . '"' ) && Virtual_Events::can_see_link( $id ) );
$call_as = static function ( $user, $fn ) use ( $me ) {
	wp_set_current_user( $me );
	$fn();
	wp_set_current_user( $user );
};
$call_as( 0, static function () use ( $call, $id ) {
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'show_to' => 'logged-in' ) ) ) );
} );
$h = $page( $id );
evft_ok( 'visitor, "logged in": no link, a log-in link back to the event', false === strpos( $h, $url ) && false !== strpos( $h, 'wp-login.php?redirect_to=' . rawurlencode( get_permalink( $id ) ) ) && false !== strpos( $h, 'Log in to see the link.' ) && ! Virtual_Events::can_see_link( $id ), $h );
evft_ok( 'visitor, "logged in": JSON-LD has the event page, not the link', false === strpos( wp_json_encode( $ld( $id ) ), $url ) && get_permalink( $id ) === $ld( $id )['location']['url'] );
$sub = wp_insert_user( array( 'user_login' => 'evft-virtual-sub', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
wp_set_current_user( $sub );
evft_ok( 'subscriber, "logged in": the button', false !== strpos( $page( $id ), 'href="' . $url . '"' ) );

// "At the start": 15 minutes before.
$at = static function ( $minutes ) use ( $id ) {
	update_post_meta( $id, Ids::eventful( 'META_START' ), gmdate( 'Y-m-d H:i:s', time() + $minutes * MINUTE_IN_SECONDS ) );
	update_post_meta( $id, Ids::eventful( 'META_TIMEZONE' ), 'UTC' );
};
$call_as( $sub, static function () use ( $call, $id ) {
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'show_at' => 'at-start' ) ) ) );
} );
$at( 60 );
$h = $page( $id );
evft_ok( '"at the start", an hour before: no link, "appears 15 minutes before"', false === strpos( $h, $url ) && false !== strpos( $h, 'The link appears here 15 minutes before the event starts.' ) && ! Virtual_Events::is_due( $id, Virtual_Events::get( $id ) ), $h );
$at( 10 );
evft_ok( '"at the start", 10 minutes before: the button', false !== strpos( $page( $id ), 'href="' . $url . '"' ) );
$at( 60 );
add_filter( 'eventful_pro_virtual_lead_up', $lead = static function () {
	return 90;
} );
evft_ok( 'filter: a longer lead-up', Virtual_Events::is_due( $id, Virtual_Events::get( $id ) ) );
remove_filter( 'eventful_pro_virtual_lead_up', $lead );
wp_set_current_user( $me );
evft_ok( 'editor: sees the link before it is due', false !== strpos( $page( $id ), 'href="' . $url . '"' ) );
wp_set_current_user( $sub );
add_filter( 'eventful_pro_virtual_can_see_link', '__return_true' );
evft_ok( 'filter: who sees the link', Virtual_Events::can_see_link( $id ) );
remove_filter( 'eventful_pro_virtual_can_see_link', '__return_true' );
$call_as( $sub, static function () use ( $call, $id ) {
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'show_at' => 'immediately', 'show_to' => 'all' ) ) ) );
} );

// A password-protected event: no link, no note.
wp_update_post( array( 'ID' => $id, 'post_password' => 'secret' ) );
clean_post_cache( $id );
$h = $page( $id );
evft_ok( 'password-protected: the label, no link and no note', false !== strpos( $h, '>Virtual event</h2>' ) && false === strpos( $h, $url ) && false === strpos( $h, 'eventful-single__virtual-note' ), $h );
wp_update_post( array( 'ID' => $id, 'post_password' => '' ) );
clean_post_cache( $id );

// The embed (stubbed: no request to the video site).
$asked = 0;
$stub  = static function ( $pre, $u ) use ( &$asked, $url ) {
	++$asked;
	return $u === $url ? '<iframe src="https://player.example.com/42" title="Talk"></iframe>' : false;
};
add_filter( 'pre_oembed_result', $stub, 10, 2 );
$call_as( $sub, static function () use ( $call, $id ) {
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'embed' => true, 'button' => false ) ) ) );
} );
$h = $page( $id );
evft_ok( 'embed: the player, no button', false !== strpos( $h, '<div class="eventful-single__virtual-embed"><iframe src="https://player.example.com/42"' ) && false === strpos( $h, 'eventful-single__virtual-button' ) && 1 === $asked, $h );
$page( $id );
evft_ok( 'embed: kept on the event (asked once)', 1 === $asked && is_array( get_post_meta( $id, Virtual_Events::EMBED_CACHE, true ) ) );
$call_as( $sub, static function () use ( $call, $id ) {
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'url' => 'https://meet.example.com/other' ) ) ) );
} );
evft_ok( 'embed: saving clears the kept embed', '' === get_post_meta( $id, Virtual_Events::EMBED_CACHE, true ) );
$h = $page( $id );
evft_ok( 'embed: a link that cannot be embedded shows the button instead', false === strpos( $h, 'eventful-single__virtual-embed' ) && false !== strpos( $h, 'href="https://meet.example.com/other"' ), $h );
remove_filter( 'pre_oembed_result', $stub, 10 );
$call_as( $sub, static function () use ( $call, $id, $url ) {
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'url' => $url, 'embed' => false, 'button' => true ) ) ) );
} );

// Label off.
$call_as( $sub, static function () use ( $call, $id ) {
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'show_on_event' => false ) ) ) );
} );
$h = $page( $id );
evft_ok( 'label off: "Join online" and the button, no "Virtual event"', false !== strpos( $h, '>Join online</h2>' ) && false === strpos( $h, 'Virtual event' ) && false !== strpos( $h, 'href="' . $url . '"' ), $h );
$call_as( $sub, static function () use ( $call, $id ) {
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'button' => false ) ) ) );
} );
evft_ok( 'label off and nothing to show: nothing', '' === trim( $page( $id ) ) );
$call_as( $sub, static function () use ( $call, $id ) {
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'show_on_event' => true, 'button' => true ) ) ) );
} );

// JSON-LD.
$e = $ld( $id );
evft_ok( 'JSON-LD: online attendance, the link as the online location', 'https://schema.org/OnlineEventAttendanceMode' === $e['eventAttendanceMode'] && array( '@type' => 'VirtualLocation', 'url' => $url ) === $e['location'], wp_json_encode( $e ) );
$call_as( $sub, static function () use ( $call, $id ) {
	$call( 'POST', '/admin/events/' . $id, array( 'details' => array( 'virtual' => array( 'type' => 'hybrid' ) ) ) );
} );
evft_ok( 'JSON-LD: hybrid without a venue is mixed', 'https://schema.org/MixedEventAttendanceMode' === $ld( $id )['eventAttendanceMode'] );
wp_set_current_user( $me );
$venue = (int) $call( 'POST', '/admin/venues', array( 'title' => 'Virtual Hall', 'status' => 'publish' ) )->get_data()['id'];
update_post_meta( $id, Ids::eventful( 'META_VENUE_ID' ), $venue );
$e = $ld( $id );
evft_ok( 'JSON-LD: with a venue: mixed, online and the place', 'https://schema.org/MixedEventAttendanceMode' === $e['eventAttendanceMode'] && 'VirtualLocation' === $e['location'][0]['@type'] && 'Place' === $e['location'][1]['@type'] && 'Virtual Hall' === $e['location'][1]['name'], wp_json_encode( $e ) );
$e2 = apply_filters( 'eventful_standalone_json_ld', array( Schema::event( get_post( $id ) ) ), array() );
evft_ok( 'JSON-LD: without IDs (an old caller) nothing is added', ! isset( $e2[0]['eventAttendanceMode'] ) );
$h = $page( $id );
evft_ok( 'page: "Hybrid event", "at the venue or online"', false !== strpos( $h, 'eventful-single__virtual--hybrid' ) && false !== strpos( $h, '>Hybrid event</h2>' ) && false !== strpos( $h, 'Join at the venue or online.' ), $h );

// Duplicate: the copy keeps the settings.
wp_set_current_user( $me );
$dup = (int) $call( 'POST', '/admin/events/' . $id . '/duplicate' )->get_data()['id'];
evft_ok( 'duplicate: the copy is virtual, with the link and settings', $dup && Virtual_Events::get( $dup ) === Virtual_Events::get( $id ), wp_json_encode( array( Virtual_Events::get( $dup ), Virtual_Events::get( $id ) ) ) );
wp_delete_post( $dup, true );

// A recurring event: every date has the settings.
$root  = (int) $call( 'POST', '/admin/events', array( 'title' => 'Weekly Stream', 'status' => 'publish', 'details' => $details( '2030-04-01', array( 'virtual' => $all_on, 'recurrence' => array( 'rules' => array( array( 'type' => 'weekly', 'end' => array( 'type' => 'after', 'count' => 3 ) ) ) ) ) ) ) )->get_data()['id'];
$dates = Recurrence::occurrences( $root );
evft_ok( 'recurring: every date is virtual, with the link', 2 === count( $dates ) && array( $url, $url ) === array_map( static function ( $o ) {
	return get_post_meta( $o, Ids::eventful( 'META_VIRTUAL_URL' ), true );
}, $dates ) && Virtual_Events::get( $dates[1] )['on'] );
$call( 'POST', '/admin/events/' . $root, array( 'details' => array( 'virtual' => array( 'on' => false ), 'recurrence_scope' => 'all' ) ) );
evft_ok( 'recurring: off for every date', array( false, false ) === array_map( static function ( $o ) {
	return Virtual_Events::get( $o )['on'];
}, Recurrence::occurrences( $root ) ) );

// Clean up.
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $sub );
foreach ( array( $plain, $id, $root ) as $p ) {
	foreach ( Recurrence::occurrences( $p, array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ) ) as $o ) {
		wp_delete_post( $o, true );
	}
	wp_delete_post( $p, true );
}
wp_delete_post( $venue, true );
evft_done( 'virtual events' );
