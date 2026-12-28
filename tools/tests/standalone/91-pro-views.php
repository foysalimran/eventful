<?php
/**
 * TEC Pro parity, steps 2–3: Eventful Pro's calendar views (Photo, Week, Map,
 * Summary) and the venue/organizer pages. Core: the view registry and the
 * hooks. Pro: addresses, templates, settings (hide weekends, photo grid,
 * week day format, mobile view, organizer contact), venue/organizer pages and
 * linked names. Free: none of it (the addresses 301, names are not linked).
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Format;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Router;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Single;
use ThemeAtelier\EventfulCore\Standalone\Frontend\View;
use ThemeAtelier\EventfulCore\Standalone\Settings;

$pro       = 'pro' === getenv( 'EVF_EDITION' );
$orig      = get_option( Settings::OPTION, false );
$orig_week = get_option( 'start_of_week' );
update_option( 'start_of_week', 1 );

$set = static function ( array $values ) {
	$prefixed = array();
	foreach ( $values as $k => $val ) {
		$prefixed[ Settings::PREFIX . $k ] = $val;
	}
	// Only these values (defaults for the rest): earlier tests leave settings behind.
	update_option( Settings::OPTION, $prefixed );
	Settings::flush();
};
$set( array( 'enabled_views' => array( 'list', 'month', 'day', 'photo', 'week', 'map', 'summary' ) ) );

// Registry.
$slugs = View::slugs();
evft_ok( $pro ? 'Pro registers photo, week, map, summary after the built-in views' : 'Free has only list, month, day', ( $pro ? array( 'list', 'month', 'day', 'photo', 'week', 'map', 'summary' ) : array( 'list', 'month', 'day' ) ) === $slugs, wp_json_encode( $slugs ) );
evft_ok( 'enabled views are limited to registered ones', ( $pro ? $slugs : array( 'list', 'month', 'day' ) ) === View::enabled_views() );
if ( $pro ) {
	evft_ok( 'kinds and labels', 'week' === View::kind_of( 'week' ) && 'list' === View::kind_of( 'photo' ) && 'Summary' === View::label( 'summary' ) );
}

// Addresses (rules as they are for these settings; init built them for earlier ones).
Router::rewrites();
flush_rewrite_rules( false );
$public = $GLOBALS['wp']->public_query_vars;
$parse  = static function ( $path ) use ( $public ) {
	$_SERVER['REQUEST_URI'] = $path;
	$wp                     = new WP();
	$wp->public_query_vars  = $public;
	$wp->parse_request();
	return $wp->query_vars;
};
$venue = wp_insert_post( array( 'post_type' => Ids::eventful( 'VENUE' ), 'post_title' => 'Views Hall', 'post_name' => 'views-hall', 'post_status' => 'publish', 'post_content' => 'About the hall.' ) );
update_post_meta( $venue, Ids::eventful( 'VENUE_ADDRESS' ), '1 Main St' );
update_post_meta( $venue, Ids::eventful( 'VENUE_CITY' ), 'Springfield' );
update_post_meta( $venue, Ids::eventful( 'VENUE_PHONE' ), '+1 555 0100' );
$org = wp_insert_post( array( 'post_type' => Ids::eventful( 'ORGANIZER' ), 'post_title' => 'Views Org', 'post_name' => 'views-org', 'post_status' => 'publish' ) );
update_post_meta( $org, Ids::eventful( 'ORGANIZER_PHONE' ), '555-0199' );
update_post_meta( $org, Ids::eventful( 'ORGANIZER_EMAIL' ), 'org@example.com' );
if ( $pro ) {
	$q = $parse( '/events/week/2030-01-09/' );
	evft_ok( '/events/week/{date}/ → week view', 'week' === ( $q['eventDisplay'] ?? '' ) && '2030-01-09' === ( $q['eventDate'] ?? '' ), wp_json_encode( $q ) );
	$q = $parse( '/events/summary/page/2/' );
	evft_ok( '/events/summary/page/2/ → summary page 2', 'summary' === ( $q['eventDisplay'] ?? '' ) && '2' === (string) ( $q['paged'] ?? '' ), wp_json_encode( $q ) );
	$q = $parse( '/events/category/music/photo/' );
	evft_ok( 'category + photo', 'photo' === ( $q['eventDisplay'] ?? '' ) && 'music' === ( $q[ Ids::eventful( 'CATEGORY' ) ] ?? '' ), wp_json_encode( $q ) );
	$q = $parse( '/venue/views-hall/' );
	evft_ok( '/venue/{slug}/ → the venue', Ids::eventful( 'VENUE' ) === ( $q['post_type'] ?? '' ) && empty( $q['eventful_legacy'] ), wp_json_encode( $q ) );
	$q = $parse( '/organizer/views-org/' );
	evft_ok( '/organizer/{slug}/ → the organizer', Ids::eventful( 'ORGANIZER' ) === ( $q['post_type'] ?? '' ) && empty( $q['eventful_legacy'] ), wp_json_encode( $q ) );
	evft_ok( 'venue and organizer permalinks', home_url( '/venue/views-hall/' ) === get_permalink( $venue ) && home_url( '/organizer/views-org/' ) === get_permalink( $org ) );
} else {
	foreach ( array( '/events/week/', '/events/photo/', '/venue/views-hall/', '/organizer/views-org/' ) as $path ) {
		$q = $parse( $path );
		evft_ok( "Free: {$path} → 301", ! empty( $q['eventful_legacy'] ), wp_json_encode( $q ) );
	}
	evft_ok( 'Free: venues/organizers stay private', ! is_post_type_viewable( Ids::eventful( 'VENUE' ) ) && ! is_post_type_viewable( Ids::eventful( 'ORGANIZER' ) ) );
}
evft_ok( 'rewrite hash stored (flush when the rules change)', 32 === strlen( (string) get_option( 'eventful_rewrite_rules_hash' ) ) );

// Events: Wed 9 Jan 2030 (venue, organizer), Sat 12 Jan (no venue), Fri 18 Jan.
$mk = static function ( $title, $start, $end, array $more = array() ) {
	$id = wp_insert_post( array( 'post_type' => Ids::EVENT(), 'post_title' => $title, 'post_status' => 'publish' ) );
	Event_Writer::save( $id, array_merge( array( 'start' => $start, 'end' => $end ), $more ) );
	return $id;
};
$e1 = $mk( 'Views Wednesday', '2030-01-09 10:00:00', '2030-01-09 12:00:00', array( 'venue_id' => $venue, 'organizer_ids' => array( $org ) ) );
$e2 = $mk( 'Views Saturday', '2030-01-12 18:00:00', '2030-01-12 19:00:00' );
$e3 = $mk( 'Views Next Friday', '2030-01-18 09:00:00', '2030-01-18 10:00:00', array( 'venue_id' => $venue ) );

$render = static function ( $slug, $date = '' ) {
	$v       = new View();
	$v->slug = $slug;
	$v->date = $date;
	Router::set_view( $v );
	$html = Router::view_html();
	Router::set_view( null );
	return array( $v, $html );
};

if ( $pro ) {
	// Week.
	list( $v, $h ) = $render( 'week', '2030-01-09' );
	$days          = wp_list_pluck( array_map( static function ( $d ) { return array( 'd' => $d ); }, $v->week_days() ), 'd' );
	evft_ok( 'week: Monday to Sunday around the date (start of week = Monday)', '2030-01-07' === reset( $days ) && '2030-01-13' === end( $days ) && 7 === count( $days ), wp_json_encode( $days ) );
	evft_ok( 'week: this week\'s events only', false !== strpos( $h, 'Views Wednesday' ) && false !== strpos( $h, 'Views Saturday' ) && false === strpos( $h, 'Views Next Friday' ) );
	evft_ok( 'week: heading is a range; previous/next week links', false !== strpos( $h, 'eventful-week' ) && false !== strpos( $h, '/events/week/2030-01-02/' ) && false !== strpos( $h, '/events/week/2030-01-16/' ) );
	evft_ok( 'week: default day format "D jS"', false !== strpos( $h, 'Wed 9th' ) );
	$set( array( 'enabled_views' => $slugs, 'week_hide_weekends' => true, 'week_day_format' => 'l j' ) );
	list( , $h ) = $render( 'week', '2030-01-09' );
	evft_ok( 'week: hide weekends drops Saturday and its event; day format setting', false === strpos( $h, 'Views Saturday' ) && false !== strpos( $h, 'Wednesday 9' ) && false === strpos( $h, 'Sunday 13' ), '' );
	evft_ok( 'week: five day columns', false !== strpos( $h, '--eventful-week-days:5' ) || false !== strpos( $h, '--eventful-week-days: 5' ) );

	// Photo.
	list( , $h ) = $render( 'photo' );
	evft_ok( 'photo: cards, no grid class by default', false !== strpos( $h, 'eventful-photo' ) && false !== strpos( $h, 'Views Wednesday' ) && false === strpos( $h, 'eventful-photo--grid' ) );
	$set( array( 'enabled_views' => $slugs, 'photo_grid' => true ) );
	list( , $h ) = $render( 'photo' );
	evft_ok( 'photo: grid setting', false !== strpos( $h, 'eventful-photo--grid' ) );

	// Summary.
	list( , $h ) = $render( 'summary' );
	evft_ok( 'summary: month separator and rows', false !== strpos( $h, 'eventful-events__month-separator' ) && false !== strpos( $h, 'Views Next Friday' ) );
	$set( array( 'enabled_views' => $slugs, 'hide_end_time' => array( 'summary' ) ) );
	list( , $h ) = $render( 'summary' );
	evft_ok( 'summary: "remove end time" applies', false === strpos( $h, '12:00 pm' ) && false !== strpos( $h, '10:00 am' ), '' );

	// Map.
	$set( array( 'enabled_views' => $slugs, 'embed_maps' => true ) );
	list( , $h ) = $render( 'map' );
	evft_ok( 'map: frame shows the first venue, list has map buttons and directions', false !== strpos( $h, 'id="eventful-map-frame"' ) && false !== strpos( $h, 'data-map=' ) && false !== strpos( $h, 'Springfield' ) );

	// Settings screen and sanitizing.
	$sections = ThemeAtelier\EventfulCore\Standalone\Admin\Settings_Section::sections();
	$ids      = array();
	array_walk_recursive( $sections, static function ( $val, $key ) use ( &$ids ) {
		if ( 'id' === $key && is_string( $val ) ) {
			$ids[] = $val;
		}
	} );
	foreach ( array( 'mobile_default_view', 'week_hide_weekends', 'photo_grid', 'week_day_format', 'organizer_phone_event', 'organizer_email_page' ) as $k ) {
		evft_ok( "settings field ev_{$k}", in_array( Settings::PREFIX . $k, $ids, true ) );
	}
	$clean = Settings::sanitize( array( 'mobile_default_view' => 'bogus', 'week_day_format' => '<b>D</b>' ) );
	evft_ok( 'sanitize: unknown mobile view → default; day format cleaned', 'default' === $clean['mobile_default_view'] && 'D' === $clean['week_day_format'], wp_json_encode( array_intersect_key( $clean, array_flip( array( 'mobile_default_view', 'week_day_format' ) ) ) ) );
}

// Venue / organizer names on the single event.
$set( array( 'enabled_views' => $slugs ) );
$html = Single::render( get_post( $e1 ), '<p>Body</p>' );
if ( $pro ) {
	evft_ok( 'single: venue and organizer names link to their pages', false !== strpos( $html, '<a href="' . get_permalink( $venue ) . '">Views Hall</a>' ) && false !== strpos( $html, '<a href="' . get_permalink( $org ) . '">Views Org</a>' ) );
	evft_ok( 'single: organizer phone and email shown by default', false !== strpos( $html, '555-0199' ) && false !== strpos( $html, 'mailto:' ) );
	$set( array( 'enabled_views' => $slugs, 'organizer_phone_event' => false, 'organizer_email_event' => false ) );
	$html = Single::render( get_post( $e1 ), '<p>Body</p>' );
	evft_ok( 'single: organizer phone/email hidden by the settings', false === strpos( $html, '555-0199' ) && false === strpos( $html, 'mailto:' ) );
	evft_ok( 'layouts: venue_link links the venue', false !== strpos( (string) ThemeAtelier\EventfulCore\Events::venue_link( $e1 ), get_permalink( $venue ) ) );

	// Venue page.
	$set( array( 'enabled_views' => $slugs, 'embed_maps' => true, 'organizer_email_page' => false ) );
	$h = ThemeAtelier\EventfulPro\Calendar\Linked::render( get_post( $venue ), '<p>About the hall.</p>' );
	evft_ok( 'venue page: address, directions, phone, map, content', false !== strpos( $h, 'Springfield' ) && false !== strpos( $h, 'Get directions' ) && false !== strpos( $h, 'tel:+15550100' ) && false !== strpos( $h, '<iframe' ) && false !== strpos( $h, 'About the hall.' ) );
	evft_ok( 'venue page: only its events', false !== strpos( $h, 'Upcoming events at Views Hall' ) && false !== strpos( $h, 'Views Wednesday' ) && false !== strpos( $h, 'Views Next Friday' ) && false === strpos( $h, 'Views Saturday' ) );
	$h = ThemeAtelier\EventfulPro\Calendar\Linked::render( get_post( $org ), '' );
	evft_ok( 'organizer page: its events; email hidden by the setting', false !== strpos( $h, 'Upcoming events from Views Org' ) && false !== strpos( $h, 'Views Wednesday' ) && false === strpos( $h, 'Views Next Friday' ) && false !== strpos( $h, '555-0199' ) && false === strpos( $h, 'mailto:' ) );
	$h = ThemeAtelier\EventfulPro\Calendar\Linked::render( get_post( $org ), '', 1, true );
	evft_ok( 'organizer page: past events (none yet)', false !== strpos( $h, 'Past events from Views Org' ) && false === strpos( $h, 'Views Wednesday' ) );
	evft_ok( 'linked URL only for published venues', '' === Format::linked_url( $e1 ) );
} else {
	evft_ok( 'Free single: names not linked, contact shown', false === strpos( $html, '/venue/' ) && false !== strpos( $html, '>Views Hall<' ) && false !== strpos( $html, '555-0199' ) );
	evft_ok( 'Free: no linked URL', '' === Format::linked_url( $venue ) );
}

foreach ( array( $e1, $e2, $e3, $venue, $org ) as $id ) {
	wp_delete_post( $id, true );
}
false === $orig ? delete_option( Settings::OPTION ) : update_option( Settings::OPTION, $orig );
update_option( 'start_of_week', $orig_week );
Settings::flush();
flush_rewrite_rules( false );
evft_done( 'pro views and pages' );
