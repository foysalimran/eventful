<?php
/**
 * TEC Pro parity, step 7 (D-75): location search. Core: venue coordinates
 * (Ids VENUE_LAT / VENUE_LNG ↔ The Events Calendar Pro's `_VenueLat` /
 * `_VenueLng`), the events bar's `eventful_standalone_bar_fields` action and
 * the views' `eventful_standalone_view_url_query` filter. Pro: the venue
 * form's coordinates, the "Near" field and "Use my location", matching by
 * name or address and by distance (setting: distance, unit), links keep the
 * search, the setting turns it off. Free: none of it.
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

$cur    = array();
$set    = static function ( array $values ) use ( &$cur ) {
	$cur      = array_merge( $cur, $values );
	$prefixed = array();
	foreach ( $cur as $k => $val ) {
		$prefixed[ Settings::PREFIX . $k ] = $val;
	}
	// Only these values (defaults for the rest): earlier tests leave settings behind.
	update_option( Settings::OPTION, $prefixed );
	Settings::flush();
};
$render = static function ( array $get ) {
	$_GET    = $get; // phpcs:ignore WordPress.Security.NonceVerification
	$v       = new View();
	$v->slug = 'list';
	Router::set_view( $v );
	$html = Router::view_html();
	Router::set_view( null );
	$_GET = array(); // phpcs:ignore WordPress.Security.NonceVerification
	return $html;
};
$venue  = static function ( $title, $city, $lat = null, $lng = null ) {
	$id = (int) wp_insert_post( array( 'post_type' => Ids::eventful( 'VENUE' ), 'post_title' => $title, 'post_status' => 'publish' ) );
	Records::save_linked( 'venue', $id, array( 'city' => $city ) );
	if ( null !== $lat ) {
		update_post_meta( $id, Ids::eventful( 'VENUE_LAT' ), (string) $lat );
		update_post_meta( $id, Ids::eventful( 'VENUE_LNG' ), (string) $lng );
	}
	return $id;
};
$event  = static function ( $title, $venue ) {
	$id = wp_insert_post( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post_title' => $title, 'post_status' => 'publish' ) );
	Event_Writer::save( $id, array( 'start' => '2030-02-01 10:00:00', 'end' => '2030-02-01 11:00:00', 'venue_id' => $venue ) );
	return $id;
};

evft_ok( 'core: venue coordinates are The Events Calendar Pro\'s keys', '_VenueLat' === Ids::tec( 'VENUE_LAT' ) && '_eventful_venue_lng' === Ids::eventful( 'VENUE_LNG' ) && in_array( 'VENUE_LAT', Ids::group( 'venue' ), true ) );

// Berlin (52.52, 13.405); Potsdam (52.39, 13.064) is about 27 km away; Hamburg about 255 km.
$berlin  = $venue( 'Loc Berlin Hall', 'Berlin', 52.52, 13.405 );
$potsdam = $venue( 'Loc Potsdam Hall', 'Potsdam', 52.39, 13.064 );
$hamburg = $venue( 'Loc Hamburg Hall', 'Hamburg', 53.551, 9.993 );
$nowhere = $venue( 'Loc Uncharted Barn', 'Berlin-Mitte' );
$eb = $event( 'Loc Event Berlin', $berlin );
$ep = $event( 'Loc Event Potsdam', $potsdam );
$eh = $event( 'Loc Event Hamburg', $hamburg );
$en = $event( 'Loc Event Barn', $nowhere );
$set( array( 'enabled_views' => array( 'list', 'month', 'day' ), 'disable_events_bar' => false ) );

$all = $render( array() );
evft_ok( 'no search: every event', false !== strpos( $all, 'Loc Event Hamburg' ) && false !== strpos( $all, 'Loc Event Barn' ) );

if ( ! $pro ) {
	$h = $render( array( 'tribe-bar-location' => 'Hamburg' ) );
	evft_ok( 'Free: no "Near" field; the parameter is ignored', false === strpos( $all, 'tribe-bar-location' ) && false !== strpos( $h, 'Loc Event Berlin' ) );
} else {
	evft_ok( 'bar: "Near", position fields, "Use my location" (hidden until the browser can)', false !== strpos( $all, 'name="tribe-bar-location"' ) && false !== strpos( $all, 'name="tribe-bar-geoloc-lat"' ) && false !== strpos( $all, 'data-eventful-locate hidden' ) && strpos( $all, 'tribe-bar-location' ) < strpos( $all, 'eventful-events__button' ) );

	$set( array( 'location_distance' => 50, 'location_unit' => 'km' ) );
	$h = $render( array( 'tribe-bar-location' => 'Hamburg' ) );
	evft_ok( 'by city: Hamburg only', false !== strpos( $h, 'Loc Event Hamburg' ) && false === strpos( $h, 'Loc Event Berlin' ) && false === strpos( $h, 'Loc Event Barn' ), $h );
	$h = $render( array( 'tribe-bar-location' => 'berlin' ) );
	evft_ok( 'by city, any case, plus venues within 50 km: Berlin, the barn in Berlin-Mitte, Potsdam; not Hamburg', false !== strpos( $h, 'Loc Event Berlin' ) && false !== strpos( $h, 'Loc Event Barn' ) && false !== strpos( $h, 'Loc Event Potsdam' ) && false === strpos( $h, 'Loc Event Hamburg' ) );
	evft_ok( 'the field keeps the search', false !== strpos( $h, 'value="berlin"' ) );
	evft_ok( 'links keep the search (views, pages)', false !== strpos( $h, 'tribe-bar-location=berlin' ) );
	$set( array( 'location_distance' => 10 ) );
	$h = $render( array( 'tribe-bar-location' => 'Berlin' ) );
	evft_ok( 'within 10 km: not Potsdam', false !== strpos( $h, 'Loc Event Berlin' ) && false === strpos( $h, 'Loc Event Potsdam' ) );
	$set( array( 'location_distance' => 20, 'location_unit' => 'miles' ) );
	evft_ok( 'unit: 20 miles (32 km) reaches Potsdam', in_array( $potsdam, ThemeAtelier\EventfulPro\Calendar\Location_Search::venues( 'Berlin' ), true ) );
	$h = $render( array( 'tribe-bar-location' => 'My location', 'tribe-bar-geoloc-lat' => '53.55', 'tribe-bar-geoloc-lng' => '10.00' ) );
	evft_ok( 'the visitor\'s position: Hamburg', false !== strpos( $h, 'Loc Event Hamburg' ) && false === strpos( $h, 'Loc Event Berlin' ) && false !== strpos( $h, 'tribe-bar-geoloc-lat=53.55' ) );
	$h = $render( array( 'tribe-bar-location' => 'Atlantis' ) );
	evft_ok( 'nothing found: no events', false === strpos( $h, 'Loc Event' ) );
	$h = $render( array( 'tribe-bar-geoloc-lat' => '999', 'tribe-bar-geoloc-lng' => 'x', 'tribe-bar-location' => 'Uncharted' ) );
	evft_ok( 'a bad position is ignored (the text is used)', false !== strpos( $h, 'Loc Event Barn' ) && false === strpos( $h, 'Loc Event Berlin' ) );
	evft_ok( 'distance: Berlin to Potsdam about 27 km', abs( ThemeAtelier\EventfulPro\Calendar\Location_Search::distance_km( 52.52, 13.405, 52.39, 13.064 ) - 27.4 ) < 1 );

	// The venue form.
	$values = Records::linked_values( 'venue', $berlin );
	evft_ok( 'venue form: latitude and longitude', '52.52' === $values['latitude'] && '13.405' === $values['longitude'], wp_json_encode( $values ) );
	Records::save_linked( 'venue', $nowhere, array( 'latitude' => ' 52.5170365 ', 'longitude' => '13.3888599' ) );
	evft_ok( 'venue form: saved, rounded to 6 places', '52.517037' === get_post_meta( $nowhere, Ids::eventful( 'VENUE_LAT' ), true ) && '13.38886' === get_post_meta( $nowhere, Ids::eventful( 'VENUE_LNG' ), true ) );
	Records::save_linked( 'venue', $nowhere, array( 'latitude' => '52.5', 'longitude' => '' ) );
	evft_ok( 'venue form: one number alone clears both', '' === get_post_meta( $nowhere, Ids::eventful( 'VENUE_LAT' ), true ) && '' === get_post_meta( $nowhere, Ids::eventful( 'VENUE_LNG' ), true ) );
	Records::save_linked( 'venue', $berlin, array( 'city' => 'Berlin' ) );
	evft_ok( 'venue form: a save without them keeps them', '52.52' === get_post_meta( $berlin, Ids::eventful( 'VENUE_LAT' ), true ) );

	// Off.
	$set( array( 'location_search' => false ) );
	$h = $render( array( 'tribe-bar-location' => 'Hamburg' ) );
	evft_ok( 'setting off: no field, the parameter is ignored', false === strpos( $h, 'name="tribe-bar-location"' ) && false !== strpos( $h, 'Loc Event Berlin' ) );
	$sections = apply_filters( 'eventful_standalone_settings_sections', array( array( 'id' => 'events_maps', 'fields' => array() ) ) );
	evft_ok( 'settings: Events → Maps has the search, distance and unit', array( 'location_search', 'location_distance', 'location_unit' ) === array_map( static function ( $f ) {
		return substr( $f['id'], strlen( Settings::PREFIX ) );
	}, array_values( array_filter( $sections[0]['fields'], static function ( $f ) {
		return isset( $f['id'] ); // The notice of venues without coordinates (D-84) has none.
	} ) ) ) );
}

// Clean up.
foreach ( array( $eb, $ep, $eh, $en, $berlin, $potsdam, $hamburg, $nowhere ) as $id ) {
	wp_delete_post( $id, true );
}
false === $orig ? delete_option( Settings::OPTION ) : update_option( Settings::OPTION, $orig );
evft_done( 'location search' );
