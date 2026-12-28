<?php
/**
 * D-74: The Events Calendar Pro's virtual events move with the events. The
 * settings, as The Events Calendar Pro 7.x stores them (`_tribe_events_is_virtual`,
 * `_tribe_virtual_events_type`, `_tribe_events_virtual_*`), are copied under
 * Eventful's keys and not listed as unmapped. In Pro the copy reads as The
 * Events Calendar Pro set it; in Free it is copied and kept (shown once Pro
 * is active). TEC's meta is only read.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;

$fx    = evfm_fx();
$pro   = 'pro' === getenv( 'EVF_EDITION' );
$label = ( $pro ? 'pro' : 'free' ) . ', ' . getenv( 'EVF_FIXTURE' );
evfm_reset();

// The fixture "money" event is already marked virtual (_fixtures.php); the rest as The Events Calendar Pro saves it.
$money = (int) $fx['events']['money'];
$tec   = array(
	'META_VIRTUAL_TYPE'          => 'hybrid',
	'META_VIRTUAL_URL'           => 'https://meet.example.com/evfm',
	'META_VIRTUAL_EMBED'         => '',
	'META_VIRTUAL_BUTTON'        => 'yes',
	'META_VIRTUAL_BUTTON_TEXT'   => 'Join the stream',
	'META_VIRTUAL_SHOW_AT'       => 'at-start',
	'META_VIRTUAL_SHOW_TO'       => array( 'logged-in' ),
	'META_VIRTUAL_SHOW_ON_EVENT' => 'yes',
	'META_VIRTUAL_SHOW_ON_VIEWS' => '',
);
foreach ( $tec as $name => $value ) {
	update_post_meta( $money, Ids::tec( $name ), $value );
}
$before = evfm_tec_checksum();

$run  = evfm_migrate();
$copy = Map::new_id( 'event', $money );
evft_ok( "migration done ({$label})", is_array( $run ) && 'done' === $run['status'] && $copy > 0, wp_json_encode( is_array( $run ) ? $run['status'] : $run ) );
$got = array();
foreach ( array_merge( array( 'META_IS_VIRTUAL' => 'yes' ), $tec ) as $name => $value ) {
	$got[ $name ] = get_post_meta( $copy, Ids::eventful( $name ), true );
}
evft_ok( 'every setting copied under the Eventful keys', array_merge( array( 'META_IS_VIRTUAL' => 'yes' ), $tec ) === $got, wp_json_encode( $got ) );
$unmapped = array_keys( (array) ( $run['report']['unmapped_meta'] ?? array() ) );
evft_ok( 'none listed as unmapped', array() === array_values( array_filter( $unmapped, static function ( $k ) {
	return false !== strpos( $k, 'virtual' );
} ) ), wp_json_encode( $unmapped ) );
if ( $pro ) {
	$v = ThemeAtelier\EventfulPro\Calendar\Virtual_Events::get( $copy );
	evft_ok( 'Pro: reads as The Events Calendar Pro set it', $v['on'] && 'hybrid' === $v['type'] && 'https://meet.example.com/evfm' === $v['url'] && ! $v['embed'] && $v['button'] && 'Join the stream' === $v['button_text'] && 'at-start' === $v['show_at'] && 'logged-in' === $v['show_to'] && $v['show_on_event'] && ! $v['show_on_views'], wp_json_encode( $v ) );
}
evft_ok( "The Events Calendar's data unchanged by the move", evfm_tec_checksum() === $before );

Migration::return_now();
foreach ( array_keys( $tec ) as $name ) {
	delete_post_meta( $money, Ids::tec( $name ) );
}
evfm_reset();
evft_done( "virtual events in the migration ({$label})" );
