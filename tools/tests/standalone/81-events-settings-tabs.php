<?php
/**
 * Settings → Events (Standalone) is a collapsible group with the sub-tabs
 * General, Display, Date and Time, Currency and Maps (2026-12-15). Every
 * Events setting is still on the screen, exactly once, and saves as before.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Standalone\Settings;

$rest = 'pro' === getenv( 'EVF_EDITION' ) ? '\ThemeAtelier\EventfulPro\Admin\Rest\SettingsRest' : '\ThemeAtelier\Eventful\Admin\Rest\SettingsRest';
$tabs = $rest::screen_payload( $rest::SETTINGS_KEY )['schema'];
$nav  = $rest::nav_tree();

$events = null;
foreach ( $tabs as $tab ) {
	if ( 'events' === $tab['id'] ) {
		$events = $tab;
	}
}
evft_ok( 'Settings has an "Events" section', null !== $events );
evft_ok( 'Events is a group: no fields of its own', $events && array() === $events['fields'] && empty( $events['flat'] ) );
$subs = $events ? wp_list_pluck( $events['subs'], 'title', 'id' ) : array();
$want_subs = array( 'events_general' => 'General', 'events_display' => 'Display', 'events_date_time' => 'Date and Time', 'events_currency' => 'Currency', 'events_maps' => 'Maps' );
if ( 'pro' === getenv( 'EVF_EDITION' ) ) {
	$want_subs['events_defaults'] = 'Default Content'; // Eventful Pro (D-69).
}
$want_subs['events_recurring'] = 'Recurring Events'; // Both (D-71, D-88).
evft_ok(
	'sub-tabs in order: General, Display, Date and Time, Currency, Maps' . ( isset( $want_subs['events_defaults'] ) ? ', Default Content' : '' ) . ', Recurring Events',
	$want_subs === $subs,
	wp_json_encode( $subs )
);
evft_ok( 'General is the first sub-tab (what a click on Events opens)', 'events_general' === ( $events['subs'][0]['id'] ?? '' ) );

// Every setting once, and nothing else with the prefix.
$ids = array();
foreach ( $events ? $events['subs'] : array() as $sub ) {
	foreach ( $sub['fields'] as $f ) {
		// Pro's settings shown locked in Free (D-81) are not Free settings.
		if ( isset( $f['id'] ) && empty( $f['pro_only'] ) ) {
			$ids[] = $f['id'];
		}
	}
	evft_ok( "\"{$sub['title']}\" has fields and no subheadings", $sub['fields'] && ! in_array( 'subheading', wp_list_pluck( $sub['fields'], 'type' ), true ) );
}
$want = array_map( static function ( $k ) { return Settings::PREFIX . $k; }, array_keys( Settings::defaults() ) );
sort( $want );
$have = $ids;
sort( $have );
evft_ok( 'every Events setting appears exactly once', $want === $have, wp_json_encode( array_values( array_diff( $want, $have ) ) ) . ' / dup ' . wp_json_encode( array_values( array_diff_assoc( $ids, array_unique( $ids ) ) ) ) );
evft_ok( 'a few land in the right tab', in_array( Settings::PREFIX . 'events_slug', wp_list_pluck( $events['subs'][0]['fields'], 'id' ), true ) && in_array( Settings::PREFIX . 'maps_api_key', wp_list_pluck( $events['subs'][4]['fields'], 'id' ), true ) && in_array( Settings::PREFIX . 'currency_code', wp_list_pluck( $events['subs'][3]['fields'], 'id' ), true ) );

// The inlined nav matches (ids only, fields stripped).
$nav_events = wp_list_filter( $nav, array( 'id' => 'events' ) );
$nav_events = reset( $nav_events );
evft_ok( 'the inlined nav has the same sub-tabs', $nav_events && array_keys( $subs ) === wp_list_pluck( $nav_events['subs'], 'id' ) );

// Saving a sub-tab field through the REST screen still writes the option.
$req = new WP_REST_Request( 'POST', '/' . ( 'pro' === getenv( 'EVF_EDITION' ) ? 'eventful-pro' : 'eventful' ) . '/v1/settings' );
$req->set_header( 'Content-Type', 'application/json' );
$req->set_body( wp_json_encode( array( 'values' => array( Settings::PREFIX . 'currency_code' => 'EUR' ) ) ) );
$res = rest_do_request( $req );
$opt = get_option( 'eventful_settings' );
evft_ok( 'saving Currency → currency code works', 200 === $res->get_status() && 'EUR' === ( $opt[ Settings::PREFIX . 'currency_code' ] ?? '' ) && 'EUR' === Settings::get( 'currency_code' ), $res->get_status() . ' ' . wp_json_encode( $res->get_data() ) );

evft_done( 'events settings tabs' );
