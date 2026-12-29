<?php
/**
 * 5.7: iCal export (RFC 5545), calendar links, REST API (eventful/v1).
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Calendar_Links;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Ical;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Router;
use ThemeAtelier\EventfulCore\Standalone\Frontend\View;

foreach ( get_posts( array( 'post_type' => array( Ids::EVENT(), Ids::VENUE(), Ids::ORGANIZER() ), 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $old ) {
	wp_delete_post( $old, true );
}
$cat = term_exists( 'music', Ids::CATEGORY() );
$cat = (int) ( $cat ? $cat['term_id'] : wp_insert_term( 'Music', Ids::CATEGORY(), array( 'slug' => 'music' ) )['term_id'] );
$venue = wp_insert_post( array( 'post_type' => Ids::VENUE(), 'post_title' => 'Town Hall', 'post_status' => 'publish' ) );
update_post_meta( $venue, Ids::VENUE_CITY(), 'Boston' );
$org = wp_insert_post( array( 'post_type' => Ids::ORGANIZER(), 'post_title' => 'Org, "Co"', 'post_status' => 'publish' ) );
update_post_meta( $org, Ids::ORGANIZER_EMAIL(), 'org@example.invalid' );
$mk = static function ( $title, $start, $end, array $extra = array(), $content = '' ) {
	$id = wp_insert_post( array( 'post_type' => Ids::EVENT(), 'post_title' => $title, 'post_status' => 'publish', 'post_content' => $content ) );
	Event_Writer::save( $id, array_merge( array( 'start' => $start, 'end' => $end, 'timezone' => 'America/New_York' ), $extra ) );
	return $id;
};
$long = str_repeat( 'Ünïcode text; with, commas ', 8 ) . "\nSecond line";
$jazz = $mk( 'Jazz; Night, Live', '2030-05-01 19:00:00', '2030-05-01 22:00:00', array( 'venue_id' => $venue, 'organizer_ids' => array( $org ), 'cost' => '10-20', 'featured' => true ), $long );
$fair = $mk( 'Fair', '2030-05-03 00:00:00', '2030-05-04 23:59:59', array( 'all_day' => true, 'status' => 'canceled' ) );
$june = $mk( 'June Gig', '2030-06-10 20:00:00', '2030-06-10 23:00:00' );
$old  = $mk( 'Old', '2020-01-01 10:00:00', '2020-01-01 11:00:00' );
wp_set_object_terms( $jazz, array( $cat ), Ids::CATEGORY() );
wp_set_object_terms( $jazz, array( 'live' ), Ids::TAG() );

// iCal.
$ics = Ical::build( array( get_post( $jazz ), get_post( $fair ) ) );
$lines = explode( "\r\n", rtrim( $ics, "\r\n" ) );
evft_ok( 'VCALENDAR wrapper, CRLF', 'BEGIN:VCALENDAR' === $lines[0] && 'END:VCALENDAR' === end( $lines ) && false === strpos( str_replace( "\r\n", '', $ics ), "\n" ) );
$too_long = array_filter( $lines, static function ( $l ) {
	return strlen( $l ) > 75;
} );
evft_ok( 'lines folded at 75 octets', ! $too_long, (string) reset( $too_long ) );
$unfolded = str_replace( "\r\n ", '', $ics );
evft_ok( 'folding keeps UTF-8 intact', false !== strpos( $unfolded, 'Ünïcode text\; with\, commas' ) && mb_check_encoding( $ics, 'UTF-8' ) );
$secret = $mk( 'Members Night', '2030-05-05 19:00:00', '2030-05-05 21:00:00', array(), 'SECRET-BODY-TEXT for members only' );
wp_update_post( array( 'ID' => $secret, 'post_password' => 'pw' ) );
$sics = str_replace( "\r\n ", '', Ical::build( array( get_post( $secret ) ) ) );
evft_ok( 'password-protected event: title and dates, no description (security review)', false !== strpos( $sics, 'SUMMARY:' ) && false !== strpos( $sics, 'DTSTART:' ) && false === strpos( $sics, 'SECRET-BODY-TEXT' ) && false === strpos( $sics, 'DESCRIPTION:' ), $sics );
wp_delete_post( $secret, true );
evft_ok( 'timed event in UTC', false !== strpos( $unfolded, "DTSTART:20300501T230000Z\r\nDTEND:20300502T020000Z" ) );
evft_ok( 'all-day event: DATE values, exclusive end', false !== strpos( $unfolded, "DTSTART;VALUE=DATE:20300503\r\nDTEND;VALUE=DATE:20300505" ) );
evft_ok( 'TEXT escaping (; , newline)', false !== strpos( $unfolded, 'SUMMARY:Jazz\; Night\, Live' ) && false !== strpos( $unfolded, '\nSecond line' ) );
evft_ok( 'location, categories, organizer', false !== strpos( $unfolded, 'LOCATION:Town Hall\, Boston' ) && false !== strpos( $unfolded, 'CATEGORIES:Music' ) && false !== strpos( $unfolded, 'ORGANIZER;CN="Org, Co":mailto:org@example.invalid' ) );
evft_ok( 'canceled → STATUS:CANCELLED', 1 === substr_count( $unfolded, 'STATUS:CANCELLED' ) );
evft_ok( 'stable UID per event', 1 === preg_match_all( '/^UID:' . $jazz . '-\d+-\d+@/m', $unfolded ) );

$view       = new View();
$view->slug = 'month';
$view->date = '2030-05';
evft_ok( 'month feed = whole month', array( $jazz, $fair ) === wp_list_pluck( Ical::events_for_view( $view ), 'ID' ) );
$view       = new View();
evft_ok( 'list feed = upcoming', array( $jazz, $fair, $june ) === wp_list_pluck( Ical::events_for_view( $view ), 'ID' ) );
$view->past = true;
evft_ok( 'past list feed', array( $old ) === wp_list_pluck( Ical::events_for_view( $view ), 'ID' ) );
$view           = new View();
$view->category = get_term( $cat, Ids::CATEGORY() );
evft_ok( 'category feed', array( $jazz ) === wp_list_pluck( Ical::events_for_view( $view ), 'ID' ) );

// Calendar links.
$g = Calendar_Links::google( $jazz );
evft_ok( 'Google Calendar link', 0 === strpos( $g, 'https://www.google.com/calendar/event?action=TEMPLATE' ) && false !== strpos( $g, 'dates=20300501T230000Z/20300502T020000Z' ) && false !== strpos( $g, 'ctz=America/New_York' ), $g );
// Google ignores an offset as a time zone and then takes the visitor's own, so times are in UTC and only names are sent.
foreach ( array( 'UTC+0' => '20300501T190000Z/20300501T220000Z', 'UTC+6' => '20300501T130000Z/20300501T160000Z', 'UTC-5.5' => '20300502T003000Z/20300502T033000Z', 'Asia/Kolkata' => '20300501T133000Z/20300501T163000Z' ) as $zone => $want ) {
	$z = $mk( 'Zone', '2030-05-01 19:00:00', '2030-05-01 22:00:00', array( 'timezone' => $zone ) );
	$g = Calendar_Links::google( $z );
	evft_ok( "Google link, $zone: the right moment, a time zone only by name", false !== strpos( $g, "dates=$want&" ) && ( false !== strpos( $zone, '/' ) ? false !== strpos( $g, "ctz=$zone&" ) : false === strpos( $g, 'ctz=' ) ), $g );
	wp_delete_post( $z, true );
}
$g = Calendar_Links::google( $fair );
evft_ok( 'Google link, all-day event: dates without times, exclusive end', false !== strpos( $g, 'dates=20300503/20300505&' ) && false === strpos( $g, 'ctz=' ), $g );
$blocks = $mk( 'Fish & Chips’ Night', '2030-05-01 19:00:00', '2030-05-01 22:00:00', array(), "<!-- wp:paragraph -->\n<p>First &amp; best.</p>\n<!-- /wp:paragraph -->\n\n<!-- wp:paragraph -->\n<p>Second [gallery] part.</p>\n<!-- /wp:paragraph -->\n<p>" . str_repeat( 'word ', 400 ) . '</p>' );
parse_str( (string) wp_parse_url( Calendar_Links::google( $blocks ), PHP_URL_QUERY ), $q );
evft_ok( 'Google link: plain title and details, no block code, at most 1000 characters', 'Fish & Chips’ Night' === $q['text'] && 0 === strpos( $q['details'], 'First & best. Second part. word' ) && mb_strlen( $q['details'] ) <= 1000, wp_json_encode( $q ) );
wp_update_post( array( 'ID' => $blocks, 'post_password' => 'pw' ) );
evft_ok( 'password-protected event: no text in the Google and Outlook links', false === strpos( Calendar_Links::google( $blocks ) . Calendar_Links::outlook( $blocks ), 'best' ) );
wp_delete_post( $blocks, true );
evft_ok( 'single iCal link', false !== strpos( Calendar_Links::ical( $jazz ), 'ical=1' ) );
evft_ok( 'Outlook links', 0 === strpos( Calendar_Links::outlook( $jazz, 'office' ), 'https://outlook.office.com/' ) && 0 === strpos( Calendar_Links::outlook( $jazz, 'live' ), 'https://outlook.live.com/' ) );

// REST.
wp_set_current_user( 0 ); // Public API.
$rest = static function ( $route, array $params = array() ) {
	$req = new WP_REST_Request( 'GET', '/eventful/v1' . $route );
	foreach ( $params as $k => $v ) {
		$req->set_param( $k, $v );
	}
	return rest_do_request( $req );
};
$r = $rest( '/events' );
evft_ok( 'GET /events → upcoming, public', 200 === $r->get_status() && array( $jazz, $fair, $june ) === wp_list_pluck( $r->get_data()['events'], 'id' ) && 3 === $r->get_data()['total'] );
$e = $r->get_data()['events'][0];
evft_ok( 'event fields', 'Jazz; Night, Live' === html_entity_decode( $e['title'], ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML401 ) && '2030-05-01 19:00:00' === $e['start_date'] && '2030-05-01T19:00:00-04:00' === $e['start'] && 'America/New_York' === $e['timezone'] && $e['featured'] && array( '10', '20' ) === $e['cost_details']['values'], wp_json_encode( $e ) );
evft_ok( 'event venue/organizers/terms', 'Town Hall' === $e['venue']['name'] && 'Boston' === $e['venue']['city'] && 'org@example.invalid' === $e['organizers'][0]['email'] && 'music' === $e['categories'][0]['slug'] && 'live' === $e['tags'][0]['slug'] );
evft_ok( 'canceled status in data', 'canceled' === $r->get_data()['events'][1]['status'] );
evft_ok( 'start_date filter', array( $old, $jazz, $fair, $june ) === wp_list_pluck( $rest( '/events', array( 'start_date' => '2019-01-01' ) )->get_data()['events'], 'id' ) );
evft_ok( 'end_date filter', array( $jazz, $fair ) === wp_list_pluck( $rest( '/events', array( 'end_date' => '2030-05-31' ) )->get_data()['events'], 'id' ) );
evft_ok( 'categories filter (slug)', array( $jazz ) === wp_list_pluck( $rest( '/events', array( 'categories' => 'music' ) )->get_data()['events'], 'id' ) );
evft_ok( 'tags filter', array( $jazz ) === wp_list_pluck( $rest( '/events', array( 'tags' => 'live' ) )->get_data()['events'], 'id' ) );
evft_ok( 'venue + organizer filters', array( $jazz ) === wp_list_pluck( $rest( '/events', array( 'venue' => (string) $venue ) )->get_data()['events'], 'id' ) && array( $jazz ) === wp_list_pluck( $rest( '/events', array( 'organizer' => (string) $org ) )->get_data()['events'], 'id' ) );
evft_ok( 'featured filter', array( $jazz ) === wp_list_pluck( $rest( '/events', array( 'featured' => true ) )->get_data()['events'], 'id' ) && array( $fair, $june ) === wp_list_pluck( $rest( '/events', array( 'featured' => false ) )->get_data()['events'], 'id' ) );
evft_ok( 'status filter', array( $fair ) === wp_list_pluck( $rest( '/events', array( 'status' => 'canceled' ) )->get_data()['events'], 'id' ) && array( $jazz, $june ) === wp_list_pluck( $rest( '/events', array( 'status' => 'scheduled' ) )->get_data()['events'], 'id' ) );
evft_ok( 'search', array( $june ) === wp_list_pluck( $rest( '/events', array( 'search' => 'June' ) )->get_data()['events'], 'id' ) );
$p = $rest( '/events', array( 'per_page' => 2, 'page' => 2 ) );
evft_ok( 'pagination + headers', array( $june ) === wp_list_pluck( $p->get_data()['events'], 'id' ) && '2' === $p->get_headers()['X-WP-TotalPages'] );
evft_ok( 'bad date → 400', 400 === $rest( '/events', array( 'start_date' => 'not a date' ) )->get_status() );
evft_ok( 'GET /events/{id}', $jazz === $rest( '/events/' . $jazz )->get_data()['id'] && 404 === $rest( '/events/' . $venue )->get_status() );
$draft = wp_insert_post( array( 'post_type' => Ids::EVENT(), 'post_title' => 'Draft', 'post_status' => 'draft' ) );
evft_ok( 'drafts are not public', 404 === $rest( '/events/' . $draft )->get_status() );
evft_ok( 'GET /venues, /organizers', 'Town Hall' === $rest( '/venues' )->get_data()['venues'][0]['name'] && 'org@example.invalid' === $rest( '/organizers/' . $org )->get_data()['email'] );
evft_ok( 'GET /categories, /tags', in_array( 'music', wp_list_pluck( $rest( '/categories' )->get_data()['categories'], 'slug' ), true ) && array( 'live' ) === wp_list_pluck( $rest( '/tags' )->get_data()['tags'], 'slug' ) );
$wp2 = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/' . Ids::EVENT() . '/' . $jazz ) );
evft_ok( 'core wp/v2 route with registered meta', 200 === $wp2->get_status() && '2030-05-01 19:00:00' === $wp2->get_data()['meta'][ Ids::META_START() ] );
// D-46: eventful_rest_expose_organizer_email (default true, like TEC).
$v2org = static function () use ( $org ) {
	return rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/' . Ids::ORGANIZER() . '/' . $org ) );
};
$v2 = $v2org();
evft_ok( 'organizer email shown by default (eventful/v1, event organizers, wp/v2)', 'org@example.invalid' === ( $rest( '/organizers/' . $org )->get_data()['email'] ?? '' ) && 'org@example.invalid' === ( $rest( '/events/' . $jazz )->get_data()['organizers'][0]['email'] ?? '' ) && 200 === $v2->get_status() && 'org@example.invalid' === ( $v2->get_data()['meta'][ Ids::ORGANIZER_EMAIL() ] ?? '' ), $v2->get_status() );
add_filter( 'eventful_rest_expose_organizer_email', '__return_false' );
$v2 = $v2org();
evft_ok( 'filter off: no email for visitors anywhere in REST', ! array_key_exists( 'email', $rest( '/organizers/' . $org )->get_data() ) && ! array_key_exists( 'email', $rest( '/events/' . $jazz )->get_data()['organizers'][0] ) && ! array_key_exists( 'email', $rest( '/organizers' )->get_data()['organizers'][0] ) && ! array_key_exists( Ids::ORGANIZER_EMAIL(), $v2->get_data()['meta'] ) && 200 === $v2->get_status() && $org === $rest( '/organizers/' . $org )->get_data()['id'], wp_json_encode( array( $rest( '/organizers/' . $org )->get_data(), $rest( '/organizers' )->get_data()['organizers'][0] ?? null, $v2->get_status(), $v2->get_data()['meta'] ?? null ) ) );
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
$v2 = $v2org();
evft_ok( 'filter off: an editor of the organizer still sees it', 'org@example.invalid' === ( $rest( '/organizers/' . $org )->get_data()['email'] ?? '' ) && 200 === $v2->get_status() && 'org@example.invalid' === ( $v2->get_data()['meta'][ Ids::ORGANIZER_EMAIL() ] ?? '' ) );
remove_filter( 'eventful_rest_expose_organizer_email', '__return_false' );
evft_done( 'exports' );
