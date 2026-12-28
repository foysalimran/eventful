<?php
/**
 * D-70 in TEC Compatibility Mode: Eventful Pro's widgets read The Events
 * Calendar's events (through tribe_get_events) and change nothing. Free: none.
 */
require __DIR__ . '/_lib.php';

$fx  = evfm_fx();
$pro = 'pro' === getenv( 'EVF_EDITION' );
if ( ! $pro ) {
	evft_ok( 'Free: no widget shortcodes', ! shortcode_exists( 'eventful_countdown' ) && ! shortcode_exists( 'eventful_mini_calendar' ) );
	evft_done( 'widgets in TEC mode (' . getenv( 'EVF_FIXTURE' ) . ')' );
	return;
}
evfm_reset();
$before = evfm_tec_checksum();
$full   = (int) $fx['events']['full'];
$allday = (int) $fx['events']['allday'];

$h = do_shortcode( '[eventful_countdown event="' . $full . '"]' );
evft_ok( 'countdown: the TEC event, ticking to its UTC start', false !== strpos( $h, 'EVFM Full Event' ) && false !== strpos( $h, 'data-eventful-countdown="' . strtotime( get_post_meta( $full, '_EventStartDateUTC', true ) . ' UTC' ) . '"' ), $h );

// What The Events Calendar itself returns (in the legacy fixture its
// queries find no dates: the custom-table rows are gone, as on a site TEC has
// not migrated yet, so its own calendar is empty too).
$tec = static function ( array $args ) {
	return array_map( 'intval', wp_list_pluck( tribe_get_events( array_merge( array( 'posts_per_page' => -1, 'post_status' => 'publish' ), $args ) ), 'ID' ) );
};
$march = $tec( array( 'start_date' => '2030-03-01 00:00:00', 'end_date' => '2030-03-31 23:59:59' ) );
$april = $tec( array( 'start_date' => '2030-04-01 00:00:00', 'end_date' => '2030-04-30 23:59:59' ) );
$ct1   = 'ct1' === getenv( 'EVF_FIXTURE' );
evft_ok( 'fixture: TEC finds the March and April events only with its custom tables', $ct1 ? ( in_array( $full, $march, true ) && in_array( $allday, $april, true ) ) : ( ! $march && ! $april ) );

$h = do_shortcode( '[eventful_mini_calendar month="2030-03"]' );
evft_ok( 'mini: March 2030 shows what TEC returns', $ct1 === ( false !== strpos( $h, 'data-day="2030-03-10"' ) && false !== strpos( $h, 'EVFM Full Event' ) ) );
$h = do_shortcode( '[eventful_mini_calendar month="2030-04"]' );
evft_ok( 'mini: the all-day event on both its days; drafts left out', $ct1 === ( false !== strpos( $h, 'data-day="2030-04-01"' ) && false !== strpos( $h, 'data-day="2030-04-02"' ) ) && false === strpos( do_shortcode( '[eventful_mini_calendar month="2030-05"]' ), 'EVFM Draft' ) );
$h = do_shortcode( '[eventful_mini_calendar month="2030-04" category="' . (int) $fx['cats']['bebop'] . '"]' );
evft_ok( 'mini: category filter (TEC category)', false === strpos( $h, 'data-day="2030-04-01"' ) );
$h = do_shortcode( '[eventful_mini_calendar month="2030-03" featured="yes"]' );
evft_ok( 'mini: featured filter', $ct1 === ( false !== strpos( $h, 'data-day="2030-03-10"' ) ) && false === strpos( do_shortcode( '[eventful_mini_calendar month="2030-04" featured="yes"]' ), 'data-day="2030-04-01"' ) );

$h = do_shortcode( '[eventful_this_week]' );
evft_ok( 'this week: renders seven days', 7 === substr_count( $h, 'eventful-this-week__weekday' ) );

$h = do_shortcode( '[eventful_featured_venue venue="' . (int) $fx['venues']['hall'] . '" count="5"]' );
evft_ok( 'featured venue: TEC venue, its phone; its event as TEC returns it', false !== strpos( $h, 'EVFM Hall' ) && false !== strpos( $h, 'tel:5550100' ) && $ct1 === ( false !== strpos( $h, 'EVFM Full Event' ) ) && false === strpos( $h, 'EVFM All Day' ), $h );

evft_ok( "The Events Calendar's data unchanged", evfm_tec_checksum() === $before );
evft_done( 'widgets in TEC mode (' . getenv( 'EVF_FIXTURE' ) . ')' );
