<?php
/**
 * Eventful MCP write tools (upsert-event, bulk-update-events, upsert-venue,
 * upsert-organizer, upsert-event-term, upsert-view, duplicate-view,
 * trash-items) against the snapshot fixtures, as an administrator and an
 * author: dry runs save nothing, real runs save what the read tools and the
 * calendar then show, input errors are refused, nothing is deleted for good.
 *
 * Run by mcp-write.sh inside the isolated evfsnap_ install (throwaway data).
 */
require dirname( __DIR__ ) . '/snapshots/lib.php';
evfsnap_require_isolated( 'mcp-write.php' );

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mcp\Helper;

add_filter( 'pre_http_request', static function () {
	return new WP_Error( 'evfsnap_offline', 'Test: HTTP disabled.' );
}, PHP_INT_MAX );

$ed   = evfsnap_edition();
$tec  = ! $ed['standalone'];
$fx   = get_option( 'evfsnap_fixtures' );
$fail = 0;
$ok   = static function ( $label, $cond, $extra = '' ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . ( $cond || '' === $extra ? '' : '  -> ' . $extra ) . "\n";
	if ( ! $cond ) {
		$fail++;
	}
};
$run = static function ( $name, $input = null ) {
	$ability = wp_get_ability( $name );
	return $ability ? $ability->execute( $input ) : new WP_Error( 'missing', "ability $name not registered" );
};
$err = static function ( $r ) {
	if ( ! is_wp_error( $r ) ) {
		return '';
	}
	$j = json_decode( $r->get_error_message(), true );
	return isset( $j['error']['code'] ) ? $j['error']['code'] : $r->get_error_code();
};
$short = static function ( $r ) {
	return substr( is_wp_error( $r ) ? $r->get_error_message() : wp_json_encode( $r ), 0, 400 );
};
$meta = static function ( $id, $name ) {
	clean_post_cache( $id );
	return get_post_meta( $id, Ids::get( $name ), true );
};
$count_events = static function () {
	return (int) array_sum( (array) wp_count_posts( Helper::name( 'event' ) ) );
};

$sorted = static function ( $list ) {
	// get-event gives terms as {id, name, slug}; take the names.
	$list = array_map( static function ( $t ) {
		return html_entity_decode( is_array( $t ) ? (string) $t['name'] : (string) $t, ENT_QUOTES, 'UTF-8' );
	}, array_values( (array) $list ) );
	sort( $list );
	return $list;
};

$admin = get_user_by( 'login', 'evfsnap' )->ID;
wp_set_current_user( $admin );

// ─── Registration ─────────────────────────────────────────────────────────

$writes = array( 'upsert-event', 'bulk-update-events', 'upsert-venue', 'upsert-organizer', 'upsert-event-term', 'upsert-view', 'duplicate-view', 'trash-items' );
foreach ( $writes as $n ) {
	$a    = wp_get_ability( "eventful/$n" );
	$meta_a = $a ? $a->get_meta() : array();
	$destr  = in_array( $n, array( 'bulk-update-events', 'trash-items' ), true );
	$ok( "eventful/$n: registered, not read-only" . ( $destr ? ', destructive' : '' ), $a && empty( $meta_a['annotations']['readonly'] ) && $destr === ! empty( $meta_a['annotations']['destructive'] ) && ! empty( $meta_a['mcp']['public'] ) );
}
$c = $run( 'eventful/get-context' );
$ok( 'get-context: write_tools.confirm_first', ! is_wp_error( $c ) && array( 'eventful/trash-items', 'eventful/bulk-update-events' ) === $c['write_tools']['confirm_first'] );

// ─── upsert-event: create ─────────────────────────────────────────────────

$before = $count_events();
$input  = array(
	'title'       => 'MCP Launch Party',
	'description' => '<p>Join us for <strong>drinks</strong>.</p><script>alert(1)</script>',
	'excerpt'     => 'Drinks and music.',
	'start'       => '2035-09-01 18:00',
	'venue'       => 'Snapshot Hall',
	'organizers'  => array( 'Snapshot Org A', $fx['organizers']['b'] ),
	'categories'  => array( 'Music', 'snap-community' ),
	'tags'        => array( 'live' ),
	'cost'        => '15',
	'website'     => 'https://example.com/launch',
	'featured'    => true,
);
$r = $run( 'eventful/upsert-event', $input + array( 'dry_run' => true ) );
$ok( 'upsert-event dry run: shows the changes, saves nothing', ! is_wp_error( $r ) && true === $r['dry_run'] && 'create' === $r['action'] && '2035-09-01 19:00:00' === $r['changes']['end'] && 'draft' === $r['changes']['status'] && $before === $count_events(), $short( $r ) );
$r = $run( 'eventful/upsert-event', $input );
$ev = is_wp_error( $r ) ? array() : $r['event'];
$id = $ev ? (int) $ev['id'] : 0;
$ok( 'upsert-event: created as a draft with a warning', $id && 'created' === $r['action'] && 'draft' === $ev['status'] && ! empty( $r['meta']['warnings'] ) && $before + 1 === $count_events(), $short( $r ) );
$ok( 'upsert-event: dates (no end = one hour), site time zone', $ev && '2035-09-01 18:00:00' === $ev['start'] && '2035-09-01 19:00:00' === $ev['end'] && 'America/Chicago' === $ev['timezone'] && '2035-09-01T18:00:00-05:00' === $ev['start_iso'], $short( $ev ) );
$ok( 'upsert-event: UTC dates stored for the calendar', $id && '2035-09-01 23:00:00' === $meta( $id, 'META_START_UTC' ) && '2035-09-02 00:00:00' === $meta( $id, 'META_END_UTC' ), $meta( $id, 'META_START_UTC' ) . ' / ' . $meta( $id, 'META_END_UTC' ) );
$ok( 'upsert-event: venue, organizers, categories, tags', $ev && 'Snapshot Hall' === $ev['venue']['title'] && array( 'Snapshot Org A', 'Snapshot Org B' ) === array_column( $ev['organizers'], 'title' )
	&& array( 'Community', 'Music' ) === $sorted( $ev['categories'] ) && array( 'Live' ) === $sorted( $ev['tags'] ), $short( $ev ) );
