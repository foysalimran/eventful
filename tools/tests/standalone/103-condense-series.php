<?php
/**
 * TEC Pro parity, step 5 (D-82): "Condense events in series". Core: link
 * badges, The Events Calendar Pro's `hide_subsequent_recurrences` mapped to the
 * `eventful_condense_series` query flag (layouts, TEC-style args), the
 * `hideSubsequentRecurrencesDefault` option, the Events List widget's args
 * filter. Pro: list-style and day views keep one date per series and per
 * recurring event (month keeps every date; past lists keep the latest), the
 * events bar toggle and its links, paging, the series badge in the views,
 * layouts, the widgets, `supports('series')`. Free: the settings locked, the
 * flag does nothing.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Providers\Standalone_Event_Source;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Format;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Router;
use ThemeAtelier\EventfulCore\Standalone\Frontend\View;
use ThemeAtelier\EventfulCore\Standalone\Recurrence;
use ThemeAtelier\EventfulCore\Standalone\Series;
use ThemeAtelier\EventfulCore\Standalone\Settings;
use ThemeAtelier\EventfulCore\Standalone\Widget_Events_List;

$pro  = 'pro' === getenv( 'EVF_EDITION' );
$orig = get_option( Settings::OPTION, false );
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );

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
$render = static function ( array $get, $slug = 'list', array $props = array() ) {
	$_GET    = $get; // phpcs:ignore WordPress.Security.NonceVerification
	$v       = new View();
	$v->slug = $slug;
	foreach ( $props as $k => $val ) {
		$v->$k = $val;
	}
	Router::set_view( $v );
	$html = Router::view_html();
	Router::set_view( null );
	$_GET = array(); // phpcs:ignore WordPress.Security.NonceVerification
	return $html;
};
$posts  = array();
$event  = static function ( $title, $date, $series = 0, $of = 0, $venue = 0 ) use ( &$posts ) {
	$id = (int) wp_insert_post( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post_title' => $title, 'post_status' => 'publish' ) );
	Event_Writer::save( $id, array( 'start' => $date . ' 10:00:00', 'end' => $date . ' 11:00:00', 'venue_id' => $venue ) );
	if ( $series ) {
		update_post_meta( $id, Series::META, $series );
	}
	if ( $of ) {
		update_post_meta( $id, Recurrence::META_OF, $of );
	}
	$posts[] = $id;
	return $id;
};
$has    = static function ( $html, array $yes, array $no = array() ) {
	foreach ( $yes as $t ) {
		if ( false === strpos( $html, $t ) ) {
			return false;
		}
	}
	foreach ( $no as $t ) {
		if ( false !== strpos( $html, $t ) ) {
			return false;
		}
	}
	return true;
};

// Core.
$link = static function ( $b, $id ) {
	$b[] = array( 'test', 'Club & Co', 'https://example.org/s/', 'Club & Co (event series)' );
	$b[] = array( 'plain', 'Plain' );
	return $b;
};
add_filter( 'eventful_standalone_event_badges', $link, 50, 2 );
$out = Format::badges( 1 );
remove_filter( 'eventful_standalone_event_badges', $link, 50 );
evft_ok( 'core: a badge with a URL is a link with its accessible name; others stay spans', false !== strpos( $out, '<a class="eventful-event__badge eventful-event__badge--test eventful-event__badge--link" href="https://example.org/s/" aria-label="Club &amp; Co (event series)">Club &amp; Co</a>' ) && false !== strpos( $out, '<span class="eventful-event__badge eventful-event__badge--plain">Plain</span>' ), $out );
$t = ( new Standalone_Event_Source() )->translate_query_args( array( 'hide_subsequent_recurrences' => 1 ) );
$f = ( new Standalone_Event_Source() )->translate_query_args( array( 'hide_subsequent_recurrences' => false ) );
evft_ok( 'core: hide_subsequent_recurrences becomes the condense flag (only when set)', ! empty( $t['eventful_condense_series'] ) && ! isset( $t['hide_subsequent_recurrences'] ) && empty( $f['eventful_condense_series'] ) );
$set( array( 'enabled_views' => array( 'list', 'month', 'day' ), 'disable_events_bar' => false, 'events_per_page' => 10 ) );
$off = Settings::tec_option( 'hideSubsequentRecurrencesDefault', 'x' );
$set( array( 'series_condense' => true ) );
evft_ok( 'core: hideSubsequentRecurrencesDefault follows the setting (Free: always off, nothing condenses)', false === $off && $pro === Settings::tec_option( 'hideSubsequentRecurrencesDefault', 'x' ) );
$set( array( 'series_condense' => false ) );

// Data: a series (A, B), a recurring event in no series (R1, R2), a single event (X), past dates of the series (P1, P2).
$sid = 0;
if ( $pro ) {
	$sid     = (int) wp_insert_post( array( 'post_type' => Ids::eventful( 'SERIES' ), 'post_title' => 'Cond Course', 'post_status' => 'publish' ) );
	$posts[] = $sid;
}
$venue   = (int) wp_insert_post( array( 'post_type' => Ids::eventful( 'VENUE' ), 'post_title' => 'Cond Hall', 'post_status' => 'publish' ) );
$posts[] = $venue;
$a  = $event( 'Cond Alpha', '2030-04-01', $sid, 0, $venue );
$r1 = $event( 'Cond Rec First', '2030-04-02', 0, 0, $venue );
$x  = $event( 'Cond Single', '2030-04-03', 0, 0, $venue );
$b  = $event( 'Cond Beta', '2030-04-08', $sid, 0, $venue );
$r2 = $event( 'Cond Rec Second', '2030-04-09', 0, $r1, $venue );
$p1 = $event( 'Cond Past One', '2020-01-01', $sid );
$p2 = $event( 'Cond Past Two', '2020-01-08', $sid );
$mine = array( $a, $r1, $x, $b, $r2 );
$all  = array( 'Cond Alpha', 'Cond Rec First', 'Cond Single', 'Cond Beta', 'Cond Rec Second' );
$given = array( $b, $x, $a );
$ord   = new WP_Query( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post__in' => $given, 'orderby' => 'post__in', 'posts_per_page' => 5 ) );
evft_ok( 'core: orderby post__in keeps the given order (BUG-036)', $given === array_map( 'intval', wp_list_pluck( $ord->posts, 'ID' ) ), wp_json_encode( wp_list_pluck( $ord->posts, 'ID' ) ) );
$cond = new WP_Query( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post__in' => $mine, 'posts_per_page' => 20, 'hide_subsequent_recurrences' => 1 ) );

if ( ! $pro ) {
	evft_ok( 'Free: no series support', ! Events::supports( 'series' ) && null === Events::series( $a ) );
	$sections = apply_filters( 'eventful_standalone_settings_sections', array( array( 'id' => 'events_display', 'fields' => array( array( 'id' => Settings::PREFIX . 'disable_events_bar', 'type' => 'switcher' ), array( 'id' => Settings::PREFIX . 'after', 'type' => 'switcher' ) ) ) ) );
	$ids      = array_column( $sections[0]['fields'], 'id' );
	evft_ok( 'Free: both settings shown locked after "Disable the events bar"', array( 'disable_events_bar', 'series_condense', 'series_condense_toggle', 'after' ) === array_map( static function ( $i ) {
		return substr( $i, strlen( Settings::PREFIX ) );
	}, $ids ) && ! empty( $sections[0]['fields'][1]['pro_only'] ) && ! empty( $sections[0]['fields'][2]['pro_only'] ), wp_json_encode( $ids ) );
	evft_ok( 'Free: the layouts\' flag is set but nothing condenses', true === $cond->get( 'eventful_condense_series' ) && 5 === count( $cond->posts ) );
	$set( array( 'series_condense' => true, 'series_condense_toggle' => true ) );
	$h = $render( array( 'hide_subsequent_recurrences' => '1' ) );
	evft_ok( 'Free: the views show every date and no toggle', $has( $h, $all, array( 'data-eventful-condense' ) ) );
	// Saving Free's settings keeps what Pro saved in the locked fields.
	$data = rest_do_request( new WP_REST_Request( 'GET', '/eventful/v1/settings' ) )->get_data();
	$req  = new WP_REST_Request( 'POST', '/eventful/v1/settings' );
	$req->set_header( 'content-type', 'application/json' );
	$req->set_body( wp_json_encode( array( 'values' => $data['values'] ) ) );
	$res = rest_do_request( $req );
	$now = get_option( Settings::OPTION, array() );
	evft_ok( 'Free: a settings save keeps Pro\'s values in the locked fields', 200 === $res->get_status() && ! empty( $now[ Settings::PREFIX . 'series_condense' ] ) && ! empty( $now[ Settings::PREFIX . 'series_condense_toggle' ] ), wp_json_encode( array( $res->get_status(), $now[ Settings::PREFIX . 'series_condense' ] ?? 'unset' ) ) );
} else {
	$cs = ThemeAtelier\EventfulPro\Calendar\Condense_Series::class;
	evft_ok( 'supports(\'series\'); series() is the published series', Events::supports( 'series' ) && $sid === (int) Events::series( $a )->ID && null === Events::series( $x ) );

	$h = $render( array() );
	evft_ok( 'off (default): every date, no toggle', $has( $h, $all, array( 'data-eventful-condense' ) ), $h );
	evft_ok( 'series badge: links to the series, "Series" with show title off', false !== strpos( $h, 'eventful-event__badge--series eventful-event__badge--link" href="' . esc_url( get_permalink( $sid ) ) . '" aria-label="Series: Cond Course">Series</a>' ) );
	update_post_meta( $sid, Ids::eventful( 'SERIES_SHOW_TITLE' ), '1' );
	$h = $render( array() );
	evft_ok( 'series badge: the series title with show title on', false !== strpos( $h, 'aria-label="Cond Course (event series)">Cond Course</a>' ) );

	$set( array( 'series_condense' => true ) );
	$h = $render( array() );
	evft_ok( 'on: list keeps the first date of the series and of the recurring event', $has( $h, array( 'Cond Alpha', 'Cond Rec First', 'Cond Single' ), array( 'Cond Beta', 'Cond Rec Second' ) ), $h );
	evft_ok( 'on: no toggle while the toggle setting is off; the parameter is ignored', $has( $render( array( 'hide_subsequent_recurrences' => '0' ) ), array( 'Cond Alpha' ), array( 'Cond Beta', 'data-eventful-condense' ) ) );
	$m = $render( array(), 'month', array( 'date' => '2030-04' ) );
	evft_ok( 'on: month view shows every date', $has( $m, $all ) );
	$d = $render( array(), 'day', array( 'date' => '2030-04-08' ) );
	evft_ok( 'on: day view of a later date shows it (the first on that day)', $has( $d, array( 'Cond Beta' ) ) );
	$p = $render( array(), 'list', array( 'past' => true ) );
	evft_ok( 'on: past list keeps the latest past date', $has( $p, array( 'Cond Past Two' ), array( 'Cond Past One' ) ) );

	$set( array( 'events_per_page' => 2 ) );
	$q = new WP_Query( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post__in' => $mine, 'posts_per_page' => 2, 'orderby' => 'post__in', $cs::FLAG => true ) );
	evft_ok( 'paging: counts the kept dates (3 → 2 pages)', 3 === (int) $q->found_posts && 2 === (int) $q->max_num_pages && array( $a, $r1 ) === array_map( 'intval', wp_list_pluck( $q->posts, 'ID' ) ), wp_json_encode( array( $q->found_posts, $q->max_num_pages, wp_list_pluck( $q->posts, 'ID' ) ) ) );
	$q2 = new WP_Query( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post__in' => $mine, 'posts_per_page' => 2, 'paged' => 2, 'orderby' => 'post__in', $cs::FLAG => true ) );
	evft_ok( 'paging: page 2 has the rest', array( $x ) === array_map( 'intval', wp_list_pluck( $q2->posts, 'ID' ) ) );
	$set( array( 'events_per_page' => 10 ) );

	$set( array( 'series_condense_toggle' => true ) );
	$h = $render( array() );
	evft_ok( 'toggle: checked by default, hidden 0 then checkbox 1', false !== strpos( $h, '<input type="hidden" name="hide_subsequent_recurrences" value="0"><label class="eventful-events__condense"><input type="checkbox" name="hide_subsequent_recurrences" value="1" checked=\'checked\' data-eventful-condense>' ), $h );
	$h = $render( array( 'hide_subsequent_recurrences' => '0' ) );
	evft_ok( 'toggle: =0 shows every date; links keep it', $has( $h, array_merge( $all, array( 'hide_subsequent_recurrences=0' ) ) ) && false === strpos( $h, "checked='checked' data-eventful-condense" ) );
	$set( array( 'series_condense' => false ) );
	$h = $render( array( 'hide_subsequent_recurrences' => '1' ) );
	evft_ok( 'toggle: =1 condenses when the default is off; links keep it', $has( $h, array( 'Cond Alpha', 'hide_subsequent_recurrences=1' ), array( 'Cond Beta', 'Cond Rec Second' ) ) );
	$m = $render( array( 'hide_subsequent_recurrences' => '1' ), 'month', array( 'date' => '2030-04' ) );
	evft_ok( 'toggle: not in the month view', $has( $m, array( 'Cond Beta' ), array( 'data-eventful-condense' ) ) );
	$set( array( 'series_condense_toggle' => false ) );

	// Layouts and other queries.
	evft_ok( 'layouts: "Condense Events in Series" keeps the first date of each series and recurring event (and the query ends: the extra ID query does not condense itself)', array( $a, $r1, $x ) === array_map( 'intval', wp_list_pluck( $cond->posts, 'ID' ) ), wp_json_encode( wp_list_pluck( $cond->posts, 'post_title' ) ) );
	$e = Events::query( array( 'post__in' => $mine, 'posts_per_page' => 20, 'hide_subsequent_recurrences' => true ) );
	evft_ok( 'Events::query with TEC\'s argument: condensed', 3 === count( $e ) );
	evft_ok( 'groups: series first, then the recurring event\'s first date', 's' . $sid === $cs::group( $b ) && 'e' . $r1 === $cs::group( $r2 ) && 'e' . $x === $cs::group( $x ) );

	// Widgets: condensed by the setting only.
	$w = static function () {
		return wp_list_pluck( Widget_Events_List::events( array( 'limit' => 20, 'featured' => false, 'category' => 0 ) ), 'post_title' );
	};
	$fv = static function () use ( $venue ) {
		return do_shortcode( '[eventful_featured_venue venue="' . $venue . '" count="10"]' );
	};
	evft_ok( 'widgets, setting off: every date', in_array( 'Cond Beta', $w(), true ) && $has( $fv(), array( 'Cond Beta', 'Cond Rec Second' ) ) );
	$set( array( 'series_condense' => true ) );
	evft_ok( 'Events List widget, setting on: condensed', in_array( 'Cond Alpha', $w(), true ) && ! in_array( 'Cond Beta', $w(), true ) && ! in_array( 'Cond Rec Second', $w(), true ) );
	evft_ok( 'Featured Venue, setting on: condensed', $has( $fv(), array( 'Cond Alpha', 'Cond Single' ), array( 'Cond Beta', 'Cond Rec Second' ) ) );

	// A draft series: no badge, events stay grouped.
	wp_update_post( array( 'ID' => $sid, 'post_status' => 'draft' ) );
	evft_ok( 'a draft series: no badge, no series()', false === strpos( Format::badges( $a ), 'badge--series' ) && null === Events::series( $a ) );

	$sections = apply_filters( 'eventful_standalone_settings_sections', array( array( 'id' => 'events_display', 'fields' => array( array( 'id' => Settings::PREFIX . 'disable_events_bar', 'type' => 'switcher' ), array( 'id' => Settings::PREFIX . 'after', 'type' => 'switcher' ) ) ) ) );
	$ids      = array_column( $sections[0]['fields'], 'id' );
	evft_ok( 'settings: both after "Disable the events bar", not locked', array( 'disable_events_bar', 'series_condense', 'series_condense_toggle', 'after' ) === array_map( static function ( $i ) {
		return substr( $i, strlen( Settings::PREFIX ) );
	}, array_slice( $ids, 0, 4 ) ) && empty( $sections[0]['fields'][1]['pro_only'] ), wp_json_encode( $ids ) );
}

// Clean up.
foreach ( $posts as $id ) {
	wp_delete_post( $id, true );
}
false === $orig ? delete_option( Settings::OPTION ) : update_option( Settings::OPTION, $orig );
evft_done( 'condense series' );
