<?php
/**
 * TEC Pro parity, step 6 continued (D-83): the "Moved online" event status
 * (kept by core in both editions; Pro offers it, labels it and marks a
 * virtual event `EventMovedOnline`; Free lists it locked), the virtual events
 * calendar (The Events Calendar Pro's `/events/virtual/` addresses and
 * `?virtual=1`; Free sends them to the calendar), the virtual label filter
 * and the event form's link check (no request to any site).
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Admin\Spa;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Format;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Router;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Schema;
use ThemeAtelier\EventfulCore\Standalone\Frontend\View;
use ThemeAtelier\EventfulCore\Standalone\Records;
use ThemeAtelier\EventfulCore\Standalone\Settings;

$pro  = 'pro' === getenv( 'EVF_EDITION' );
$orig = get_option( Settings::OPTION, false );
$me   = get_user_by( 'login', 'evfsnap' )->ID;
wp_set_current_user( $me );

$http = 0;
add_filter(
	'pre_http_request',
	static function ( $pre ) use ( &$http ) {
		$http++;
		return new WP_Error( 'evft_no_http', 'No outbound requests in tests.' );
	}
);
$call    = static function ( $method, $path, $body = null, $query = array() ) {
	$req = new WP_REST_Request( $method, '/eventful/v1' . $path );
	if ( $query ) {
		$req->set_query_params( $query );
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
$posts   = array();
$event   = static function ( $title, $date, $more = array() ) use ( $call, $details, &$posts ) {
	$id      = (int) $call( 'POST', '/admin/events', array( 'title' => $title, 'status' => 'publish', 'details' => $details( $date, $more ) ) )->get_data()['id'];
	$posts[] = $id;
	return $id;
};
$ld      = static function ( $id ) {
	$data = apply_filters( 'eventful_standalone_json_ld', array( Schema::event( get_post( $id ) ) ), array( $id ) );
	return $data[0];
};
$set     = static function ( array $values ) {
	$prefixed = array();
	foreach ( $values as $k => $val ) {
		$prefixed[ Settings::PREFIX . $k ] = $val;
	}
	update_option( Settings::OPTION, $prefixed );
	Settings::flush();
};
$render  = static function ( array $get, $slug = 'list', array $props = array() ) {
	$_GET    = $get; // phpcs:ignore WordPress.Security.NonceVerification
	$v       = new View();
	$v->slug = $slug;
	foreach ( $props as $k => $val ) {
		$v->$k = $val;
	}
	Router::set_view( $v );
	$html  = Router::view_html();
	$title = $v->page_title();
	Router::set_view( null );
	$_GET = array(); // phpcs:ignore WordPress.Security.NonceVerification
	return array( $html, $title );
};
// The first rule that matches a path, with its captures filled in.
$route = static function ( $path ) {
	foreach ( Router::rules() as $regex => $query ) {
		if ( preg_match( '#' . $regex . '#', $path, $m ) ) {
			return preg_replace_callback(
				'/\$matches\[(\d+)\]/',
				static function ( $x ) use ( $m ) {
					return isset( $m[ (int) $x[1] ] ) ? $m[ (int) $x[1] ] : '';
				},
				$query
			);
		}
	}
	return '';
};
$set( array( 'enabled_views' => array( 'list', 'month', 'day' ), 'disable_events_bar' => false, 'events_per_page' => 20 ) );

// Core (both editions): the status is kept.
$moved = $event( 'Mo Moved', '2030-05-02', array( 'status' => 'moved-online', 'status_reason' => 'Venue closed.' ) );
evft_ok( 'core: "moved-online" is saved and read back', 'moved-online' === get_post_meta( $moved, Ids::eventful( 'META_STATUS' ), true ) && 'moved-online' === Records::event_details( $moved )['status'] );
$call( 'POST', '/admin/events/' . $moved, array( 'details' => array( 'title_only' => 1 ) ) );
evft_ok( 'core: a save without the status keeps it', 'moved-online' === get_post_meta( $moved, Ids::eventful( 'META_STATUS' ), true ) );
$bogus = $event( 'Mo Bogus', '2030-05-03', array( 'status' => 'rescheduled' ) );
evft_ok( 'core: an unknown status is not stored', '' === get_post_meta( $bogus, Ids::eventful( 'META_STATUS' ), true ) );
$res = $call( 'GET', '/events', null, array( 'status' => 'moved-online' ) );
evft_ok( 'core: the public REST filter takes "moved-online"', 200 === $res->get_status() && in_array( $moved, array_map( 'intval', wp_list_pluck( (array) ( $res->get_data()['events'] ?? $res->get_data() ), 'id' ) ), true ), wp_json_encode( array( $res->get_status() ) ) );
$statuses = Spa::config()['eventStatuses'];
evft_ok( 'admin: the form lists Scheduled, Postponed, Canceled, Moved online', array( 'scheduled', 'postponed', 'canceled', 'moved-online' ) === array_column( $statuses, 'value' ), wp_json_encode( $statuses ) );
evft_ok( 'admin: "Moved online" is ' . ( $pro ? 'open' : 'locked (Pro)' ), $pro === empty( $statuses[3]['pro'] ) );
$rows = $call( 'GET', '/admin/events', null, array( 'search' => 'Mo Moved' ) )->get_data();
evft_ok( 'Events list: the row has the status', 'moved-online' === ( $rows['items'][0]['event_status'] ?? '' ), wp_json_encode( $rows['items'][0] ?? null ) );

// Addresses.
$q = $route( 'events/virtual/' );
if ( ! $pro ) {
	evft_ok( 'Free: The Events Calendar Pro\'s virtual addresses go to the calendar (301)', 'index.php?eventful_legacy=virtual' === $q && 'index.php?eventful_legacy=virtual' === $route( 'events/list/virtual/page/2/' ) && 'index.php?eventful_legacy=virtual' === $route( 'events/month/2030-05/virtual/' ), $q );
	evft_ok( 'Free: a category named "virtual" is still its category', false !== strpos( $route( 'events/category/virtual/' ), Ids::eventful( 'CATEGORY' ) . '=virtual' ) );
	evft_ok( 'Free: "moved-online" has no label (Pro\'s status)', '' === Format::status_label( $moved ) );
	list( $h, $title ) = $render( array( 'virtual' => '1' ) );
	evft_ok( 'Free: ?virtual=1 changes nothing', 'Events' === $title && false !== strpos( $h, 'Mo Bogus' ) && false === strpos( $h, 'eventful-events__chip' ) );
	evft_ok( 'Free: no link check route', ! isset( rest_get_server()->get_routes()['/eventful/v1/admin/virtual/link'] ) );
} else {
	$vt = Ids::eventful( 'CATEGORY' );
	foreach ( array(
		'events/virtual/'                 => array( 'eventDisplay=default', 'virtual=1' ),
		'events/virtual/page/2/'          => array( 'eventDisplay=list', 'paged=2', 'virtual=1' ),
		'events/list/virtual/'            => array( 'eventDisplay=list', 'virtual=1' ),
		'events/list/virtual/page/3/'     => array( 'eventDisplay=list', 'paged=3', 'virtual=1' ),
		'events/month/virtual/'           => array( 'eventDisplay=month', 'virtual=1' ),
		'events/month/2030-05/virtual/'   => array( 'eventDisplay=month', 'eventDate=2030-05', 'virtual=1' ),
		'events/2030-05/virtual/'         => array( 'eventDisplay=month', 'eventDate=2030-05', 'virtual=1' ),
		'events/2030-05-02/virtual/'      => array( 'eventDisplay=day', 'eventDate=2030-05-02', 'virtual=1' ),
		'events/today/virtual/'           => array( 'eventDisplay=day', 'virtual=1' ),
		'events/photo/virtual/'           => array( 'eventDisplay=photo', 'virtual=1' ),
		'events/virtual/ical/'            => array( 'ical=1', 'virtual=1' ),
		'events/category/music/virtual/'  => array( "{$vt}=music&", 'virtual=1' ),
		'events/category/a/b/list/virtual/' => array( "{$vt}=a/b&", 'eventDisplay=list', 'virtual=1' ),
		'events/tag/jazz/virtual/'        => array( 'tag=jazz', 'virtual=1' ),
	) as $path => $want ) {
		$q  = $route( $path );
		$ok = '' !== $q;
		foreach ( $want as $w ) {
			$ok = $ok && false !== strpos( $q . '&', $w );
		}
		evft_ok( "address /{$path}", $ok, $q );
	}
	evft_ok( 'a category named "virtual" is still its category', false === strpos( $route( 'events/category/virtual/' ), 'virtual=1' ) && false !== strpos( $route( 'events/category/virtual/' ), "{$vt}=virtual" ) );
	evft_ok( 'addresses Pro has no view for still go to the calendar', 'index.php?eventful_legacy=virtual' === $route( 'events/week/12/virtual/' ) );
	evft_ok( 'the query var is public', in_array( 'virtual', apply_filters( 'query_vars', array() ), true ) );

	// The views.
	$on  = array( 'on' => true, 'type' => 'virtual', 'url' => 'https://www.youtube.com/watch?v=abc', 'button' => true, 'embed' => false, 'show_at' => 'immediately', 'show_to' => 'all', 'show_on_event' => true, 'show_on_views' => true );
	$vir = $event( 'Mo Online', '2030-05-04', array( 'virtual' => $on ) );
	$hyb = $event( 'Mo Hybrid', '2030-05-05', array( 'virtual' => array_merge( $on, array( 'type' => 'hybrid' ) ) ) );
	$cat = wp_insert_term( 'Mo Talks', Ids::eventful( 'CATEGORY' ) );
	wp_set_object_terms( $vir, array( (int) $cat['term_id'] ), Ids::eventful( 'CATEGORY' ) );
	list( $h, $title ) = $render( array() );
	evft_ok( 'every event without the choice', false !== strpos( $h, 'Mo Online' ) && false !== strpos( $h, 'Mo Bogus' ) && 'Events' === $title && false === strpos( $h, 'eventful-events__chip' ) );
	list( $h, $title ) = $render( array( 'virtual' => '1' ) );
	evft_ok( '?virtual=1: virtual and hybrid events only', false !== strpos( $h, 'Mo Online' ) && false !== strpos( $h, 'Mo Hybrid' ) && false === strpos( $h, 'Mo Bogus' ) && false === strpos( $h, 'Mo Moved' ), $h );
	evft_ok( 'the page is "Virtual Events"', 'Virtual Events' === $title, $title );
	evft_ok( 'links between views keep the choice', false !== strpos( $h, 'virtual=1' ) );
	evft_ok( 'the bar keeps it on search and has a link back to every event', false !== strpos( $h, '<input type="hidden" name="virtual" value="1"><a class="eventful-events__chip" href="' ) && 1 === preg_match( '#class="eventful-events__chip" href="([^"]+)"#', $h, $m ) && false === strpos( $m[1], 'virtual' ) && false !== strpos( $h, '(show all events)' ), $m[1] ?? '' );
	$_GET = array( 'virtual' => '1' ); // phpcs:ignore WordPress.Security.NonceVerification
	$ical = array();
	foreach ( array( 'list' => '', 'month' => '2030-05' ) as $slug => $date ) {
		$v       = new View();
		$v->slug = $slug;
		$v->date = $date;
		$ical[]  = wp_list_pluck( ThemeAtelier\EventfulCore\Standalone\Frontend\Ical::events_for_view( $v ), 'post_title' );
	}
	$_GET = array(); // phpcs:ignore WordPress.Security.NonceVerification
	$_GET = array( 'virtual' => '1' ); // phpcs:ignore WordPress.Security.NonceVerification
	$ical_on  = ( new View() )->ical_url();
	$_GET     = array(); // phpcs:ignore WordPress.Security.NonceVerification
	evft_ok( 'the iCal link keeps the choice (only then)', false !== strpos( $ical_on, 'virtual=1' ) && false !== strpos( $ical_on, 'ical=1' ) && false === strpos( ( new View() )->ical_url(), 'virtual' ), $ical_on );
	evft_ok( 'iCal export of the list and month: virtual events only', in_array( 'Mo Online', $ical[0], true ) && ! in_array( 'Mo Bogus', $ical[0], true ) && in_array( 'Mo Hybrid', $ical[1], true ) && ! in_array( 'Mo Bogus', $ical[1], true ), wp_json_encode( $ical ) );
	list( $h ) = $render( array( 'virtual' => '1' ), 'month', array( 'date' => '2030-05' ) );
	evft_ok( 'month view: virtual events only', false !== strpos( $h, 'Mo Online' ) && false === strpos( $h, 'Mo Bogus' ) );
	list( $h, $title ) = $render( array( 'virtual' => '1' ), 'list', array( 'category' => get_term( (int) $cat['term_id'] ) ) );
	evft_ok( 'a category: "Mo Talks: Virtual Events", its virtual events', 'Mo Talks: Virtual Events' === $title && false !== strpos( $h, 'Mo Online' ) && false === strpos( $h, 'Mo Hybrid' ), $title );

	// "Moved online".
	evft_ok( 'status label "Moved online"', 'Moved online' === Format::status_label( $moved ) );
	list( $h ) = $render( array() );
	evft_ok( 'the event card says it', false !== strpos( $h, '<span class="eventful-event__status">Moved online:</span>' ) );
	evft_ok( 'JSON-LD: a non-virtual event moved online stays scheduled', 'https://schema.org/EventScheduled' === $ld( $moved )['eventStatus'] );
	$call( 'POST', '/admin/events/' . $moved, array( 'details' => array( 'virtual' => $on ) ) );
	$d = $ld( $moved );
	evft_ok( 'JSON-LD: a virtual event moved online is EventMovedOnline, online attendance', 'https://schema.org/EventMovedOnline' === $d['eventStatus'] && 'https://schema.org/OnlineEventAttendanceMode' === $d['eventAttendanceMode'], wp_json_encode( $d ) );
	evft_ok( 'JSON-LD: a canceled virtual event stays canceled', 'https://schema.org/EventCancelled' === $ld( $event( 'Mo Canceled', '2030-05-06', array( 'status' => 'canceled', 'virtual' => $on ) ) )['eventStatus'] );

	// The label.
	$relabel = static function ( $label, $type, $context ) {
		return 'badge' === $context ? ( 'hybrid' === $type ? 'Both' : 'Online' ) : ( 'event' === $context ? 'Online event' : 'Online Events' );
	};
	add_filter( 'eventful_pro_virtual_label', $relabel, 10, 3 );
	ob_start();
	do_action( 'eventful_standalone_single_meta', $vir );
	$page = (string) ob_get_clean();
	list( , $title ) = $render( array( 'virtual' => '1' ) );
	$row = $call( 'GET', '/admin/events', null, array( 'search' => 'Mo Hybrid' ) )->get_data()['items'][0];
	evft_ok( 'label filter: views, event page, Events list, page title', false !== strpos( Format::badges( $vir ), '>Online<' ) && false !== strpos( Format::badges( $hyb ), '>Both<' ) && false !== strpos( $page, '<h2>Online event</h2>' ) && 'Online Events' === $title && in_array( array( 'virtual', 'Both' ), $row['badges'], true ), wp_json_encode( $row['badges'] ) );
	remove_filter( 'eventful_pro_virtual_label', $relabel, 10 );

	// The link check.
	$cs = ThemeAtelier\EventfulPro\Calendar\Virtual_Events::class;
	$yt = $cs::link_info( 'https://www.youtube.com/watch?v=abc' );
	evft_ok( 'link check: YouTube can be embedded', $yt['valid'] && $yt['embed'] && 'YouTube' === $yt['provider'] && '' === $yt['meeting'], wp_json_encode( $yt ) );
	evft_ok( 'link check: m.youtube.com and Vimeo', 'YouTube' === $cs::link_info( 'https://m.youtube.com/watch?v=abc' )['provider'] && 'Vimeo' === $cs::link_info( 'https://vimeo.com/123456' )['provider'] );
	$zm = $cs::link_info( 'https://us02web.zoom.us/j/123456789' );
	evft_ok( 'link check: a Zoom meeting, not embeddable', $zm['valid'] && ! $zm['embed'] && 'Zoom' === $zm['meeting'], wp_json_encode( $zm ) );
	evft_ok( 'link check: Teams, Meet, Webex', 'Microsoft Teams' === $cs::link_info( 'https://teams.microsoft.com/l/meetup-join/x' )['meeting'] && 'Google Meet' === $cs::link_info( 'https://meet.google.com/abc-defg-hij' )['meeting'] && 'Webex' === $cs::link_info( 'https://acme.webex.com/meet/x' )['meeting'] );
	$other = $cs::link_info( 'https://stream.example.com/live' );
	evft_ok( 'link check: another site: valid, not embeddable', $other['valid'] && ! $other['embed'] && '' === $other['meeting'] );
	evft_ok( 'link check: not a web address', ! $cs::link_info( 'ftp://example.com/x' )['valid'] && ! $cs::link_info( 'youtube.com/watch' )['valid'] );
	$res = $call( 'GET', '/admin/virtual/link', null, array( 'url' => 'https://youtu.be/abc' ) );
	evft_ok( 'link check route: editors', 200 === $res->get_status() && true === $res->get_data()['embed'] );
	wp_set_current_user( 0 );
	evft_ok( 'link check route: not for visitors', in_array( $call( 'GET', '/admin/virtual/link', null, array( 'url' => 'https://youtu.be/abc' ) )->get_status(), array( 401, 403 ), true ) );
	wp_set_current_user( $me );
	wp_delete_term( (int) $cat['term_id'], Ids::eventful( 'CATEGORY' ) );
}
evft_ok( 'no request to any site', 0 === $http, (string) $http );

foreach ( $posts as $id ) {
	wp_delete_post( $id, true );
}
false === $orig ? delete_option( Settings::OPTION ) : update_option( Settings::OPTION, $orig );
evft_done( 'virtual events, more' );