$ok( 'upsert-event: cost, website, featured, excerpt', $ev && '15' === $ev['cost'] && 'https://example.com/launch' === $ev['website'] && true === $ev['featured'] && 'Drinks and music.' === $ev['excerpt'], $short( $ev ) );
$content = $id ? get_post_field( 'post_content', $id ) : '';
$ok( 'upsert-event: description kept, script removed', false !== strpos( $content, '<strong>drinks</strong>' ) && false === strpos( $content, '<script' ), $content );
$ok( 'upsert-event: the new draft is listed by list-events (status draft)', in_array( $id, array_column( (array) ( $run( 'eventful/list-events', array( 'status' => 'draft', 'search' => 'Launch Party' ) )['items'] ?? array() ), 'id' ), true ) );
if ( $tec ) {
	$ok( 'TEC: The Events Calendar sees the event (tribe_get_start_date)', $id && '2035-09-01 18:00' === tribe_get_start_date( $id, false, 'Y-m-d H:i' ) && (int) tribe_get_venue_id( $id ) === $fx['venues']['hall'] );
	// The same event saved through TEC's own API: the same date meta.
	$legacy = tribe_create_event( array( 'post_title' => 'Legacy twin', 'post_status' => 'draft', 'EventStartDate' => '2035-09-01', 'EventEndDate' => '2035-09-01', 'EventStartHour' => '18', 'EventStartMinute' => '00', 'EventEndHour' => '19', 'EventEndMinute' => '00', 'EventTimezone' => 'America/Chicago', 'EventCost' => '15', 'Venue' => array( 'VenueID' => $fx['venues']['hall'] ) ) );
	$same = true;
	foreach ( array( 'META_START', 'META_END', 'META_START_UTC', 'META_END_UTC', 'META_DURATION', 'META_TIMEZONE', 'META_VENUE_ID', 'META_COST' ) as $name ) {
		if ( (string) $meta( $id, $name ) !== (string) $meta( $legacy, $name ) ) {
			$same = false;
			echo "   differs: $name " . $meta( $id, $name ) . ' vs ' . $meta( $legacy, $name ) . "\n";
		}
	}
	$ok( 'TEC: date, time zone, venue and cost meta match an event saved through TEC\'s API', $same );
	wp_delete_post( $legacy, true );
} else {
	$d = \ThemeAtelier\EventfulCore\Standalone\Records::event_details( $id );
	$ok( 'Standalone: the event form reads what MCP saved (Records::event_details)', '2035-09-01' === $d['start_date'] && '18:00' === $d['start_time'] && '19:00' === $d['end_time'] && $fx['venues']['hall'] === $d['venue_id'] && true === $d['featured'] && 'https://example.com/launch' === $d['url'], wp_json_encode( $d ) );
}

// ─── upsert-event: update ─────────────────────────────────────────────────

$r = $run( 'eventful/upsert-event', array( 'event_id' => $id, 'start' => '2035-09-02 10:00' ) );
$ev = is_wp_error( $r ) ? array() : $r['event'];
$ok( 'update: moving start keeps the length', $ev && '2035-09-02 10:00:00' === $ev['start'] && '2035-09-02 11:00:00' === $ev['end'] && 'MCP Launch Party' === $ev['title'], $short( $r ) );
$r = $run( 'eventful/upsert-event', array( 'event_id' => $id, 'timezone' => 'Europe/London' ) );
$ok( 'update: a new time zone keeps local times, recomputes UTC', ! is_wp_error( $r ) && 'Europe/London' === $r['event']['timezone'] && '2035-09-02 10:00:00' === $r['event']['start'] && '2035-09-02 09:00:00' === $meta( $id, 'META_START_UTC' ), $short( $r ) . ' utc=' . $meta( $id, 'META_START_UTC' ) );
$r = $run( 'eventful/upsert-event', array( 'event_id' => $id, 'venue' => null, 'featured' => false, 'image_id' => $fx['thumb'], 'organizers' => array(), 'status' => 'publish' ) );
$ev = is_wp_error( $r ) ? array() : $r['event'];
$ok( 'update: venue removed, not featured, image set, organizers cleared, published', $ev && null === $ev['venue'] && false === $ev['featured'] && $fx['thumb'] === $ev['image_id'] && array() === $ev['organizers'] && 'publish' === $ev['status'], $short( $ev ) );
$ok( 'update: the published event is upcoming in list-events', in_array( $id, array_column( (array) ( $run( 'eventful/list-events', array( 'search' => 'Launch Party' ) )['items'] ?? array() ), 'id' ), true ) );
$r = $run( 'eventful/upsert-event', array( 'event_id' => $id, 'image_id' => 0, 'hide_from_listings' => true ) );
$ok( 'update: image removed, hidden from listings', ! is_wp_error( $r ) && 0 === (int) $r['event']['image_id'] && true === $r['event']['hidden_from_listings'], $short( $r ) );
$r = $run( 'eventful/upsert-event', array( 'event_id' => $id, 'hide_from_listings' => false, 'title' => 'MCP Launch Party (moved)' ) );
$ok( 'update: shown in listings again, renamed', ! is_wp_error( $r ) && false === $r['event']['hidden_from_listings'] && 'MCP Launch Party (moved)' === $r['event']['title'] );

// All-day.
$r = $run( 'eventful/upsert-event', array( 'title' => 'MCP All Day Fair', 'start' => '2035-10-10', 'end' => '2035-10-11', 'all_day' => true, 'status' => 'publish' ) );
$ad = is_wp_error( $r ) ? array() : $r['event'];
$ok( 'all-day event over two days', $ad && true === $ad['all_day'] && '2035-10-10' === substr( $ad['start'], 0, 10 ) && '2035-10-11' === substr( $ad['end'], 0, 10 ), $short( $r ) );

// Errors.
$cases = array(
	'no title'          => array( array( 'start' => '2035-09-01 10:00' ), 'invalid_param' ),
	'no start'          => array( array( 'title' => 'x' ), 'invalid_param' ),
	'date without time' => array( array( 'title' => 'x', 'start' => '2035-09-01' ), 'invalid_param' ),
	'bad date'          => array( array( 'title' => 'x', 'start' => '2035-13-45 10:00' ), 'invalid_param' ),
	'with an offset'    => array( array( 'title' => 'x', 'start' => '2035-09-01T10:00:00+02:00' ), 'invalid_param' ),
	'end before start'  => array( array( 'title' => 'x', 'start' => '2035-09-01 10:00', 'end' => '2035-09-01 09:00' ), 'invalid_param' ),
	'unknown venue'     => array( array( 'title' => 'x', 'start' => '2035-09-01 10:00', 'venue' => 'Nowhere Hall' ), 'invalid_param' ),
	'unknown category'  => array( array( 'title' => 'x', 'start' => '2035-09-01 10:00', 'categories' => array( 'Nope' ) ), 'invalid_param' ),
	'bad time zone'     => array( array( 'title' => 'x', 'start' => '2035-09-01 10:00', 'timezone' => 'Mars/Base' ), 'invalid_param' ),
	'image not image'   => array( array( 'title' => 'x', 'start' => '2035-09-01 10:00', 'image_id' => $fx['events']['jazz'] ), 'invalid_param' ),
	'bad website'       => array( array( 'title' => 'x', 'start' => '2035-09-01 10:00', 'website' => 'example' ), 'invalid_param' ),
	'unknown event id'  => array( array( 'event_id' => 999999, 'title' => 'x' ), 'not_found' ),
	'nothing to change' => array( array( 'event_id' => $id ), 'invalid_param' ),
	'status future'     => array( array( 'title' => 'x', 'start' => '2035-09-01 10:00', 'status' => 'future' ), 'invalid_param' ),
	'unknown parameter' => array( array( 'title' => 'x', 'start' => '2035-09-01 10:00', 'location' => 'x' ), 'unknown_param' ),
);
$before = $count_events();
foreach ( $cases as $label => $case ) {
	$got = $err( $run( 'eventful/upsert-event', $case[0] ) );
	$ok( "upsert-event refuses: $label ($case[1])", $case[1] === $got, $got );
}
$ok( 'upsert-event: refused calls created nothing', $before === $count_events() );

