<?php
/**
 * D-53: the admin REST API behind the React screens (Records_Rest):
 * events, venues, organizers, categories and tags; lists with filters,
 * create / read / update / trash / restore / delete, bulk actions, duplicate,
 * inline venue and organizer, lookups, and the `eventful_details` field the
 * block editor panel saves through. Capabilities per role (subscriber,
 * author, editor, administrator).
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;

$st             = Mode::state();
$st['provider'] = Mode::STANDALONE;
update_option( Mode::OPTION, $st );
wp_cache_flush();

// Routes are registered on rest_api_init; make sure they are fresh.
global $wp_rest_server;
$wp_rest_server = null;
rest_get_server();

$admin = get_user_by( 'login', 'evfsnap' )->ID;
$user  = static function ( $role ) {
	$login = 'evf_' . $role;
	$u     = get_user_by( 'login', $login );
	return $u ? $u->ID : wp_insert_user( array( 'user_login' => $login, 'user_pass' => wp_generate_password(), 'role' => $role, 'user_email' => $login . '@example.invalid' ) );
};
$call = static function ( $method, $route, array $params = array(), $as = 0 ) use ( $admin ) {
	wp_set_current_user( $as ? $as : $admin );
	$req = new WP_REST_Request( $method, '/eventful/v1/admin' . $route );
	foreach ( $params as $k => $v ) {
		$req->set_param( $k, $v );
	}
	$res = rest_do_request( $req );
	return array( $res->get_status(), $res->get_data() );
};

foreach ( get_posts( array( 'post_type' => array( Ids::eventful( 'EVENT' ), Ids::eventful( 'VENUE' ), Ids::eventful( 'ORGANIZER' ) ), 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $old ) {
	wp_delete_post( $old, true );
}

// ── Routes exist only in Standalone ────────────────────────────────────────
$routes = rest_get_server()->get_routes();
evft_ok( 'admin routes registered', isset( $routes['/eventful/v1/admin/events'], $routes['/eventful/v1/admin/venues'], $routes['/eventful/v1/admin/organizers'], $routes['/eventful/v1/admin/categories'], $routes['/eventful/v1/admin/tags'], $routes['/eventful/v1/admin/lookups'], $routes['/eventful/v1/admin/mode'] ) );

// ── Capabilities ───────────────────────────────────────────────────────────
$sub    = $user( 'subscriber' );
$author = $user( 'author' );
$editor = $user( 'editor' );
list( $code ) = $call( 'GET', '/events', array(), $sub );
evft_ok( 'subscriber: event list refused', in_array( $code, array( 401, 403 ), true ), (string) $code );
list( $code ) = $call( 'POST', '/events', array( 'title' => 'Nope' ), $sub );
evft_ok( 'subscriber: create refused', in_array( $code, array( 401, 403 ), true ), (string) $code );
list( $code ) = $call( 'GET', '/mode', array(), $editor );
evft_ok( 'editor: Calendar Mode refused (manage_options)', in_array( $code, array( 401, 403 ), true ), (string) $code );
list( $code ) = $call( 'POST', '/mode/tec', array( 'action' => 'activate' ), $editor );
evft_ok( 'editor: activating The Events Calendar refused', in_array( $code, array( 401, 403 ), true ), (string) $code );
list( $code, $lk ) = $call( 'GET', '/lookups', array(), $editor );
evft_ok( 'editor: lookups', 200 === $code && isset( $lk['venues'], $lk['timezones'], $lk['site_timezone'] ) && $lk['can_publish'], (string) $code );

// ── Venues and organizers ──────────────────────────────────────────────────
list( $code, $v ) = $call( 'POST', '/venues', array( 'title' => 'Main Hall', 'status' => 'publish', 'fields' => array( 'address' => '1 Road', 'city' => 'Dhaka', 'country' => 'Bangladesh', 'url' => 'https://example.org/hall', 'phone' => '+880 1' ) ) );
evft_ok( 'venue created with its fields', 200 === $code && 'Main Hall' === $v['title'] && 'Dhaka' === $v['fields']['city'] && 'publish' === $v['status'], wp_json_encode( $v ) );
$venue = (int) $v['id'];
list( $code, $v ) = $call( 'POST', "/venues/{$venue}", array( 'fields' => array( 'city' => 'Chattogram' ) ) );
evft_ok( 'venue: partial update keeps the other fields', 200 === $code && 'Chattogram' === $v['fields']['city'] && '1 Road' === $v['fields']['address'] );
list( $code, $o ) = $call( 'POST', '/organizers', array( 'title' => 'Ada <b>Org</b>', 'status' => 'publish', 'fields' => array( 'email' => 'ada@example.invalid', 'website' => 'javascript:alert(1)' ) ) );
evft_ok( 'organizer created; title and URL sanitized', 200 === $code && 'Ada Org' === $o['title'] && 'ada@example.invalid' === $o['fields']['email'] && false === strpos( (string) $o['fields']['website'], 'javascript' ), wp_json_encode( $o ) );
$org = (int) $o['id'];
list( $code ) = $call( 'POST', '/venues', array( 'title' => '' ) );
evft_ok( 'venue without a title refused (400)', 400 === $code );

// ── Events ─────────────────────────────────────────────────────────────────
$details = array(
	'start_date'    => '2031-03-10',
	'start_time'    => '09:30',
	'end_date'      => '2031-03-10',
	'end_time'      => '17:00',
	'timezone'      => 'Asia/Dhaka',
	'cost'          => '25',
	'url'           => 'https://example.org/e',
	'venue_id'      => $venue,
	'organizer_ids' => array( $org ),
	'featured'      => true,
	'status'        => 'postponed',
	'status_reason' => 'Rain',
);
list( $code, $cat ) = $call( 'POST', '/categories', array( 'name' => 'Workshops', 'description' => 'Hands-on' ) );
evft_ok( 'category created', 200 === $code && 'Workshops' === $cat['name'] && 'workshops' === $cat['slug'], wp_json_encode( $cat ) );
list( $code, $child ) = $call( 'POST', '/categories', array( 'name' => 'Kids', 'parent' => $cat['id'] ) );
evft_ok( 'child category', 200 === $code && (int) $cat['id'] === $child['parent'] );
list( $code ) = $call( 'POST', '/categories/' . $cat['id'], array( 'parent' => $cat['id'] ) );
evft_ok( 'a category cannot be its own parent (400)', 400 === $code );

list( $code, $e ) = $call( 'POST', '/events', array( 'title' => 'Spring Workshop', 'status' => 'publish', 'excerpt' => 'Short', 'details' => $details, 'categories' => array( $cat['id'] ), 'tags' => array( 'hands-on', 'spring' ) ) );
evft_ok( 'event created', 200 === $code && 'Spring Workshop' === $e['title'] && 'publish' === $e['status'], wp_json_encode( $e ) );
evft_ok( 'event created with its summary (excerpt)', 'Short' === $e['excerpt'] && 'Short' === get_post( (int) $e['id'] )->post_excerpt );
$ev = (int) $e['id'];
$d  = $e['details'];
evft_ok( 'event details round trip', '2031-03-10' === $d['start_date'] && '09:30' === $d['start_time'] && '17:00' === $d['end_time'] && 'Asia/Dhaka' === $d['timezone'] && '25' === $d['cost'] && $venue === $d['venue_id'] && array( $org ) === $d['organizer_ids'] && true === $d['featured'] && 'postponed' === $d['status'] && 'Rain' === $d['status_reason'], wp_json_encode( $d ) );
evft_ok( 'event: UTC dates written by Event_Writer', '2031-03-10 03:30:00' === get_post_meta( $ev, Ids::eventful( 'META_START_UTC' ), true ) && '2031-03-10 11:00:00' === get_post_meta( $ev, Ids::eventful( 'META_END_UTC' ), true ) );
evft_ok( 'event: categories and tags', array( (int) $cat['id'] ) === $e['categories'] && 2 === count( $e['tags'] ) );

list( $code ) = $call( 'POST', "/events/{$ev}", array( 'details' => array( 'end_date' => '2031-03-09' ) ) );
evft_ok( 'end before start refused (400) and nothing saved', 400 === $code && '2031-03-10 17:00:00' === get_post_meta( $ev, Ids::eventful( 'META_END' ), true ), (string) $code );
list( $code ) = $call( 'POST', "/events/{$ev}", array( 'details' => array( 'start_date' => 'soon' ) ) );
evft_ok( 'bad start date refused (400)', 400 === $code );

list( $code, $e2 ) = $call( 'POST', "/events/{$ev}", array( 'details' => array( 'all_day' => true, 'new_venue' => array( 'name' => 'Pop-up Tent' ), 'new_organizer' => array( 'name' => 'New Org', 'email' => 'n@example.invalid' ) ) ) );
$nv = (int) $e2['details']['venue_id'];
evft_ok( 'inline venue and organizer created and linked', 200 === $code && $nv && $venue !== $nv && 'Pop-up Tent' === get_the_title( $nv ) && 2 === count( $e2['details']['organizer_ids'] ) && true === $e2['details']['all_day'], wp_json_encode( $e2['details'] ) );
evft_ok( 'partial update kept the other details', 'Asia/Dhaka' === $e2['details']['timezone'] && '25' === $e2['details']['cost'] );

// Lists and filters.
$e3 = $call( 'POST', '/events', array( 'title' => 'Old Meetup', 'status' => 'publish', 'details' => array( 'start_date' => '2020-01-05', 'start_time' => '10:00', 'end_date' => '2020-01-05', 'end_time' => '11:00' ) ) )[1];
$e4 = $call( 'POST', '/events', array( 'title' => 'Draft Idea' ) )[1];
evft_ok( 'a new event without status is a draft with dates', 'draft' === $e4['status'] && '' !== get_post_meta( $e4['id'], Ids::eventful( 'META_START' ), true ) );
list( $code, $l ) = $call( 'GET', '/events', array() );
evft_ok( 'event list: all three, counts per status', 200 === $code && 3 === $l['total'] && 3 === $l['counts']['all'] && 2 === $l['counts']['publish'] && 1 === $l['counts']['draft'], wp_json_encode( $l['counts'] ) );
$row = null;
foreach ( $l['items'] as $it ) {
	if ( $ev === $it['id'] ) {
		$row = $it;
	}
}
evft_ok( 'event row: date line, venue, categories, badges', $row && '' !== $row['when'] && 'Pop-up Tent' === $row['venue']['title'] && array( 'Workshops' ) === $row['categories'] && $row['featured'] && 'postponed' === $row['event_status'], wp_json_encode( $row ) );
$titles = static function ( $l ) {
	return wp_list_pluck( $l['items'], 'title' );
};
evft_ok( 'filter: upcoming', array( 'Spring Workshop' ) === array_values( array_diff( $titles( $call( 'GET', '/events', array( 'when' => 'upcoming', 'status' => 'publish' ) )[1] ), array() ) ) );
evft_ok( 'filter: past', array( 'Old Meetup' ) === $titles( $call( 'GET', '/events', array( 'when' => 'past' ) )[1] ) );
evft_ok( 'filter: category', array( 'Spring Workshop' ) === $titles( $call( 'GET', '/events', array( 'category' => $cat['id'] ) )[1] ) );
evft_ok( 'filter: venue', array( 'Spring Workshop' ) === $titles( $call( 'GET', '/events', array( 'venue' => $nv ) )[1] ) );
evft_ok( 'filter: organizer', array( 'Spring Workshop' ) === $titles( $call( 'GET', '/events', array( 'organizer' => $org ) )[1] ) );
evft_ok( 'filter: featured', array( 'Spring Workshop' ) === $titles( $call( 'GET', '/events', array( 'featured' => 1 ) )[1] ) );
evft_ok( 'search', array( 'Old Meetup' ) === $titles( $call( 'GET', '/events', array( 'search' => 'Meetup' ) )[1] ) );
evft_ok( 'paging', 1 === count( $call( 'GET', '/events', array( 'per_page' => 1, 'page' => 2 ) )[1]['items'] ) );
$vl = $call( 'GET', '/venues', array() )[1];
$counts = wp_list_pluck( $vl['items'], 'events', 'title' );
evft_ok( 'venue list: event counts', 1 === $counts['Pop-up Tent'] && 0 === $counts['Main Hall'], wp_json_encode( $counts ) );

// Duplicate.
list( $code, $dup ) = $call( 'POST', "/events/{$ev}/duplicate" );
$dd = $code === 200 ? $call( 'GET', '/events/' . $dup['id'] )[1] : array();
evft_ok( 'duplicate: a draft copy with the same details', 200 === $code && 'draft' === $dd['status'] && $dd['details']['venue_id'] === $nv && $dd['details']['start_date'] === '2031-03-10', wp_json_encode( $dup ) );

// Author: own events only, no publishing of others'.
list( $code, $ae ) = $call( 'POST', '/events', array( 'title' => 'Author event', 'status' => 'publish' ), $author );
evft_ok( 'author: creates and publishes own event', 200 === $code && 'publish' === $ae['status'], (string) $code );
list( $code ) = $call( 'POST', "/events/{$ev}", array( 'title' => 'Hijack' ), $author );
evft_ok( "author: can't edit someone else's event", in_array( $code, array( 401, 403 ), true ) && 'Spring Workshop' === get_the_title( $ev ), (string) $code );
list( $code ) = $call( 'DELETE', "/events/{$ev}", array(), $author );
evft_ok( "author: can't trash someone else's event", in_array( $code, array( 401, 403 ), true ) && 'publish' === get_post_status( $ev ) );
list( $code, $b ) = $call( 'POST', '/events/bulk', array( 'action' => 'trash', 'ids' => array( $ev, $ae['id'] ) ), $author );
evft_ok( 'author: bulk trash only touches own events', 200 === $code && 1 === $b['affected'] && 'publish' === get_post_status( $ev ) && 'trash' === get_post_status( $ae['id'] ) );

// Wrong kind.
list( $code ) = $call( 'GET', "/venues/{$ev}" );
evft_ok( 'an event ID on the venue route is refused', in_array( $code, array( 401, 403, 404 ), true ), (string) $code );

// Trash / restore / delete.
list( $code ) = $call( 'DELETE', "/events/{$ev}" );
evft_ok( 'delete without force trashes', 200 === $code && 'trash' === get_post_status( $ev ) );
list( $code, $b ) = $call( 'POST', '/events/bulk', array( 'action' => 'restore', 'ids' => array( $ev ) ) );
evft_ok( 'bulk restore', 1 === $b['affected'] && 'trash' !== get_post_status( $ev ) );
list( $code, $b ) = $call( 'POST', '/events/bulk', array( 'action' => 'publish', 'ids' => array( $e4['id'] ) ) );
evft_ok( 'bulk publish', 1 === $b['affected'] && 'publish' === get_post_status( $e4['id'] ) );
list( $code ) = $call( 'POST', '/events/bulk', array( 'action' => 'explode', 'ids' => array( $ev ) ) );
evft_ok( 'unknown bulk action refused (400)', 400 === $code );
list( $code, $b ) = $call( 'POST', '/events/bulk', array( 'action' => 'delete', 'ids' => array( $e3['id'] ) ) );
evft_ok( 'bulk delete for good', 1 === $b['affected'] && ! get_post( $e3['id'] ) );

// Tags and terms.
list( $code, $tags ) = $call( 'GET', '/tags', array( 'search' => 'spring' ) );
evft_ok( 'tags list counts events', 200 === $code && 1 === count( $tags['items'] ) && $tags['items'][0]['count'] >= 1 );
list( $code, $t ) = $call( 'POST', '/tags/' . $tags['items'][0]['id'], array( 'name' => 'Springtime' ) );
evft_ok( 'tag renamed', 200 === $code && 'Springtime' === $t['name'] );
list( $code ) = $call( 'DELETE', '/categories/' . $child['id'] );
evft_ok( 'category deleted', 200 === $code && ! term_exists( (int) $child['id'], Ids::eventful( 'CATEGORY' ) ) );
list( $code ) = $call( 'POST', '/categories', array( 'name' => 'Nope' ), $author );
evft_ok( 'author: cannot create categories', in_array( $code, array( 401, 403 ), true ), (string) $code );

// ── The block editor's field ───────────────────────────────────────────────
wp_set_current_user( $admin );
$type = get_post_type_object( Ids::eventful( 'EVENT' ) );
$base = $type->rest_base ? $type->rest_base : $type->name;
$req  = new WP_REST_Request( 'GET', "/wp/v2/{$base}/{$ev}" );
$req->set_param( 'context', 'edit' );
$res = rest_do_request( $req );
evft_ok( 'eventful_details on the core route (edit context)', 200 === $res->get_status() && isset( $res->get_data()['eventful_details']['start_date'] ), (string) $res->get_status() );
$req = new WP_REST_Request( 'POST', "/wp/v2/{$base}/{$ev}" );
$req->set_param( 'eventful_details', array( 'cost' => '40', 'sticky' => true ) );
$res = rest_do_request( $req );
evft_ok( 'the panel saves through the core route', 200 === $res->get_status() && '40' === get_post_meta( $ev, Ids::eventful( 'META_COST' ), true ) && -1 === (int) get_post_field( 'menu_order', $ev ), (string) $res->get_status() );
$req = new WP_REST_Request( 'POST', "/wp/v2/{$base}/{$ev}" );
$req->set_param( 'eventful_details', array( 'end_date' => '2001-01-01' ) );
$res = rest_do_request( $req );
evft_ok( 'the core route refuses an end before the start', 400 === $res->get_status(), (string) $res->get_status() );

// ── TEC mode: the routes are not there ─────────────────────────────────────
$st['provider'] = Mode::TEC;
update_option( Mode::OPTION, $st );
wp_cache_flush();
$wp_rest_server = null;
$routes         = rest_get_server()->get_routes();
evft_ok( 'TEC mode: record routes not registered, Calendar Mode still is', ! isset( $routes['/eventful/v1/admin/events'] ) && isset( $routes['/eventful/v1/admin/mode'] ) );
$st['provider'] = Mode::STANDALONE;
update_option( Mode::OPTION, $st );
wp_cache_flush();
$wp_rest_server = null;

foreach ( get_posts( array( 'post_type' => array( Ids::eventful( 'EVENT' ), Ids::eventful( 'VENUE' ), Ids::eventful( 'ORGANIZER' ) ), 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $old ) {
	wp_delete_post( $old, true );
}
foreach ( array( $sub, $author, $editor ) as $u ) {
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $u );
}
evft_done( 'standalone/75-admin-rest (' . getenv( 'EVF_EDITION' ) . ')' );
