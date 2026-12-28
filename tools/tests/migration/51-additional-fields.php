<?php
/**
 * D-65: The Events Calendar Pro's additional fields move with the events.
 * Definitions (TEC option `custom-fields`) become Eventful fields, the values
 * `_ecp_custom_N` are copied to `_eventful_field_{key}`, a field key already
 * used here by another field gets a new key, and the per-choice search copies
 * (`__ecp_custom_N`) are not copied. TEC's option and meta are only read.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Standalone\Additional_Fields;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

$fx = evfm_fx();
evfm_reset();
$tec_opt = get_option( 'tribe_events_calendar_options', array() );
$tec_new = is_array( $tec_opt ) ? $tec_opt : array();
$tec_new['custom-fields']           = array(
	1 => array( 'name' => '_ecp_custom_1', 'label' => 'Dress code', 'type' => 'dropdown', 'values' => "Casual\r\nFormal" ),
	2 => array( 'name' => '_ecp_custom_2', 'label' => 'Perks', 'type' => 'checkbox', 'values' => "Food\r\nParking" ),
);
$tec_new['custom-fields-max-index'] = 2;
update_option( 'tribe_events_calendar_options', $tec_new );
// A field defined here before the move, with key 1 and another label.
delete_option( Additional_Fields::TEC_MAP_OPTION );
update_option( Additional_Fields::OPTION, array( 'fields' => array( array( 'key' => 1, 'label' => 'Room', 'type' => 'text', 'options' => array() ) ), 'max' => 1 ) );

$money = (int) $fx['events']['money'];
update_post_meta( $money, '_ecp_custom_1', 'Formal' );
update_post_meta( $money, '_ecp_custom_2', 'Food|Parking' );
add_post_meta( $money, '__ecp_custom_2', 'Food' );
add_post_meta( $money, '__ecp_custom_2', 'Parking' );
update_post_meta( $money, '_ecp_custom_7', 'orphan' ); // A field TEC no longer defines.
$before = evfm_tec_checksum();

$run  = evfm_migrate();
$copy = Map::new_id( 'event', $money );
$map  = get_option( Additional_Fields::TEC_MAP_OPTION );
evft_ok( 'migration done', 'done' === $run['status'] && $copy > 0 );
evft_ok( 'key map: the taken key 1 gets a new key, key 2 is kept', is_array( $map ) && 1 !== (int) $map[1] && 2 === (int) $map[2] && $map[1] !== $map[2], wp_json_encode( $map ) );
$fields = Additional_Fields::all();
$labels = wp_list_pluck( $fields, 'label', 'key' );
evft_ok( 'definitions: Room kept, Dress code and Perks added with their types and options', 'Room' === $labels[1] && 'Dress code' === $labels[ $map[1] ] && 'Perks' === $labels[2]
	&& array( 'Casual', 'Formal' ) === Additional_Fields::get( $map[1] )['options'] && 'checkbox' === Additional_Fields::get( 2 )['type'], wp_json_encode( $fields ) );
evft_ok( 'values copied under the Eventful keys', 'Formal' === get_post_meta( $copy, Additional_Fields::meta_key( $map[1] ), true ) && 'Food|Parking' === get_post_meta( $copy, '_eventful_field_2', true ) && '' === get_post_meta( $copy, '_eventful_field_1', true ) );
evft_ok( 'search copies and unknown fields not copied', ! metadata_exists( 'post', $copy, '__ecp_custom_2' ) && ! metadata_exists( 'post', $copy, '_ecp_custom_1' ) && ! metadata_exists( 'post', $copy, '_eventful_field_7' ) );
evft_ok( 'checkbox value reads as a list', array( 'Food', 'Parking' ) === Additional_Fields::value( $copy, Additional_Fields::get( 2 ) ) );
evft_ok( 'The Events Calendar data unchanged by the move', evfm_tec_checksum() === $before );

// A second run (after a return to TEC) maps the same way and adds nothing.
Migration::return_now();
$again = evfm_migrate();
evft_ok( 'second run: same map, no new fields', 'done' === $again['status'] && get_option( Additional_Fields::TEC_MAP_OPTION ) === $map && count( Additional_Fields::all() ) === 3 );

// Clean up (the fixture's TEC data back as it was).
Migration::return_now();
foreach ( array( '_ecp_custom_1', '_ecp_custom_2', '__ecp_custom_2', '_ecp_custom_7' ) as $k ) {
	delete_post_meta( $money, $k );
}
false === $tec_opt ? delete_option( 'tribe_events_calendar_options' ) : update_option( 'tribe_events_calendar_options', $tec_opt );
delete_option( Additional_Fields::OPTION );
delete_option( Additional_Fields::TEC_MAP_OPTION );
evfm_reset();
evft_done( 'additional fields migration' );