// ─── Venues, organizers, terms ────────────────────────────────────────────

$r = $run( 'eventful/upsert-venue', array( 'title' => 'MCP Riverside Hall', 'address' => '1 River Rd', 'city' => 'Austin', 'state_province' => 'TX', 'zip' => '73301', 'country' => 'United States', 'phone' => '555-0300', 'website' => 'https://example.com/river', 'dry_run' => true ) );
$ok( 'upsert-venue dry run saves nothing', ! is_wp_error( $r ) && true === $r['dry_run'] && ! get_posts( array( 'post_type' => Helper::name( 'venue' ), 'title' => 'MCP Riverside Hall', 'post_status' => 'any', 'fields' => 'ids' ) ) );
$r = $run( 'eventful/upsert-venue', array( 'title' => 'MCP Riverside Hall', 'address' => '1 River Rd', 'city' => 'Austin', 'state_province' => 'TX', 'zip' => '73301', 'country' => 'United States', 'phone' => '555-0300', 'website' => 'https://example.com/river' ) );
$venue = is_wp_error( $r ) ? array() : $r['venue'];
$vid   = $venue ? (int) $venue['id'] : 0;
$ok( 'upsert-venue: created and published with every field', $vid && 'publish' === $venue['status'] && 'Austin' === $venue['city'] && 'TX' === $venue['state_province'] && '73301' === $venue['zip'] && 'https://example.com/river' === $venue['website'] && '555-0300' === $venue['phone'], $short( $r ) );
$ok( 'upsert-venue: the same title again is refused', 'already_exists' === $err( $run( 'eventful/upsert-venue', array( 'title' => 'MCP Riverside Hall' ) ) ) );
$r = $run( 'eventful/upsert-venue', array( 'venue_id' => $vid, 'city' => 'Dallas', 'phone' => '' ) );
$ok( 'upsert-venue: update one field, clear another', ! is_wp_error( $r ) && 'Dallas' === $r['venue']['city'] && '' === $r['venue']['phone'] && '1 River Rd' === $r['venue']['address'], $short( $r ) );
$ok( 'upsert-venue: bad website refused', 'invalid_param' === $err( $run( 'eventful/upsert-venue', array( 'venue_id' => $vid, 'website' => 'river' ) ) ) );
$r = $run( 'eventful/upsert-event', array( 'event_id' => $id, 'venue' => 'MCP Riverside Hall' ) );
$ok( 'upsert-event: links the new venue by title', ! is_wp_error( $r ) && $vid === $r['event']['venue']['id'], $short( $r ) );

$r = $run( 'eventful/upsert-organizer', array( 'title' => 'MCP Events Co', 'email' => 'hello@example.com', 'phone' => '555-0400', 'website' => 'https://example.com/co' ) );
$org = is_wp_error( $r ) ? array() : $r['organizer'];
$ok( 'upsert-organizer: created', $org && 'hello@example.com' === $org['email'] && 'https://example.com/co' === $org['website'], $short( $r ) );
$ok( 'upsert-organizer: invalid email refused', 'invalid_param' === $err( $run( 'eventful/upsert-organizer', array( 'title' => 'MCP Bad Mail', 'email' => 'not-an-email' ) ) ) );
$r = $run( 'eventful/upsert-organizer', array( 'organizer_id' => $org['id'] ?? 0, 'email' => 'team@example.com' ) );
$ok( 'upsert-organizer: update', ! is_wp_error( $r ) && 'team@example.com' === $r['organizer']['email'] );

$r = $run( 'eventful/upsert-event-term', array( 'name' => 'Jazz', 'parent' => 'Music', 'description' => 'Jazz nights.' ) );
$jazz_term = is_wp_error( $r ) ? 0 : (int) $r['term']['id'];
$ok( 'upsert-event-term: category with a parent', $jazz_term && $fx['terms']['music'] === $r['term']['parent'] && 'Jazz nights.' === $r['term']['description'], $short( $r ) );
$ok( 'upsert-event-term: an existing name is refused', 'already_exists' === $err( $run( 'eventful/upsert-event-term', array( 'name' => 'Music' ) ) ) );
$r = $run( 'eventful/upsert-event-term', array( 'term_id' => $jazz_term, 'name' => 'Jazz & Blues' ) );
$ok( 'upsert-event-term: rename', ! is_wp_error( $r ) && 'Jazz & Blues' === html_entity_decode( $r['term']['name'] ), $short( $r ) );
$r = $run( 'eventful/upsert-event-term', array( 'taxonomy' => 'tag', 'name' => 'mcp-tag' ) );
$ok( 'upsert-event-term: tag', ! is_wp_error( $r ) && 'mcp-tag' === $r['term']['slug'], $short( $r ) );
$ok( 'upsert-event-term: tags have no parent', 'invalid_param' === $err( $run( 'eventful/upsert-event-term', array( 'taxonomy' => 'tag', 'name' => 'x', 'parent' => 'Music' ) ) ) );
$r = $run( 'eventful/upsert-event', array( 'event_id' => $id, 'categories' => array( $jazz_term ), 'tags' => array( 'mcp-tag', 'live' ) ) );
$ok( 'upsert-event: uses the new category and tag', ! is_wp_error( $r ) && array( 'Jazz & Blues' ) === $sorted( $r['event']['categories'] ) && array( 'Live', 'mcp-tag' ) === $sorted( $r['event']['tags'] ), $short( $r ) );

// ─── bulk-update-events ───────────────────────────────────────────────────

