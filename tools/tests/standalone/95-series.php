<?php
/**
 * TEC Pro parity, step 5.3 (D-73): event series in Standalone mode. Core: the
 * storage (Series). Pro: the post type and its address, Calendar → Series
 * (REST: list, add, edit, delete; who may), the event form's series (also
 * every date of a recurring event), the Events list badge, the event page's
 * series line ("show title" on and off), the series page's list of events,
 * deleting a series. Free: none of it.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Records;
use ThemeAtelier\EventfulCore\Standalone\Recurrence;
use ThemeAtelier\EventfulCore\Standalone\Series;

$pro = 'pro' === getenv( 'EVF_EDITION' );
$me  = get_user_by( 'login', 'evfsnap' )->ID;
wp_set_current_user( $me );

$call = static function ( $method, $path, $body = null ) {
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
	return array_merge( array( 'start_date' => $date, 'start_time' => '10:00', 'end_date' => $date, 'end_time' => '12:00', 'all_day' => false ), $more );
};

if ( ! $pro ) {
	$res = $call( 'POST', '/admin/events', array( 'title' => 'Free In Series', 'status' => 'publish', 'details' => $details( '2030-03-04', array( 'series' => 1 ) ) ) );
	$id  = (int) $res->get_data()['id'];
	evft_ok( 'Free: no series type, route or event detail; "series" is ignored', ! post_type_exists( Ids::eventful( 'SERIES' ) ) && ! isset( rest_get_server()->get_routes()['/eventful/v1/admin/series'] ) && ! array_key_exists( 'series', Records::event_details( $id ) ) && '' === get_post_meta( $id, Series::META, true ) );
	evft_ok( 'core: Series::of is 0 without a series post', 0 === Series::of( $id ) );
	wp_delete_post( $id, true );
	evft_done( 'event series' );
	return;
}

use ThemeAtelier\EventfulPro\Calendar\Event_Series;

$type = get_post_type_object( Ids::eventful( 'SERIES' ) );
evft_ok( 'post type: public, at /series/{slug}/, edited as events', $type && $type->public && 'series' === $type->rewrite['slug'] && Ids::eventful( 'EVENT' ) !== $type->name && 'edit_eventful_events' === $type->cap->edit_posts, wp_json_encode( $type ? $type->cap : null ) );
$menu = apply_filters( 'eventful_calendar_admin_menu', array( 'events' => array( 'Events', 'event' ), 'venues' => array( 'Venues', 'venue' ), 'organizers' => array( 'Organizers', 'organizer' ), 'categories' => array( 'Categories', 'event' ) ) );
$conf = apply_filters( 'eventful_calendar_admin_config', array() );
evft_ok( 'admin: Calendar → Series after Organizer Categories (D-78); config canSeries', array( 'events', 'venues', 'venue-categories', 'organizers', 'organizer-categories', 'series', 'categories' ) === array_slice( array_keys( $menu ), 0, 7 ) && ! empty( $conf['canSeries'] ), wp_json_encode( array( array_keys( $menu ), $conf['canSeries'] ?? null ) ) );

// REST.
evft_ok( 'add: a title is needed', 400 === $call( 'POST', '/admin/series', array( 'title' => '  ' ) )->get_status() );
$res = $call( 'POST', '/admin/series', array( 'title' => 'Spring Course', 'status' => 'publish', 'content' => '<p>Five evenings.</p>', 'show_title' => true ) );
$s   = $res->get_data();
$sid = (int) $s['id'];
evft_ok( 'add: saved, published, "show title" on, page address', 200 === $res->get_status() && 'publish' === get_post_status( $sid ) && true === $s['show_title'] && '<p>Five evenings.</p>' === $s['content'] && false !== strpos( $s['view_url'], '/series/spring-course/' ), wp_json_encode( $s ) );
$res = $call( 'POST', '/admin/series/' . $sid, array( 'title' => 'Spring Course 2030', 'slug' => 'spring-course', 'show_title' => false ) );
evft_ok( 'edit: title, slug kept, "show title" off', 'Spring Course 2030' === get_the_title( $sid ) && 'spring-course' === get_post_field( 'post_name', $sid ) && false === $res->get_data()['show_title'] );
$draft = (int) $call( 'POST', '/admin/series', array( 'title' => 'Draft Series' ) )->get_data()['id'];
$list  = $call( 'GET', '/admin/series?fields=min' )->get_data()['items'];
evft_ok( 'list: by title, the form\'s short list', array( 'Draft Series', 'Spring Course 2030' ) === array_column( $list, 'title' ) && array( 'id', 'title', 'status' ) === array_keys( $list[0] ) && 'draft' === $list[0]['status'] );
$venue = (int) $call( 'POST', '/admin/venues', array( 'title' => 'Series Hall', 'status' => 'publish' ) )->get_data()['id'];
evft_ok( 'an ID that is not a series is not found', 403 === $call( 'GET', '/admin/series/' . $venue )->get_status() || 404 === $call( 'GET', '/admin/series/' . $venue )->get_status() );

// The event form.
$one = (int) $call( 'POST', '/admin/events', array( 'title' => 'Evening One', 'status' => 'publish', 'details' => $details( '2030-03-04', array( 'series' => $sid ) ) ) )->get_data()['id'];
$two = (int) $call( 'POST', '/admin/events', array( 'title' => 'Evening Two', 'status' => 'publish', 'details' => $details( '2030-03-11', array( 'series' => $sid ) ) ) )->get_data()['id'];
$d   = Records::event_details( $one );
evft_ok( 'event form: in the series, its title in the details', $sid === Series::of( $one ) && $sid === $d['series'] && 'Spring Course 2030' === $d['series_title'] );
$bad = (int) $call( 'POST', '/admin/events', array( 'title' => 'Not In Series', 'status' => 'publish', 'details' => $details( '2030-03-05', array( 'series' => $venue ) ) ) )->get_data()['id'];
evft_ok( 'event form: an ID that is not a series is ignored', 0 === Series::of( $bad ) && '' === get_post_meta( $bad, Series::META, true ) );
$call( 'POST', '/admin/events/' . $bad, array( 'details' => array( 'title_only' => 1 ) ) );
evft_ok( 'event form: a save without "series" leaves it as it was', 0 === Series::of( $bad ) && $sid === Series::of( $one ) );
$row = new ReflectionMethod( 'ThemeAtelier\EventfulCore\Standalone\Admin\Rest\Records_Rest', 'event_row' );
$row->setAccessible( true );
evft_ok( 'Events list: a series badge', in_array( array( 'series', 'Series: Spring Course 2030' ), $row->invoke( null, get_post( $one ) )['badges'], true ) );

// A recurring event: every date in the series; out of it, every date out.
$root  = (int) $call( 'POST', '/admin/events', array( 'title' => 'Weekly Lab', 'status' => 'publish', 'details' => $details( '2030-04-01', array( 'series' => $sid, 'recurrence' => array( 'rules' => array( array( 'type' => 'weekly', 'end' => array( 'type' => 'after', 'count' => 3 ) ) ) ) ) ) ) )->get_data()['id'];
$dates = Recurrence::occurrences( $root );
evft_ok( 'recurring: every date is in the series', 2 === count( $dates ) && array( $sid, $sid, $sid ) === array_map( array( Series::class, 'of' ), array_merge( array( $root ), $dates ) ) );
evft_ok( 'series: its events by start', array_merge( array( $one, $two, $root ), $dates ) === Series::events( $sid ) && 5 === $call( 'GET', '/admin/series/' . $sid )->get_data()['count'] );
$call( 'POST', '/admin/events/' . $root, array( 'details' => array( 'series' => 0, 'recurrence_scope' => 'all' ) ) );
evft_ok( 'recurring: out of the series, every date out', array( 0, 0, 0 ) === array_map( array( Series::class, 'of' ), array_merge( array( $root ), Recurrence::occurrences( $root ) ) ) );

// The event page.
$line = static function ( $id ) {
	ob_start();
	do_action( 'eventful_standalone_single_meta', $id );
	return (string) ob_get_clean();
};
$h = $line( $one );
evft_ok( 'event page: "show title" off: a link to the series, no title', false !== strpos( $h, 'eventful-single__series' ) && false !== strpos( $h, get_permalink( $sid ) ) && false === strpos( $h, 'Spring Course 2030' ), $h );
update_post_meta( $sid, Ids::eventful( 'SERIES_SHOW_TITLE' ), '1' );
evft_ok( 'event page: "show title" on: the series title', false !== strpos( $line( $one ), '>Spring Course 2030</a>' ) );
Series::set( $bad, $draft );
evft_ok( 'event page: nothing for a draft series or none', false === strpos( $line( $bad ), 'eventful-single__series' ) && false === strpos( $line( $root ), 'eventful-single__series' ) );

// The series page: its description, then its events.
global $wp_query, $wp_the_query;
$wp_query     = new WP_Query( array( 'post_type' => Ids::eventful( 'SERIES' ), 'p' => $sid ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
$wp_the_query = $wp_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
$wp_query->the_post();
$page = apply_filters( 'the_content', get_post_field( 'post_content', $sid ) );
evft_ok( 'series page: description, then upcoming events in order', false !== strpos( $page, 'Five evenings.' ) && strpos( $page, 'Five evenings.' ) < strpos( $page, 'eventful-series' ) && strpos( $page, 'Evening One' ) < strpos( $page, 'Evening Two' ) && false === strpos( $page, 'Weekly Lab' ), $page );
wp_reset_postdata();
$wp_query     = new WP_Query( array( 'p' => $one, 'post_type' => Ids::eventful( 'EVENT' ) ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
$wp_the_query = $wp_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
$wp_query->the_post();
evft_ok( 'other pages: no series list', false === strpos( apply_filters( 'the_content', 'x' ), 'eventful-series' ) );
wp_reset_query();

// Who may.
$sub = wp_insert_user( array( 'user_login' => 'evft-series-sub', 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
wp_set_current_user( $sub );
evft_ok( 'visitors and subscribers: no series routes', 403 === $call( 'GET', '/admin/series' )->get_status() && 403 === $call( 'POST', '/admin/series', array( 'title' => 'x' ) )->get_status() && 403 === $call( 'DELETE', '/admin/series/' . $sid )->get_status() );
wp_set_current_user( 0 );
evft_ok( 'logged out: 401', 401 === $call( 'GET', '/admin/series' )->get_status() );
wp_set_current_user( $me );
require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $sub );

// Delete: the series goes, its events stay, out of it.
$res = $call( 'DELETE', '/admin/series/' . $sid );
evft_ok( 'delete: the series goes; its events stay, out of it', 200 === $res->get_status() && null === get_post( $sid ) && 'publish' === get_post_status( $one ) && '' === get_post_meta( $one, Series::META, true ) && '' === get_post_meta( $two, Series::META, true ) );

// Clean up.
foreach ( array( $one, $two, $bad, $root ) as $id ) {
	foreach ( Recurrence::occurrences( $id, array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ) ) as $o ) {
		wp_delete_post( $o, true );
	}
	wp_delete_post( $id, true );
}
wp_delete_post( $draft, true );
wp_delete_post( $venue, true );
evft_ok( 'clean: no series left', 0 === (int) ( new WP_Query( array( 'post_type' => Ids::eventful( 'SERIES' ), 'post_status' => 'any', 'fields' => 'ids' ) ) )->found_posts );
evft_done( 'event series' );
