<?php
/**
 * TEC Pro parity, step 4 (D-70): Eventful Pro's widgets as shortcodes and
 * blocks: countdown, mini calendar, this week, featured venue. Free: none.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;

$pro  = 'pro' === getenv( 'EVF_EDITION' );
$tags = array( 'eventful_countdown', 'eventful_mini_calendar', 'eventful_this_week', 'eventful_featured_venue' );
$reg  = WP_Block_Type_Registry::get_instance();

if ( ! $pro ) {
	evft_ok( 'Free: no widget shortcodes', ! array_filter( array_map( 'shortcode_exists', $tags ) ) );
	evft_ok( 'Free: no widget blocks', ! $reg->is_registered( 'eventful-pro/countdown' ) );
	evft_done( 'widgets' );
	return;
}

evft_ok( 'shortcodes registered', 4 === count( array_filter( array_map( 'shortcode_exists', $tags ) ) ) );
$blocks = array( 'countdown', 'mini-calendar', 'this-week', 'featured-venue' );
evft_ok( 'blocks registered (server-rendered, Eventful category)', 4 === count( array_filter( $blocks, static function ( $b ) use ( $reg ) {
	$t = $reg->get_registered( 'eventful-pro/' . $b );
	return $t && $t->is_dynamic() && 'eventful' === $t->category;
} ) ) );

$orig_week = get_option( 'start_of_week' );
update_option( 'start_of_week', 1 );
$cat   = wp_insert_term( 'Widget Test', Ids::eventful( 'CATEGORY' ), array( 'slug' => 'evft-widgets' ) );
$venue = wp_insert_post( array( 'post_type' => Ids::eventful( 'VENUE' ), 'post_title' => 'Widget Hall', 'post_status' => 'publish' ) );
update_post_meta( $venue, Ids::eventful( 'VENUE_CITY' ), 'Springfield' );
update_post_meta( $venue, Ids::eventful( 'VENUE_PHONE' ), '+1 555 0100' );
$empty = wp_insert_post( array( 'post_type' => Ids::eventful( 'VENUE' ), 'post_title' => 'Empty Hall', 'post_status' => 'publish' ) );
$made  = array();
$mk    = static function ( $title, $start, $end, $more = array() ) use ( &$made, $cat ) {
	$id = wp_insert_post( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post_title' => $title, 'post_status' => 'publish' ) );
	Event_Writer::save( $id, array_merge( array( 'start' => $start, 'end' => $end ), $more ) );
	wp_set_object_terms( $id, array( (int) $cat['term_id'] ), Ids::eventful( 'CATEGORY' ) );
	$made[] = $id;
	return $id;
};
$today = current_time( 'Y-m-d' );
$soon  = $mk( 'Widget Soon', gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) + 3 * DAY_IN_SECONDS + 7200 ), gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) + 3 * DAY_IN_SECONDS + 9000 ), array( 'venue_id' => $venue ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested
$past  = $mk( 'Widget Past', '2020-03-01 10:00:00', '2020-03-01 11:00:00' );
$jan1  = $mk( 'Widget January', '2030-01-09 10:00:00', '2030-01-09 12:00:00', array( 'venue_id' => $venue ) );
$jan2  = $mk( 'Widget Span', '2030-01-30 10:00:00', '2030-02-02 12:00:00', array( 'featured' => true ) );
$tday  = $mk( 'Widget Today', $today . ' 23:00:00', $today . ' 23:30:00' );
$tday2 = $mk( 'Widget Today Two', $today . ' 23:10:00', $today . ' 23:40:00' );

// Countdown.
$h = do_shortcode( '[eventful_countdown event="' . $soon . '" title="Next up"]' );
evft_ok( 'countdown: chosen event, title, four units, ticks to its UTC start', false !== strpos( $h, 'Widget Soon' ) && false !== strpos( $h, '>Next up</h2>' ) && 4 === substr_count( $h, 'data-unit=' ) && false !== strpos( $h, 'data-eventful-countdown="' . strtotime( get_post_meta( $soon, Ids::eventful( 'META_START_UTC' ), true ) . ' UTC' ) . '"' ) );
evft_ok( 'countdown: 3 days left', (bool) preg_match( '/data-unit="days">3</', $h ), $h );
$h = do_shortcode( '[eventful_countdown event="' . $soon . '" show_seconds="no"]' );
evft_ok( 'countdown: show_seconds="no" drops seconds', 3 === substr_count( $h, 'data-unit=' ) );
$h = do_shortcode( '[eventful_countdown event="' . $past . '" complete="We are live"]' );
evft_ok( 'countdown: started event shows the complete text', (bool) preg_match( '/__timer"[^>]*hidden/', $h ) && false !== strpos( $h, 'role="status">We are live' ) && false === strpos( $h, 'role="status" hidden' ) );
$h = do_shortcode( '[eventful_countdown event="' . $venue . '"]' );
evft_ok( 'countdown: a non-event ID falls back to the next event', false !== strpos( $h, 'eventful-countdown__event' ) && false === strpos( $h, 'Widget Hall' ) );
evft_ok( 'countdown: assets enqueued', wp_style_is( 'eventful-pro-widgets', 'enqueued' ) && wp_script_is( 'eventful-pro-widgets', 'enqueued' ) );

// Mini calendar.
$h = do_shortcode( '[eventful_mini_calendar month="2030-01" category="evft-widgets"]' );
evft_ok( 'mini: January 2030, starts on Monday', false !== strpos( $h, 'January 2030' ) && (bool) preg_match( '/<th scope="col">Mon<\/th>/', $h ) );
evft_ok( 'mini: days with events are buttons (9th; the span 30th–31st, not February)', false !== strpos( $h, 'data-day="2030-01-09"' ) && false !== strpos( $h, 'data-day="2030-01-31"' ) && false === strpos( $h, 'data-day="2030-02-01"' ) && 3 === substr_count( $h, '<button' ) );
evft_ok( 'mini: a list for each day, hidden until picked', 1 === substr_count( $h, 'data-list="2030-01-09" hidden' ) && (bool) preg_match( '/data-list="2030-01-09" hidden>.*?Widget January/s', $h ) );
evft_ok( 'mini: default list (a future month: from its first day)', (bool) preg_match( '/data-list="">\s*<ul>.*Widget January.*Widget Span/s', $h ) );
evft_ok( 'mini: prev/next months keep the page and set the month', false !== strpos( $h, 'eventful_mini=2029-12' ) && false !== strpos( $h, 'eventful_mini=2030-02' ) );
$h = do_shortcode( '[eventful_mini_calendar month="2030-01" category="evft-widgets" featured="yes"]' );
evft_ok( 'mini: featured only', false === strpos( $h, 'data-day="2030-01-09"' ) && false !== strpos( $h, 'data-day="2030-01-30"' ) );
$h = do_shortcode( '[eventful_mini_calendar month="2030-01" category="' . (int) $cat['term_id'] . '" count="1"]' );
evft_ok( 'mini: category by ID; count limits the list', (bool) preg_match( '/data-list="">\s*<ul>(.(?!data-list))*Widget January/s', $h ) && ! preg_match( '/data-list="">\s*<ul>(.(?!data-list))*Widget Span/s', $h ) );
$_GET['eventful_mini'] = '2030-02';
$h                     = do_shortcode( '[eventful_mini_calendar category="evft-widgets"]' );
unset( $_GET['eventful_mini'] );
evft_ok( 'mini: ?eventful_mini picks the month', false !== strpos( $h, 'February 2030' ) && false !== strpos( $h, 'data-day="2030-02-02"' ) );
$h = do_shortcode( '[eventful_mini_calendar month="2030-13x"]' );
evft_ok( 'mini: a bad month falls back to this one', false !== strpos( $h, date_i18n( 'F Y' ) ) );

// This week.
$h = do_shortcode( '[eventful_this_week category="evft-widgets" count="1"]' );
evft_ok( 'this week: seven days, today marked, its event listed', 7 === substr_count( $h, 'eventful-this-week__day' ) - substr_count( $h, 'eventful-this-week__days' ) && false !== strpos( $h, 'is-today" aria-current="date"' ) && false !== strpos( $h, 'Widget Today' ) );
evft_ok( 'this week: count per day, "+ 1 more"', false === strpos( $h, 'Widget Today Two' ) && false !== strpos( $h, '+ 1 more' ) );
$h = do_shortcode( '[eventful_this_week category="evft-widgets" hide_weekends="yes"]' );
evft_ok( 'this week: hide weekends leaves five days', 5 === substr_count( $h, 'eventful-this-week__weekday' ) && false === strpos( $h, '>Sat<' ) && false === strpos( $h, '>Sun<' ) );
$h = do_shortcode( '[eventful_this_week category="evft-widgets" week_offset="-1"]' );
evft_ok( 'this week: week_offset=-1 is last week', false === strpos( $h, 'Widget Today' ) && false === strpos( $h, 'is-today' ) );
$css = (string) file_get_contents( EVENTFUL_PRO_DIR_PATH . 'src/Frontend/assets/css/eventful-widgets.min.css' );
evft_ok( 'countdown CSS: one row on a phone, two by two in a very narrow sidebar (minified file up to date)', false !== strpos( $css, '@container (max-width:22rem)' ) && false !== strpos( $css, '@container (max-width:14rem)' ) && false !== strpos( $css, 'box-sizing:border-box' ) );
// A multi-day event across next week's Tuesday to Thursday (own category, so the other checks don't see it).
$span_cat = wp_insert_term( 'Widget Span Week', Ids::eventful( 'CATEGORY' ), array( 'slug' => 'evft-span-week' ) );
$mon      = strtotime( $today . ' UTC' ) - ( ( (int) gmdate( 'N', strtotime( $today . ' UTC' ) ) - 1 ) * DAY_IN_SECONDS ) + 7 * DAY_IN_SECONDS;
$wspan    = $mk( 'Widget Three Days', gmdate( 'Y-m-d', $mon + DAY_IN_SECONDS ) . ' 09:00:00', gmdate( 'Y-m-d', $mon + 3 * DAY_IN_SECONDS ) . ' 17:00:00' );
wp_set_object_terms( $wspan, array( (int) $span_cat['term_id'] ), Ids::eventful( 'CATEGORY' ) );
$h     = do_shortcode( '[eventful_this_week category="evft-span-week" week_offset="1"]' );
preg_match_all( '~eventful-this-week__time">([^<]*)<~', $h, $tm );
$fmt   = static function ( $t ) {
	return date_i18n( (string) get_option( 'time_format' ), strtotime( '2030-01-01 ' . $t ) );
};
evft_ok( 'this week: a multi-day event shows its start, then "All day", then "Until" its end', array( $fmt( '09:00' ), 'All day', 'Until ' . $fmt( '17:00' ) ) === $tm[1], wp_json_encode( $tm[1] ) );

// Featured venue.
$h = do_shortcode( '[eventful_featured_venue venue="' . $venue . '" count="1" title="Our hall"]' );
evft_ok( 'venue: name (linked to its page), phone, next event only', false !== strpos( $h, 'Widget Hall' ) && false !== strpos( $h, 'tel:+15550100' ) && false !== strpos( $h, 'Widget Soon' ) && false === strpos( $h, 'Widget January' ) && false !== strpos( $h, get_permalink( $venue ) ) );
evft_ok( 'venue: past events left out', false === strpos( do_shortcode( '[eventful_featured_venue venue="' . $venue . '" count="5"]' ), 'Widget Past' ) );
evft_ok( 'venue: none at the venue says so', false !== strpos( do_shortcode( '[eventful_featured_venue venue="' . $empty . '"]' ), 'no upcoming events at this venue' ) );
evft_ok( 'venue: hide_if_empty prints nothing', '' === do_shortcode( '[eventful_featured_venue venue="' . $empty . '" hide_if_empty="yes"]' ) );
evft_ok( 'venue: an event ID or nothing prints nothing', '' === do_shortcode( '[eventful_featured_venue venue="' . $soon . '"]' ) && '' === do_shortcode( '[eventful_featured_venue]' ) );

// Blocks: attributes map to the shortcode attributes.
$h = render_block( array( 'blockName' => 'eventful-pro/countdown', 'attrs' => array( 'event' => $soon, 'showSeconds' => false ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
evft_ok( 'block: countdown with showSeconds=false', false !== strpos( $h, 'Widget Soon' ) && 3 === substr_count( $h, 'data-unit=' ) );
$h = render_block( array( 'blockName' => 'eventful-pro/featured-venue', 'attrs' => array( 'venue' => $empty, 'hideIfEmpty' => true ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
evft_ok( 'block: featured venue hideIfEmpty', '' === trim( $h ) );
$h = render_block( array( 'blockName' => 'eventful-pro/this-week', 'attrs' => array( 'category' => 'evft-widgets', 'hideWeekends' => true ), 'innerBlocks' => array(), 'innerHTML' => '', 'innerContent' => array() ) );
evft_ok( 'block: this week hideWeekends', 5 === substr_count( $h, 'eventful-this-week__weekday' ) );

// Escaping.
wp_update_post( array( 'ID' => $jan1, 'post_title' => 'Widget <script>x</script>' ) );
$h = do_shortcode( '[eventful_mini_calendar month="2030-01" category="evft-widgets" title="<b>T</b>"]' );
evft_ok( 'titles escaped', false === strpos( $h, '<script>' ) && false === strpos( $h, '<b>T' ) );

// Clean up.
foreach ( $made as $id ) {
	wp_delete_post( $id, true );
}
wp_delete_post( $venue, true );
wp_delete_post( $empty, true );
wp_delete_term( (int) $cat['term_id'], Ids::eventful( 'CATEGORY' ) );
wp_delete_term( (int) $span_cat['term_id'], Ids::eventful( 'CATEGORY' ) );
update_option( 'start_of_week', $orig_week );
evft_done( 'widgets' );