$series = array();
for ( $i = 1; $i <= 6; $i++ ) {
	$series[] = $fx['events'][ 'series' . $i ];
}
$cat_of = static function ( $eid ) {
	return array_map( 'intval', wp_get_object_terms( $eid, Helper::name( 'category' ), array( 'fields' => 'ids' ) ) );
};
$snapshot = array_map( $cat_of, $series );
$r = $run( 'eventful/bulk-update-events', array( 'event_ids' => $series, 'add_categories' => array( 'Conference' ), 'set' => array( 'featured' => true ) ) );
$ok( 'bulk-update: dry run by default, 6 would change, nothing saved', ! is_wp_error( $r ) && true === $r['dry_run'] && 6 === $r['counts']['would_change'] && $snapshot === array_map( $cat_of, $series ) && ! Helper::truthy( $meta( $series[0], 'META_FEATURED' ) ), $short( $r ) );
$ok( 'bulk-update: dry run shows before and after', ! is_wp_error( $r ) && isset( $r['events'][0]['changes']['featured']['before'], $r['events'][0]['changes']['categories']['after'] ) );
$r = $run( 'eventful/bulk-update-events', array( 'event_ids' => $series, 'add_categories' => array( 'Conference' ), 'set' => array( 'featured' => true ), 'dry_run' => false ) );
$all = true;
foreach ( $series as $sid ) {
	$all = $all && in_array( $fx['terms']['conference'], $cat_of( $sid ), true ) && Helper::truthy( $meta( $sid, 'META_FEATURED' ) );
}
$ok( 'bulk-update: saved on all 6', ! is_wp_error( $r ) && false === $r['dry_run'] && 6 === $r['counts']['changed'] && $all, $short( $r ) );
$r = $run( 'eventful/bulk-update-events', array( 'event_ids' => $series, 'add_categories' => array( 'Conference' ), 'set' => array( 'featured' => true ), 'dry_run' => false ) );
$ok( 'bulk-update: the same change again leaves them unchanged', ! is_wp_error( $r ) && 6 === $r['counts']['unchanged'], $short( $r ) );
$r = $run( 'eventful/bulk-update-events', array( 'event_ids' => $series, 'remove_categories' => array( 'Conference' ), 'set' => array( 'featured' => false ), 'dry_run' => false ) );
$ok( 'bulk-update: undo restores the categories', ! is_wp_error( $r ) && $snapshot === array_map( $cat_of, $series ) && ! Helper::truthy( $meta( $series[0], 'META_FEATURED' ) ), $short( $r ) );
$r = $run( 'eventful/bulk-update-events', array( 'event_ids' => array( $series[0], 999999 ), 'set' => array( 'status' => 'draft' ), 'dry_run' => false ) );
$ok( 'bulk-update: status change; an unknown id is skipped', ! is_wp_error( $r ) && 1 === $r['counts']['changed'] && 1 === $r['counts']['skipped'] && 'draft' === get_post_status( $series[0] ), $short( $r ) );
$run( 'eventful/bulk-update-events', array( 'event_ids' => array( $series[0] ), 'set' => array( 'status' => 'publish' ), 'dry_run' => false ) );
$ok( 'bulk-update: unknown set key refused', 'unknown_param' === $err( $run( 'eventful/bulk-update-events', array( 'event_ids' => $series, 'set' => array( 'title' => 'x' ) ) ) ) || 'invalid_param' === $err( $run( 'eventful/bulk-update-events', array( 'event_ids' => $series, 'set' => array( 'title' => 'x' ) ) ) ) );
$ok( 'bulk-update: status future refused (it would publish at once)', 'invalid_param' === $err( $run( 'eventful/bulk-update-events', array( 'event_ids' => $series, 'set' => array( 'status' => 'future' ), 'dry_run' => false ) ) ) && 'publish' === get_post_status( $series[1] ) );
$r = $run( 'eventful/bulk-update-events', array( 'event_ids' => $series, 'set' => array( 'featured' => true ) ) );
$ok( 'bulk-update: events on their own need no scope, dates_affected counts them once', ! is_wp_error( $r ) && 6 === $r['counts']['would_change'] && 6 === $r['counts']['dates_affected'], $short( $r ) );
$ok( 'bulk-update: more than 100 ids refused', is_wp_error( $run( 'eventful/bulk-update-events', array( 'event_ids' => range( 1, 101 ), 'set' => array( 'featured' => true ) ) ) ) );

// ─── Views ────────────────────────────────────────────────────────────────

