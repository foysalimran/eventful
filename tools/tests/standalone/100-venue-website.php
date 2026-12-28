<?php
/**
 * Layouts: the venue's website in Meta Fields → Venue (Pro). The Events
 * Calendar Pro's Advanced List widget can show it; its other "Display" fields
 * (price, venue, street, city, region, postal code, country, phone, organizer)
 * and its taxonomy filters with an operand were already in Eventful's layouts.
 * The website is a link in the custom templates' meta line and in the
 * pre-made templates' venue line; nothing changes for layouts without it.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulPro\Frontend\Helpers\EventfulFunctions;

if ( 'pro' !== getenv( 'EVF_EDITION' ) ) {
	evft_ok( 'Free: no venue website option (Pro only)', ! class_exists( EventfulFunctions::class ) || ! method_exists( EventfulFunctions::class, 'venue_website_link' ) );
	evft_done( 'venue website in layouts' );
	return;
}

wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
$call  = static function ( $method, $path, $body ) {
	$req = new WP_REST_Request( $method, '/eventful/v1' . $path );
	$req->set_header( 'content-type', 'application/json' );
	$req->set_body( wp_json_encode( $body ) );
	return rest_do_request( $req )->get_data();
};
$venue = static function ( $title, $website ) use ( $call ) {
	return (int) $call( 'POST', '/admin/venues', array( 'title' => $title, 'status' => 'publish', 'fields' => array( 'city' => 'Alpha', 'address' => '1 Main St', 'url' => $website ) ) )['id'];
};
$event = static function ( $venue_id ) use ( $call ) {
	$d = gmdate( 'Y-m-d', time() + 7 * DAY_IN_SECONDS );
	return (int) $call( 'POST', '/admin/events', array( 'title' => 'Website test', 'status' => 'publish', 'details' => array( 'start_date' => $d, 'start_time' => '10:00', 'end_date' => $d, 'end_time' => '12:00', 'all_day' => false, 'timezone' => 'UTC', 'venue_id' => $venue_id ) ) )['id'];
};
$meta  = static function ( $event_id, $settings ) {
	ob_start();
	EventfulFunctions::eventful_pro_get_event_fildes( get_post( $event_id ), array( array( 'select_event_fildes' => 'venue', 'meta_venue_settings' => $settings, 'meta_venue_map_link' => false ) ), '' );
	return ob_get_clean();
};
$opts  = static function ( $settings ) {
	return array( 'event_content_sorter' => array( 'eventful_event_meta' => array( 'eventful_event_fildes_group' => array( array( 'select_event_fildes' => 'venue', 'meta_venue_settings' => $settings, 'meta_venue_map_link' => false ) ) ) ) );
};

$v1 = $venue( 'Hall W', 'https://www.example.org/hall/' );
$v2 = $venue( 'Hall N', '' );
$v3 = $venue( 'Hall S', 'example.net' );
$e1 = $event( $v1 );
$e2 = $event( $v2 );
$e3 = $event( $v3 );

$link = EventfulFunctions::venue_website_link( $e1 );
evft_ok( 'link to the venue website, short text, new tab', '<a class="eventful-venue-website" href="https://www.example.org/hall/" target="_blank" rel="noopener">example.org/hall</a>' === $link, $link );
evft_ok( 'no website: no link', '' === EventfulFunctions::venue_website_link( $e2 ) );
$bare = EventfulFunctions::venue_website_link( $e3 );
evft_ok( 'a website saved without a scheme still links', false !== strpos( $bare, 'href="http://example.net"' ) && false !== strpos( $bare, '>example.net</a>' ), $bare );

$with    = $meta( $e1, array( 'venue_name', 'website' ) );
$without = $meta( $e1, array( 'venue_name' ) );
evft_ok( 'custom templates: the meta line shows the website', false !== strpos( $with, 'href="https://www.example.org/hall/"' ) && false !== strpos( $with, 'Hall W' ), $with );
evft_ok( 'custom templates: not shown unless chosen', false === strpos( $without, 'eventful-venue-website' ) && false !== strpos( $without, 'Hall W' ) );
evft_ok( 'custom templates: nothing for a venue without a website', false === strpos( $meta( $e2, array( 'venue_name', 'website' ) ), 'eventful-venue-website' ) );

$pre = EventfulFunctions::premade_venue( get_post( $e1 ), $opts( array( 'venue_name', 'city', 'website' ) ) );
evft_ok( 'pre-made templates: venue line ends with the website', '</a>, Alpha, <a class="eventful-venue-website" href="https://www.example.org/hall/" target="_blank" rel="noopener">example.org/hall</a>' === substr( $pre['details'], strpos( $pre['details'], '</a>' ) ), $pre['details'] );
$pre2 = EventfulFunctions::premade_venue( get_post( $e2 ), $opts( array( 'venue_name', 'city', 'website' ) ) );
evft_ok( 'pre-made templates: no empty part without a website', ', Alpha' === substr( $pre2['details'], -7 ), $pre2['details'] );

foreach ( array( $e1, $e2, $e3, $v1, $v2, $v3 ) as $p ) {
	wp_delete_post( $p, true );
}
evft_done( 'venue website in layouts' );
