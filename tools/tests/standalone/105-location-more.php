<?php
/**
 * TEC Pro parity, handover item 6 (D-84): the rest of the location search.
 * Pro: the Map view lists a search's events nearest first with their
 * distance ("3.2 km away" from the visitor, "27 km from Hall" from a venue
 * the text matched); with a Google Maps API key it gives the script one map
 * of every venue with coordinates (`data-markers`, each event's
 * `data-marker`, the key in the page config); Events → Maps lists the venues
 * with an address but no coordinates, linked to their forms. No outbound
 * request. Free: none of it.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Router;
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
	static function () use ( &$http ) {
		$http++;
		return new WP_Error( 'evft_no_http', 'No outbound requests in tests.' );
	}
);

$cur    = array();
$set    = static function ( array $values ) use ( &$cur ) {
	$cur      = array_merge( $cur, $values );
	$prefixed = array();
	foreach ( $cur as $k => $val ) {
		$prefixed[ Settings::PREFIX . $k ] = $val;
	}
	update_option( Settings::OPTION, $prefixed );
	Settings::flush();
};
$render = static function ( $slug, array $get ) {
	$_GET    = $get; // phpcs:ignore WordPress.Security.NonceVerification
	$v       = new View();
	$v->slug = $slug;
	Router::set_view( $v );
	$html = Router::view_html();
	Router::set_view( null );
	$_GET = array(); // phpcs:ignore WordPress.Security.NonceVerification
	return $html;
};
$venue  = static function ( $title, $city, $lat = null, $lng = null ) {
	$id = (int) wp_insert_post( array( 'post_type' => Ids::eventful( 'VENUE' ), 'post_title' => $title, 'post_status' => 'publish' ) );
	Records::save_linked( 'venue', $id, array( 'address' => '1 Main Street', 'city' => $city ) );
	if ( null !== $lat ) {
		update_post_meta( $id, Ids::eventful( 'VENUE_LAT' ), (string) $lat );
		update_post_meta( $id, Ids::eventful( 'VENUE_LNG' ), (string) $lng );
	}
	return $id;
};
$event  = static function ( $title, $venue, $day ) {
	$id = wp_insert_post( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post_title' => $title, 'post_status' => 'publish' ) );
	Event_Writer::save( $id, array( 'start' => "2030-02-{$day} 10:00:00", 'end' => "2030-02-{$day} 11:00:00", 'venue_id' => $venue ) );
	return $id;
};
// The titles in the order the page lists them.
$order = static function ( $html, array $titles ) {
	$at = array();
	foreach ( $titles as $t ) {
		$p = strpos( $html, '>' . $t . '<' );
		if ( false !== $p ) {
			$at[ $t ] = $p;
		}
	}
	asort( $at );
	return array_keys( $at );
};

// Berlin (52.52, 13.405); Potsdam (52.39, 13.064) about 27 km away; Hamburg about 255 km.
$berlin  = $venue( 'Near Berlin Hall', 'Berlin', 52.52, 13.405 );
$potsdam = $venue( 'Near Potsdam Hall', 'Potsdam', 52.39, 13.064 );
$hamburg = $venue( 'Near Hamburg Hall', 'Hamburg', 53.551, 9.993 );
$barn    = $venue( 'Near Uncharted Barn', 'Berlin-Mitte' );
// Dates: barn first, then Potsdam, Hamburg, Berlin (so nearest-first differs from the date order).
$en = $event( 'Near Event Barn', $barn, '01' );
$ep = $event( 'Near Event Potsdam', $potsdam, '02' );
$eh = $event( 'Near Event Hamburg', $hamburg, '03' );
$eb = $event( 'Near Event Berlin', $berlin, '04' );
$titles = array( 'Near Event Barn', 'Near Event Potsdam', 'Near Event Hamburg', 'Near Event Berlin' );
$set( array( 'enabled_views' => array( 'list', 'month', 'day', 'map' ), 'disable_events_bar' => false, 'embed_maps' => true, 'location_distance' => 50, 'location_unit' => 'km', 'maps_api_key' => '' ) );

if ( ! $pro ) {
	evft_ok( 'Free: no location search class', ! class_exists( 'ThemeAtelier\EventfulPro\Calendar\Location_Search' ) );
	$sections = apply_filters( 'eventful_standalone_settings_sections', array( array( 'id' => 'events_maps', 'fields' => array() ) ) );
	evft_ok( 'Free: Events → Maps gets no venue notice', array() === $sections[0]['fields'] );
} else {
	$LS = 'ThemeAtelier\EventfulPro\Calendar\Location_Search';

	// No search: date order, no distance, no one-map data without a key.
	$h = $render( 'map', array() );
	evft_ok( 'map, no search: date order', $titles === $order( $h, $titles ), wp_json_encode( $order( $h, $titles ) ) );
	evft_ok( 'map, no search: no distance', false === strpos( $h, 'eventful-map__distance' ) );
	evft_ok( 'map, no key: no markers (the embed as before)', false === strpos( $h, 'data-markers' ) && false === strpos( $h, 'data-marker=' ) && false !== strpos( $h, 'id="eventful-map-frame"' ) );

	// The visitor near Berlin: Berlin, then Potsdam (within 50 km; by date Potsdam is first); not Hamburg or the barn.
	$h = $render( 'map', array( 'tribe-bar-location' => 'My location', 'tribe-bar-geoloc-lat' => '52.51', 'tribe-bar-geoloc-lng' => '13.40' ) );
	evft_ok( 'position: nearest first (Berlin, then Potsdam, not by date)', array( 'Near Event Berlin', 'Near Event Potsdam' ) === $order( $h, $titles ), wp_json_encode( $order( $h, $titles ) ) );
	evft_ok( 'position: each distance ("1.2 km away", "26 km away")', 1 === preg_match( '#Near Berlin Hall[^<]*</p>\s*<p class="eventful-map__distance">1\.\d km away</p>#', $h ) && 1 === preg_match( '#<p class="eventful-map__distance">2\d km away</p>#', $h ), $h );

	// Text: the barn (Berlin-Mitte, no coordinates) and Berlin match; Potsdam is near Berlin.
	$h = $render( 'map', array( 'tribe-bar-location' => 'berlin' ) );
	evft_ok( 'text: matched venue first, nearby next, no coordinates last', array( 'Near Event Berlin', 'Near Event Potsdam', 'Near Event Barn' ) === $order( $h, $titles ), wp_json_encode( $order( $h, $titles ) ) );
	evft_ok( 'text: "27 km from Near Berlin Hall"; no distance at the matched venue or the barn', 1 === preg_match( '#<p class="eventful-map__distance">27 km from Near Berlin Hall</p>#', $h ) && 1 === substr_count( $h, 'eventful-map__distance' ), $h );
	$set( array( 'location_unit' => 'miles' ) );
	$h = $render( 'map', array( 'tribe-bar-location' => 'berlin' ) );
	evft_ok( 'miles: "17 mi from Near Berlin Hall"', false !== strpos( $h, '>17 mi from Near Berlin Hall<' ), $h );
	$set( array( 'location_unit' => 'km' ) );

	// The list view keeps date order (as The Events Calendar Pro: only the Map view sorts).
	$h = $render( 'list', array( 'tribe-bar-location' => 'berlin' ) );
	evft_ok( 'list view: date order, no distance', array( 'Near Event Barn', 'Near Event Potsdam', 'Near Event Berlin' ) === $order( $h, $titles ) && false === strpos( $h, 'eventful-map__distance' ), wp_json_encode( $order( $h, $titles ) ) );

	// Several venues: the nearest one counts.
	add_post_meta( $eh, Ids::eventful( 'META_VENUE_ID' ), $potsdam );
	$_GET = array( 'tribe-bar-geoloc-lat' => '52.40', 'tribe-bar-geoloc-lng' => '13.07' ); // phpcs:ignore WordPress.Security.NonceVerification
	$d = $LS::distances( array( $eh ) );
	$_GET = array(); // phpcs:ignore WordPress.Security.NonceVerification
	evft_ok( 'several venues: the nearest (Potsdam, not Hamburg)', isset( $d[ $eh ] ) && $d[ $eh ][0] < 5 && 0 === $d[ $eh ][1], wp_json_encode( $d ) );
	delete_post_meta( $eh, Ids::eventful( 'META_VENUE_ID' ), $potsdam );
	evft_ok( 'no search: no distances', array() === $LS::distances( array( $eb, $ep ) ) );

	// One map of every venue, with a key.
	$set( array( 'maps_api_key' => 'evft-test-key' ) );
	$h = $render( 'map', array() );
	$m = preg_match( '#class="eventful-map" data-markers="([^"]+)"#', $h, $mm ) ? json_decode( html_entity_decode( $mm[1] ), true ) : null;
	evft_ok( 'key: markers for the venues with coordinates, in list order', is_array( $m ) && array( 'Near Potsdam Hall', 'Near Hamburg Hall', 'Near Berlin Hall' ) === array_column( $m, 'venue' ) && 52.39 === $m[0]['lat'], $mm[1] ?? $h );
	evft_ok( 'key: each event its marker; the barn (no coordinates) none', 1 === preg_match( '#data-venue="Near Potsdam Hall" data-marker="0"#', $h ) && 1 === preg_match( '#data-venue="Near Berlin Hall" data-marker="2"#', $h ) && 1 === preg_match( '#data-venue="Near Uncharted Barn">#', $h ), $h );
	evft_ok( 'key: the embed stays (no script, or Google fails)', false !== strpos( $h, 'id="eventful-map-frame"' ) );
	$set( array( 'embed_maps' => false ) );
	$h = $render( 'map', array() );
	evft_ok( 'maps off: no markers', false === strpos( $h, 'data-markers' ) );
	$set( array( 'embed_maps' => true ) );

	// The page config: the key, the zoom and the map's name, on the Map view only.
	$cfg = static function ( $slug ) {
		wp_scripts()->remove( 'eventful-pro-calendar' );
		wp_dequeue_script( 'eventful-pro-calendar' );
		wp_enqueue_style( 'eventful-standalone-layout', 'https://example.invalid/x.css', array(), '1' );
		$v       = new View();
		$v->slug = $slug;
		Router::set_view( $v );
		ThemeAtelier\EventfulPro\Calendar\Views::assets();
		Router::set_view( null );
		$before = wp_scripts()->get_data( 'eventful-pro-calendar', 'before' );
		return is_array( $before ) ? implode( "\n", $before ) : '';
	};
	$c = $cfg( 'map' );
	evft_ok( 'config: the map view gets the key, zoom and label', false !== strpos( $c, '"maps":{"key":"evft-test-key","zoom":' ) && false !== strpos( $c, 'venues' ), $c );
	evft_ok( 'config: not on the list view', false === strpos( $cfg( 'list' ), '"maps"' ) );
	$set( array( 'maps_api_key' => '' ) );
	evft_ok( 'config: no key, no maps entry', false === strpos( $cfg( 'map' ), '"maps"' ) );

	// Events → Maps: venues with an address but no coordinates.
	$notice = static function () {
		$sections = apply_filters( 'eventful_standalone_settings_sections', array( array( 'id' => 'events_maps', 'fields' => array() ) ) );
		foreach ( $sections[0]['fields'] as $f ) {
			if ( 'notice' === ( $f['type'] ?? '' ) ) {
				return $f;
			}
		}
		return null;
	};
	$n = $notice();
	evft_ok( 'notice: lists the barn, linked to its form', $n && false !== strpos( $n['content'], '#/venues/' . $barn . '">Near Uncharted Barn</a>' ) && false === strpos( $n['content'], 'Near Berlin Hall' ), $n ? $n['content'] : 'none' );
	evft_ok( 'notice: shown only with the search on', $n && array( Settings::PREFIX . 'location_search', '==', 'true' ) === $n['dependency'] );
	Records::save_linked( 'venue', $barn, array( 'latitude' => '52.52', 'longitude' => '13.40' ) );
	$n = $notice();
	evft_ok( 'notice: the barn gone once it has coordinates', ! $n || false === strpos( $n['content'], 'Near Uncharted Barn' ) );
	$many = array();
	for ( $i = 1; $i <= 12; $i++ ) {
		$many[] = $venue( sprintf( 'Near Lost %02d', $i ), 'Nowhere' );
	}
	$n = $notice();
	evft_ok( 'notice: ten links, then "and N more"', $n && 10 >= substr_count( $n['content'], '<a ' ) && 1 === preg_match( '# and \d+ more#', $n['content'] ), $n ? $n['content'] : 'none' );
	foreach ( $many as $id ) {
		wp_delete_post( $id, true );
	}
}
evft_ok( 'no outbound requests', 0 === $http, (string) $http );

// Clean up.
foreach ( array( $eb, $ep, $eh, $en, $berlin, $potsdam, $hamburg, $barn ) as $id ) {
	wp_delete_post( $id, true );
}
false === $orig ? delete_option( Settings::OPTION ) : update_option( Settings::OPTION, $orig );
evft_done( 'location search, part 2' );