$views_before = count( get_posts( array( 'post_type' => 'eventful', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => -1 ) ) );
$r = $run( 'eventful/upsert-view', array( 'title' => 'MCP grid', 'layout' => 'grid_layout', 'options' => array( 'eventful_event_limit' => 4 ), 'dry_run' => true ) );
$ok( 'upsert-view dry run saves nothing', ! is_wp_error( $r ) && true === $r['dry_run'] && $views_before === count( get_posts( array( 'post_type' => 'eventful', 'post_status' => 'any', 'fields' => 'ids', 'posts_per_page' => -1 ) ) ), $short( $r ) );
$r = $run( 'eventful/upsert-view', array( 'title' => 'MCP grid', 'layout' => 'grid_layout', 'options' => array( 'eventful_event_limit' => 4 ) ) );
$view = is_wp_error( $r ) ? 0 : (int) $r['view']['view']['id'];
$ok( 'upsert-view: created, published, shortcode returned', $view && 'publish' === get_post_status( $view ) && sprintf( '[eventful id="%d"]', $view ) === $r['shortcode'] && 4 === (int) $r['view']['options']['eventful_event_limit'], $short( $r ) );
$stored = (array) get_post_meta( $view, 'eventful_view_options', true );
$ok( 'upsert-view: stored with every default, as the editor saves', count( $stored ) > 30 && 4 === (int) $stored['eventful_event_limit'], (string) count( $stored ) );
$html = do_shortcode( sprintf( '[eventful id="%d"]', $view ) );
$ok( 'upsert-view: the shortcode renders events', false !== strpos( $html, 'Snapshot' ) || false !== strpos( $html, 'MCP Launch Party' ), substr( wp_strip_all_tags( $html ), 0, 200 ) );
$r = $run( 'eventful/upsert-view', array( 'view_id' => $view, 'options' => array( 'eventful_event_limit' => 2 ) ) );
$after = (array) get_post_meta( $view, 'eventful_view_options', true );
$changed = array_keys( array_filter( $after, static function ( $v, $k ) use ( $stored ) {
	return ! array_key_exists( $k, $stored ) || $stored[ $k ] !== $v;
}, ARRAY_FILTER_USE_BOTH ) );
$ok( 'upsert-view: update changes only the key sent', ! is_wp_error( $r ) && array( 'eventful_event_limit' ) === $changed && 2 === (int) $after['eventful_event_limit'], implode( ',', $changed ) );
$ok( 'upsert-view: unknown key refused', 'invalid_param' === $err( $run( 'eventful/upsert-view', array( 'view_id' => $view, 'options' => array( 'not_a_field' => 1 ) ) ) ) );
$ok( 'upsert-view: unknown layout refused', 'invalid_param' === $err( $run( 'eventful/upsert-view', array( 'view_id' => $view, 'layout' => 'spiral' ) ) ) );
// Sizes: a value without a unit gets a unit, as in the view editor.
$radius = static function ( $value ) use ( $run, $view ) {
	return $run( 'eventful/upsert-view', array( 'view_id' => $view, 'options' => array( 'eventful_event_border_radius' => $value ) ) );
};
$saved_radius = static function () use ( $view ) {
	$o = (array) get_post_meta( $view, 'eventful_view_options', true );
	return (array) ( $o['eventful_event_border_radius'] ?? array() );
};
$r = $radius( array( 'all' => '16' ) );
$ok( 'upsert-view: a size without a unit is saved in px', ! is_wp_error( $r ) && '16' === (string) ( $saved_radius()['all'] ?? '' ) && 'px' === ( $saved_radius()['unit'] ?? '' ), $short( $r ) );
$ok( 'upsert-view: the saved size is rendered with its unit', false !== strpos( do_shortcode( sprintf( '[eventful id="%d"]', $view ) ), '--eventful_event_border_radius: 16px;' ) );
$r = $radius( array( 'all' => '16', 'unit' => 'parsecs' ) );
$ok( 'upsert-view: an unknown unit is refused, nothing saved', 'invalid_param' === $err( $r ) && 'px' === ( $saved_radius()['unit'] ?? '' ), $short( $r ) );
$r = $radius( array( 'all' => '50', 'unit' => '%' ) );
$ok( 'upsert-view: a unit that is sent is kept', ! is_wp_error( $r ) && '%' === ( $saved_radius()['unit'] ?? '' ), $short( $r ) );
// A view saved without a unit before this check existed.
$old_options = (array) get_post_meta( $view, 'eventful_view_options', true );
$old_options['eventful_event_border_radius'] = array( 'all' => '12' );
update_post_meta( $view, 'eventful_view_options', $old_options );
$ok( 'an older view with a radius without a unit is rendered in px', false !== strpos( do_shortcode( sprintf( '[eventful id="%d"]', $view ) ), '--eventful_event_border_radius: 12px;' ) );
// The unit of the field's default comes first, and the editor's
// "Words (Pro)" labels in Free are not units: a limit of 5 stays 5 words there.
$set = static function ( $key, $value ) use ( $run, $view ) {
	$r = $run( 'eventful/upsert-view', array( 'view_id' => $view, 'options' => array( $key => $value ) ) );
	$o = (array) get_post_meta( $view, 'eventful_view_options', true );
	return is_wp_error( $r ) ? $r : ( $o[ $key ] ?? null );
};
$v = $set( 'advance_filter_wrapper_margin', array( 'bottom' => '30' ) );
$ok( 'upsert-view: a size without a list of units gets the unit of its default (px)', array( 'bottom' => '30', 'unit' => 'px' ) === $v, $short( $v ) );
$v = $set( 'template_content_length_type', array( 'all' => '5' ) );
$ok( 'upsert-view: a text limit without a unit keeps its meaning (Free words, Pro lines)', ( $ed['pro'] ? array( 'all' => '5', 'unit' => 'lines' ) : array( 'all' => '5' ) ) === $v, $short( $v ) );
$v = $set( 'template_content_length_type', array( 'all' => '5', 'unit' => 'words' ) );
$ok( 'upsert-view: a text limit in words is accepted', array( 'all' => '5', 'unit' => 'words' ) === $v, $short( $v ) );
if ( $ed['pro'] ) {
	$v = $set( 'eventful_popup_height', array( 'all' => '600' ) );
	$ok( 'Pro: a popup height without a unit is px, not vh', array( 'all' => '600', 'unit' => 'px' ) === $v, $short( $v ) );
	$v = $set( 'eventful_popup_height', array( 'all' => '80', 'unit' => 'vh' ) );
	$ok( 'Pro: a popup height in vh is kept', array( 'all' => '80', 'unit' => 'vh' ) === $v, $short( $v ) );
}
// Every value the editor stores can be sent, under the same key. In Pro the
// fields of Display Options and Carousel Controls sit in tab strips with an id.
foreach ( array( 'layouts', 'options' ) as $part ) {
	$read   = $run( 'eventful/get-view', array( 'view_id' => $view, 'include_defaults' => true ) );
	$stored = is_wp_error( $read ) ? array() : array_keys( (array) $read[ $part ] );
	$tabs   = 'layouts' === $part ? array( '' ) : wp_list_pluck( $run( 'eventful/get-view-schema', array( 'part' => $part ) )['tabs'], 'id' );
	$listed  = array();
	$rows    = array();
	$refused = array();
	foreach ( $tabs as $tab ) {
		$schema = $run( 'eventful/get-view-schema', array_filter( array( 'part' => $part, 'tab' => $tab ) ) );
		foreach ( is_wp_error( $schema ) ? array() : $schema['tabs'] as $t ) {
			$listed = array_merge( $listed, wp_list_pluck( $t['fields'], 'id' ) );
			foreach ( $t['fields'] as $f ) {
				if ( ! empty( $f['pro'] ) && ! $ed['pro'] ) {
					$refused[] = $f['id']; // Free refuses Pro-only fields, whatever the value.
				}
				// The defaults also hold the fields of one repeater row; views store them in the rows.
				$rows = array_merge( $rows, in_array( $f['type'], array( 'group', 'repeater' ), true ) ? wp_list_pluck( $f['children'] ?? array(), 'id' ) : array() );
			}
		}
	}
	$missing = array_values( array_diff( $stored, $listed, $rows ) );
	$ok( "get-view-schema: lists every stored key of {$part} at the top level", $stored && ! $missing, implode( ',', $missing ) );
	$dry = $run( 'eventful/upsert-view', array( 'view_id' => $view, $part => array_intersect_key( (array) $read[ $part ], array_flip( array_diff( $listed, $refused ) ) ), 'dry_run' => true ) );
	$ok( "upsert-view: accepts every stored value of {$part}", ! is_wp_error( $dry ), $short( $dry ) );
}
$ok( 'upsert-view: the id of a tab strip is not a setting', 'invalid_param' === $err( $run( 'eventful/upsert-view', array( 'view_id' => $view, 'options' => array( 'display_options_tabs' => array( 'eventful_event_border_radius' => array( 'all' => '22' ) ) ) ) ) ) );
$schema = $run( 'eventful/get-view-schema', array( 'part' => 'options', 'search' => 'eventful_event_border_radius' ) );
$ok( 'get-view-schema: a size lists its units', array( 'px', '%' ) === ( $schema['tabs'][0]['fields'][0]['units'] ?? null ), $short( $schema ) );
$r = $run( 'eventful/upsert-view', array( 'view_id' => $view, 'layout' => 'table_layout' ) );
if ( $ed['pro'] ) {
	$ok( 'Pro: a Pro layout (table) is saved', ! is_wp_error( $r ) && 'table_layout' === $r['view']['layouts']['eventful_layout_preset'], $short( $r ) );
} else {
	$ok( 'Free: a Pro layout (table) is refused with pro_required', 'pro_required' === $err( $r ), $short( $r ) );
}
$ok( 'upsert-view: a new view needs a title', 'invalid_param' === $err( $run( 'eventful/upsert-view', array( 'layout' => 'grid_layout' ) ) ) );
$r = $run( 'eventful/duplicate-view', array( 'view_id' => $view, 'title' => 'MCP grid (try)' ) );
$copy = is_wp_error( $r ) ? 0 : (int) $r['view']['view']['id'];
$ok( 'duplicate-view: a draft copy with the same values and the new title', $copy && 'draft' === get_post_status( $copy ) && 'MCP grid (try)' === get_the_title( $copy ) && get_post_meta( $view, 'eventful_view_options', true ) === get_post_meta( $copy, 'eventful_view_options', true ), $short( $r ) );

// ─── trash-items ──────────────────────────────────────────────────────────

$items = array( array( 'type' => 'event', 'id' => $id ), array( 'type' => 'venue', 'id' => $vid ), array( 'type' => 'view', 'id' => $copy ), array( 'type' => 'event', 'id' => 999999 ), array( 'type' => 'venue', 'id' => $fx['events']['jazz'] ) );
$ok( 'trash-items: an unknown type is refused by the schema', 'invalid_param' === $err( $run( 'eventful/trash-items', array( 'items' => array( array( 'type' => 'page', 'id' => 1 ) ) ) ) ) );
$r = $run( 'eventful/trash-items', array( 'items' => $items ) );
$ok( 'trash-items: dry run by default, moves nothing', ! is_wp_error( $r ) && true === $r['dry_run'] && 3 === $r['counts']['would_trash'] && 'publish' === get_post_status( $id ) && 'publish' === get_post_status( $vid ) && 'draft' === get_post_status( $copy ), $short( $r ) );
$ok( 'trash-items: an unknown id and a wrong type are skipped with a reason', ! is_wp_error( $r ) && 2 === $r['counts']['skipped'] && ! empty( $r['items'][3]['reason'] ), $short( $r ) );
$ok( 'trash-items: warns that events use the venue', ! is_wp_error( $r ) && false !== strpos( (string) ( $r['items'][1]['warning'] ?? '' ), '1 event' ), $short( is_wp_error( $r ) ? $r : $r['items'][1] ) );
$r = $run( 'eventful/trash-items', array( 'items' => $items, 'dry_run' => false ) );
$ok( 'trash-items: moved to the trash, not deleted', ! is_wp_error( $r ) && 3 === $r['counts']['trashed'] && 'trash' === get_post_status( $id ) && 'trash' === get_post_status( $vid ) && 'trash' === get_post_status( $copy ), $short( $r ) );
$r = $run( 'eventful/trash-items', array( 'items' => $items, 'dry_run' => false ) );
$ok( 'trash-items: already trashed items are skipped', ! is_wp_error( $r ) && 0 === $r['counts']['trashed'], $short( $r ) );
$ok( 'trash-items: get-event no longer finds it', 'not_found' === $err( $run( 'eventful/get-event', array( 'event_id' => $id ) ) ) );
$ok( 'trash-items: upsert-event cannot edit a trashed event', 'not_found' === $err( $run( 'eventful/upsert-event', array( 'event_id' => $id, 'title' => 'x' ) ) ) );

// ─── Recurring events ─────────────────────────────────────────────────────

$r = $run( 'eventful/upsert-event', array( 'event_id' => $fx['events']['jazz'], 'excerpt' => 'Jazz.', 'recurrence_scope' => 'all', 'dry_run' => true ) );
$ok( 'recurrence_scope on an event on its own: ignored with a warning', ! is_wp_error( $r ) && ! isset( $r['recurrence'] ) && false !== strpos( wp_json_encode( $r['meta']['warnings'] ?? array() ), 'recurrence_scope' ), $short( $r ) );
$ok( 'recurrence_scope alone changes nothing on an event on its own', 'invalid_param' === $err( $run( 'eventful/upsert-event', array( 'event_id' => $fx['events']['jazz'], 'recurrence_scope' => 'this' ) ) ) );
$ok( 'recurrence_scope: unknown value refused', 'invalid_param' === $err( $run( 'eventful/upsert-event', array( 'event_id' => $fx['events']['jazz'], 'title' => 'x', 'recurrence_scope' => 'some' ) ) ) );

$rec    = '\ThemeAtelier\EventfulCore\Standalone\Recurrence';
$recurs = ! $tec && ( class_exists( '\ThemeAtelier\EventfulPro\Calendar\Recurrence\Recurring' ) || class_exists( '\ThemeAtelier\EventfulCore\Standalone\Recurring\Recurring' ) );
$state  = static function ( $eid ) use ( $meta ) {
	clean_post_cache( $eid );
	return get_the_title( $eid ) . '|' . substr( (string) $meta( $eid, 'META_START' ), 0, 16 ) . '|' . get_post_status( $eid ) . '|' . $meta( $eid, 'META_COST' ) . '|' . trim( wp_strip_all_tags( (string) get_post_field( 'post_content', $eid ) ) );
};
if ( $recurs ) {
	// Weekly from Monday 2036-01-07, five dates.
	$weekly = static function ( $title ) use ( $rec ) {
		$req = new WP_REST_Request( 'POST', '/eventful/v1/admin/events' );
		$req->set_header( 'content-type', 'application/json' );
		$req->set_body( wp_json_encode( array(
			'title'   => $title,
			'status'  => 'publish',
			'details' => array( 'start_date' => '2036-01-07', 'start_time' => '10:00', 'end_date' => '2036-01-07', 'end_time' => '11:00', 'all_day' => false, 'cost' => '5', 'recurrence' => array( 'rules' => array( array( 'type' => 'weekly', 'end' => array( 'type' => 'after', 'count' => 5 ) ) ) ) ),
		) ) );
		$first = (int) ( rest_do_request( $req )->get_data()['id'] ?? 0 );
		return array_merge( array( $first ), $first ? $rec::occurrences( $first ) : array() );
	};
	$titles = static function ( array $ids ) {
		return array_map( 'get_the_title', $ids );
	};

	$w = $weekly( 'Yoga' );
	$ok( 'recurring: five dates to work with', 5 === count( $w ), implode( ',', $w ) );
	$g = $run( 'eventful/get-event', array( 'event_id' => $w[2] ) );
	$ok( 'recurring: get-event says which recurring event it is a date of', ! is_wp_error( $g ) && array( 'first_event_id' => $w[0], 'is_first' => false, 'dates' => 5 ) === ( $g['event']['recurrence'] ?? null ), $short( $g ) );
	$g = $run( 'eventful/get-event', array( 'event_id' => $fx['events']['jazz'] ) );
	$ok( 'recurring: get-event has no recurrence on an event on its own', ! is_wp_error( $g ) && ! isset( $g['event']['recurrence'] ) );

	$was = array_map( $state, $w );
	foreach ( array( 'first' => 0, 'another' => 2 ) as $which => $i ) {
		foreach ( array( true, false ) as $dry ) {
			$r = $run( 'eventful/upsert-event', array( 'event_id' => $w[ $i ], 'title' => 'No scope', 'dry_run' => $dry ) );
			$j = is_wp_error( $r ) ? json_decode( $r->get_error_message(), true ) : array();
			$ok( "recurring: a change of the $which date without a scope is refused" . ( $dry ? ' (dry run)' : '' ), 'recurrence_scope_needed' === $err( $r ) && 5 === ( $j['error']['details']['dates'] ?? 0 ) && $was === array_map( $state, $w ), $short( $r ) );
		}
	}

	// Only this date: it stays as changed when the series is edited later.
	$r = $run( 'eventful/upsert-event', array( 'event_id' => $w[2], 'title' => 'Yoga with guest', 'start' => '2036-01-21 15:00', 'description' => 'Guest teacher', 'recurrence_scope' => 'this', 'dry_run' => true ) );
	$ok( 'recurring, this: the dry run says one date and saves nothing', ! is_wp_error( $r ) && 1 === $r['recurrence']['dates_affected'] && $was === array_map( $state, $w ), $short( $r ) );
	$r = $run( 'eventful/upsert-event', array( 'event_id' => $w[2], 'title' => 'Yoga with guest', 'start' => '2036-01-21 15:00', 'description' => 'Guest teacher', 'recurrence_scope' => 'this' ) );
	$ok( 'recurring, this: only that date changed', ! is_wp_error( $r ) && 'Yoga with guest|2036-01-21 15:00|publish|5|Guest teacher' === $state( $w[2] ) && array( 'Yoga', 'Yoga', 'Yoga', 'Yoga' ) === $titles( array( $w[0], $w[1], $w[3], $w[4] ) ), $state( $w[2] ) );
	$ok( 'recurring, this: it is an event on its own now', ! is_wp_error( $r ) && ! isset( $r['event']['recurrence'] ) && 5 === $r['recurrence']['dates'] );
	$r = $run( 'eventful/upsert-event', array( 'event_id' => $w[0], 'cost' => '9', 'description' => 'Bring a mat', 'recurrence_scope' => 'all' ) );
	$ok( 'recurring, all: the first event\'s change reaches the other dates, the description too', ! is_wp_error( $r ) && 4 === $r['recurrence']['dates_affected'] && 'Yoga|2036-01-14 10:00|publish|9|Bring a mat' === $state( $w[1] ) && 'Yoga|2036-02-04 10:00|publish|9|Bring a mat' === $state( $w[4] ), $state( $w[1] ) );
	$ok( 'recurring, all: the date changed on its own is left alone', 'Yoga with guest|2036-01-21 15:00|publish|5|Guest teacher' === $state( $w[2] ) && array( $w[1], $w[3], $w[4] ) === $rec::occurrences( $w[0] ), $state( $w[2] ) );

	// All, from another date: every date gets it; the day cannot move.
	$r = $run( 'eventful/upsert-event', array( 'event_id' => $w[3], 'title' => 'Morning yoga', 'start' => '2036-01-28 08:00', 'description' => 'Early', 'recurrence_scope' => 'all' ) );
	$ok( 'recurring, all from another date: title, time and description on every date', ! is_wp_error( $r ) && 'Morning yoga|2036-01-07 08:00|publish|9|Early' === $state( $w[0] ) && 'Morning yoga|2036-02-04 08:00|publish|9|Early' === $state( $w[4] ) && 'Morning yoga|2036-01-28 08:00|publish|9|Early' === $state( $w[3] ), $state( $w[0] ) . ' / ' . $state( $w[4] ) );
	$ok( 'recurring, all from another date: another day is refused', 'invalid_param' === $err( $run( 'eventful/upsert-event', array( 'event_id' => $w[3], 'start' => '2036-01-29 08:00', 'recurrence_scope' => 'all' ) ) ) && '2036-01-28 08:00' === substr( $meta( $w[3], 'META_START' ), 0, 16 ) );

	// This and the following ones.
	$w = $weekly( 'Pottery' );
	$r = $run( 'eventful/upsert-event', array( 'event_id' => $w[3], 'cost' => '12', 'recurrence_scope' => 'upcoming', 'dry_run' => true ) );
	$ok( 'recurring, upcoming: the dry run counts this date and the later one', ! is_wp_error( $r ) && 2 === $r['recurrence']['dates_affected'], $short( $r ) );
	$r = $run( 'eventful/upsert-event', array( 'event_id' => $w[3], 'cost' => '12', 'description' => 'New room', 'recurrence_scope' => 'upcoming' ) );
	$ok( 'recurring, upcoming: later dates changed, earlier ones not', ! is_wp_error( $r ) && 'Pottery|2036-02-04 10:00|publish|12|New room' === $state( $w[4] ) && 'Pottery|2036-01-21 10:00|publish|5|' === $state( $w[2] ) && array( $w[4] ) === $rec::occurrences( $w[3] ) && array( $w[1], $w[2] ) === $rec::occurrences( $w[0] ), $state( $w[4] ) . ' / ' . $state( $w[2] ) );

	// Only the first date: the others keep their status and content.
	$w = $weekly( 'Choir' );
	$r = $run( 'eventful/upsert-event', array( 'event_id' => $w[0], 'title' => 'Choir (cancelled)', 'status' => 'draft', 'recurrence_scope' => 'this' ) );
	$ok( 'recurring, this on the first date: draft, the other dates stay published', ! is_wp_error( $r ) && 'draft' === get_post_status( $w[0] ) && 'Choir|2036-01-14 10:00|publish|5|' === $state( $w[1] ) && 'publish' === get_post_status( $w[4] ) && array( $w[2], $w[3], $w[4] ) === $rec::occurrences( $w[1] ), $state( $w[1] ) );
	$r = $run( 'eventful/upsert-event', array( 'event_id' => $w[3], 'recurrence_scope' => 'this' ) );
	$ok( 'recurring: recurrence_scope this alone takes a date out of the series', ! is_wp_error( $r ) && ! $rec::is_occurrence( $w[3] ) && array( $w[2], $w[4] ) === $rec::occurrences( $w[1] ), $short( $r ) );

	// Bulk.
	$w    = $weekly( 'Chess' );
	$was  = array_map( $state, $w );
	$bulk = array( 'event_ids' => array( $w[0], $w[2], $fx['events']['jazz'] ), 'set' => array( 'cost' => '7' ) );
	$r    = $run( 'eventful/bulk-update-events', $bulk + array( 'dry_run' => false ) );
	$ok( 'bulk-update: dates of a recurring event without a scope are skipped, others changed', ! is_wp_error( $r ) && 2 === $r['counts']['skipped'] && 1 === $r['counts']['changed'] && 1 === $r['counts']['dates_affected'] && 5 === $r['events'][0]['recurrence']['dates'] && $was === array_map( $state, $w ), $short( $r ) );
	$r = $run( 'eventful/bulk-update-events', $bulk + array( 'recurrence_scope' => 'all' ) );
	$ok( 'bulk-update, all: the dry run counts every date once', ! is_wp_error( $r ) && 1 === $r['counts']['would_change'] && 5 === $r['counts']['dates_affected'] && 2 === $r['counts']['unchanged'] && $was === array_map( $state, $w ), $short( $r ) );
	$r = $run( 'eventful/bulk-update-events', $bulk + array( 'recurrence_scope' => 'all', 'dry_run' => false ) );
	$ok( 'bulk-update, all: every date changed', ! is_wp_error( $r ) && 5 === $r['counts']['dates_affected'] && array( '7', '7', '7', '7', '7' ) === array_map( static function ( $eid ) use ( $meta ) {
		return $meta( $eid, 'META_COST' );
	}, $w ), $short( $r ) );
	$r = $run( 'eventful/bulk-update-events', array( 'event_ids' => array( $w[1], $w[2] ), 'set' => array( 'status' => 'draft' ), 'recurrence_scope' => 'this', 'dry_run' => false ) );
	$ok( 'bulk-update, this: only the listed dates', ! is_wp_error( $r ) && 2 === $r['counts']['dates_affected'] && array( 'publish', 'draft', 'draft', 'publish', 'publish' ) === array_map( 'get_post_status', $w ) && array( $w[3], $w[4] ) === $rec::occurrences( $w[0] ), $short( $r ) );
	$ok( 'bulk-update: upcoming is refused', 'invalid_param' === $err( $run( 'eventful/bulk-update-events', $bulk + array( 'recurrence_scope' => 'upcoming' ) ) ) );

	// Trash.
	$w  = $weekly( 'Film club' );
	$in = array( array( 'type' => 'event', 'id' => $w[1] ), array( 'type' => 'event', 'id' => $w[0] ), array( 'type' => 'event', 'id' => $w[4] ) );
	$r  = $run( 'eventful/trash-items', array( 'items' => $in ) );
	$ok( 'trash-items: the dry run counts every date of the recurring event once', ! is_wp_error( $r ) && 5 === $r['counts']['would_trash'] && 3 === ( $r['items'][1]['also_trashes'] ?? 0 ) && 1 === $r['counts']['skipped'] && 5 === count( array_keys( array_map( 'get_post_status', $w ), 'publish', true ) ), $short( $r ) );
	$r = $run( 'eventful/trash-items', array( 'items' => $in, 'dry_run' => false ) );
	$ok( 'trash-items: as many dates go to the trash as the dry run said', ! is_wp_error( $r ) && 5 === $r['counts']['trashed'] && 1 === $r['counts']['skipped'] && 5 === count( array_keys( array_map( 'get_post_status', $w ), 'trash', true ) ), $short( $r ) );
	$w = $weekly( 'Book club' );
	$r = $run( 'eventful/trash-items', array( 'items' => array( array( 'type' => 'event', 'id' => $w[2] ) ), 'dry_run' => false ) );
	$ok( 'trash-items: another date goes alone', ! is_wp_error( $r ) && 1 === $r['counts']['trashed'] && 'trash' === get_post_status( $w[2] ) && 'publish' === get_post_status( $w[0] ) && array( $w[1], $w[3], $w[4] ) === $rec::occurrences( $w[0] ), $short( $r ) );
} elseif ( ! $tec ) {
	// Dates left by Eventful Pro, which is off: nothing copies one to the
	// others, so they are changed and trashed as events on their own.
	list( $a, $b ) = array( $fx['events']['series5'], $fx['events']['series6'] );
	$rec::set_rules( $a, array( 'rules' => array( array( 'type' => 'weekly', 'end' => array( 'type' => 'never' ) ) ) ) );
	update_post_meta( $b, $rec::META_OF, $a );
	$r = $run( 'eventful/upsert-event', array( 'event_id' => $b, 'excerpt' => 'On its own.' ) );
	$ok( 'dates left by Eventful Pro: changed without a scope', ! is_wp_error( $r ) && 'On its own.' === get_post_field( 'post_excerpt', $b ), $short( $r ) );
	$r = $run( 'eventful/trash-items', array( 'items' => array( array( 'type' => 'event', 'id' => $a ) ) ) );
	$ok( 'dates left by Eventful Pro: the trash takes one', ! is_wp_error( $r ) && 1 === $r['counts']['would_trash'] && ! isset( $r['items'][0]['also_trashes'] ), $short( $r ) );
	delete_post_meta( $b, $rec::META_OF );
	$rec::set_rules( $a, array( 'rules' => array() ) );
}

// ─── Author ───────────────────────────────────────────────────────────────

$author = wp_insert_user( array( 'user_login' => 'mcp-w-author', 'user_pass' => wp_generate_password(), 'user_email' => 'mcp-w-author@example.invalid', 'role' => 'author' ) );
wp_set_current_user( $author );
$can_create = Helper::can( 'event', 'edit_posts' );
if ( $can_create ) {
	$r = $run( 'eventful/upsert-event', array( 'title' => 'Author draft', 'start' => '2035-11-01 10:00' ) );
	$mine = is_wp_error( $r ) ? 0 : (int) $r['event']['id'];
	$ok( 'author: creates a draft', $mine && 'draft' === get_post_status( $mine ), $short( $r ) );
	$can_publish = Helper::can( 'event', 'publish_posts' );
	$r = $run( 'eventful/upsert-event', array( 'event_id' => $mine, 'status' => 'publish' ) );
	$ok( 'author: publishing follows the role (' . ( $can_publish ? 'may publish' : 'may not publish' ) . ')', $can_publish ? ! is_wp_error( $r ) : 'forbidden' === $err( $r ), $short( $r ) );
} else {
	$ok( 'author: may not create events in this mode', is_wp_error( $run( 'eventful/upsert-event', array( 'title' => 'Author draft', 'start' => '2035-11-01 10:00' ) ) ) );
}
$r = $run( 'eventful/upsert-event', array( 'event_id' => $fx['events']['jazz'], 'title' => 'Hijacked' ) );
$ok( 'author: cannot edit someone else\'s event', is_wp_error( $r ) && 'Snapshot Jazz Night' === get_the_title( $fx['events']['jazz'] ), $short( $r ) );
$r = $run( 'eventful/trash-items', array( 'items' => array( array( 'type' => 'event', 'id' => $fx['events']['jazz'] ) ), 'dry_run' => false ) );
$ok( 'author: cannot trash someone else\'s event', ( is_wp_error( $r ) || 0 === $r['counts']['trashed'] ) && 'publish' === get_post_status( $fx['events']['jazz'] ), $short( $r ) );
$ok( 'author: cannot create views', is_wp_error( $run( 'eventful/upsert-view', array( 'title' => 'x', 'layout' => 'grid_layout' ) ) ) );
wp_set_current_user( $admin );

// ─── The MCP server ───────────────────────────────────────────────────────

if ( class_exists( '\WP\MCP\Core\McpAdapter' ) ) {
	$route = '/' . \ThemeAtelier\EventfulCore\Mcp\Server::REST_NS . '/' . \ThemeAtelier\EventfulCore\Mcp\Server::ROUTE;
	$rpc   = static function ( array $body, $session = '' ) use ( $route ) {
		$req = new WP_REST_Request( 'POST', $route );
		$req->set_header( 'Content-Type', 'application/json' );
		$req->set_header( 'Accept', 'application/json, text/event-stream' );
		if ( $session ) {
			$req->set_header( 'Mcp-Session-Id', $session );
		}
		$req->set_body( wp_json_encode( $body ) );
		$res = rest_do_request( $req );
		return array( json_decode( wp_json_encode( $res->get_data() ), true ), $res->get_headers() );
	};
	list( , $headers ) = $rpc( array( 'jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => array( 'protocolVersion' => '2025-06-18', 'capabilities' => new stdClass(), 'clientInfo' => array( 'name' => 'test', 'version' => '1' ) ) ) );
	$session = '';
	foreach ( $headers as $k => $v ) {
		if ( 'mcp-session-id' === strtolower( $k ) ) {
			$session = $v;
		}
	}
	list( $data ) = $rpc( array( 'jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => array( 'name' => 'eventful-upsert-event', 'arguments' => array( 'title' => 'Via MCP server', 'start' => '2035-12-01 19:00' ) ) ), $session );
	$text = isset( $data['result']['content'][0]['text'] ) ? json_decode( $data['result']['content'][0]['text'], true ) : array();
	$ok( 'MCP server: tools/call upsert-event creates a draft', isset( $text['event']['id'] ) && 'draft' === get_post_status( (int) $text['event']['id'] ), substr( wp_json_encode( $data ), 0, 300 ) );
} else {
	echo "skip MCP server checks: the MCP Adapter plugin is not active\n";
}

echo $fail ? "FAILED: $fail\n" : "all ok\n";
if ( $fail ) {
	exit( 1 );
}
