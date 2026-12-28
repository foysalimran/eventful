<?php
/**
 * Event Tickets test (real plugin, no mocks). EVF_ET_STEP:
 *   fixture  add, through Event Tickets' own API, an RSVP with one attendee to
 *            one TEC event and a Tickets Commerce ticket with one attendee (and
 *            its order) to another; print the ticket meta keys it wrote.
 *            EVF_ET_RSVP=v2 (default for new installs: a Tickets Commerce ticket
 *            of type tc-rsvp) or v1 (legacy tribe_rsvp_tickets; run with
 *            _rsvp-v1.php).
 *   state    one JSON line: TEC data checksum (TEC's rewrite-flush timestamp
 *            left out, see migration/_checksum.php), ticket data checksum per
 *            part, Eventful copies, mode, migration state, scan count.
 *   confirm  render the Migration Center's confirm step and the engine start;
 *            one JSON line: blocker codes, Start disabled, engine error code.
 */
require dirname( __DIR__ ) . '/migration/_lib.php';

use ThemeAtelier\EventfulCore\Compat\Scanner;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Preflight;

const EVFET_TYPES = array( 'tribe_rsvp_tickets', 'tribe_rsvp_attendees', 'tec_tc_ticket', 'tec_tc_attendee', 'tec_tc_order' );

/** Every row Event Tickets owns: its posts, their meta, term links and comments, its tables, and ticket meta on events. */
function evfet_parts() {
	global $wpdb;
	$in    = "'" . implode( "','", EVFET_TYPES ) . "'";
	$parts = array(
		'posts'      => $wpdb->get_results( "SELECT * FROM {$wpdb->posts} WHERE post_type IN ({$in}) ORDER BY ID", ARRAY_A ),
		'postmeta'   => $wpdb->get_results( "SELECT m.* FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type IN ({$in}) ORDER BY m.meta_id", ARRAY_A ),
		'term_links' => $wpdb->get_results( "SELECT tr.* FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type IN ({$in}) ORDER BY tr.object_id, tr.term_taxonomy_id", ARRAY_A ),
		'comments'   => $wpdb->get_results( "SELECT c.* FROM {$wpdb->comments} c INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID AND p.post_type IN ({$in}) ORDER BY c.comment_ID", ARRAY_A ),
		'event_ticket_meta' => $wpdb->get_results( "SELECT * FROM {$wpdb->postmeta} WHERE meta_key LIKE '\\_tribe\\_ticket%' OR meta_key LIKE '\\_tribe\\_rsvp%' OR meta_key LIKE '\\_tec\\_tickets%' OR meta_key LIKE '\\_ticket%' ORDER BY meta_id", ARRAY_A ),
	);
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'tec_' ) . '%' ) ) as $t ) {
		$parts[ 'table ' . substr( $t, strlen( $wpdb->prefix ) ) ] = $wpdb->get_results( "SELECT * FROM `{$t}`", ARRAY_A );
	}
	$counts = array();
	foreach ( EVFET_TYPES as $type ) {
		$counts[ $type ] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s", $type ) );
	}
	return array( array_map( 'md5', array_map( 'serialize', $parts ) ), $counts );
}

$step = getenv( 'EVF_ET_STEP' );

if ( 'fixture' === $step ) {
	tribe_update_option( 'tickets_commerce_enabled', true );
	$events = get_posts( array( 'post_type' => 'tribe_events', 'post_status' => 'publish', 'numberposts' => 2, 'orderby' => 'ID', 'order' => 'ASC', 'fields' => 'ids' ) );
	if ( count( $events ) < 2 ) {
		WP_CLI::error( 'Need two published TEC events.' );
	}
	$tc = tribe( \TEC\Tickets\Commerce\Module::class );
	if ( 'v1' === getenv( 'EVF_ET_RSVP' ) ) {
		$rsvp      = Tribe__Tickets__RSVP::get_instance();
		$rsvp_id   = $rsvp->ticket_add( $events[0], array( 'ticket_name' => 'EVF RSVP', 'ticket_description' => 'Real RSVP', 'tribe-ticket' => array( 'mode' => 'own', 'capacity' => 50 ) ) );
		$rsvp_obj  = $rsvp->get_ticket( $events[0], $rsvp_id );
		$attendee1 = $rsvp->create_attendee_for_ticket( $rsvp_obj, array( 'full_name' => 'Rae Rsvp', 'email' => 'rsvp@example.invalid', 'order_status' => 'yes', 'optout' => true ) );
	} else {
		$rsvp_id   = $tc->ticket_add( $events[0], array( 'ticket_name' => 'EVF RSVP', 'ticket_description' => 'Real RSVP', 'ticket_type' => 'tc-rsvp', 'tribe-ticket' => array( 'mode' => 'own', 'capacity' => 50 ) ) );
		$attendee1 = $tc->create_attendee( (int) $rsvp_id, array( 'full_name' => 'Rae Rsvp', 'email' => 'rsvp@example.invalid', 'send_ticket_email' => false ) );
	}
	$tc_id     = $tc->ticket_add( $events[1], array( 'ticket_name' => 'EVF Ticket', 'ticket_description' => 'Real Tickets Commerce ticket', 'ticket_price' => '10', 'tribe-ticket' => array( 'mode' => 'own', 'capacity' => 20 ) ) );
	$attendee2 = $tc->create_attendee( (int) $tc_id, array( 'full_name' => 'Tia Ticket', 'email' => 'tc@example.invalid', 'send_ticket_email' => false ) );
	global $wpdb;
	$keys = $wpdb->get_col( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key IN ('_tribe_rsvp_for_event','_tribe_tpp_for_event','_tec_tickets_commerce_event','_tribe_wooticket_for_event','_tribe_eddticket_for_event') ORDER BY meta_key" );
	echo wp_json_encode(
		array(
			'events'     => $events,
			'rsvp'       => $rsvp_id,
			'rsvp_type'  => get_post_type( $rsvp_id ) . ( get_post_meta( $rsvp_id, '_type', true ) ? '/' . get_post_meta( $rsvp_id, '_type', true ) : '' ),
			'rsvp_ver'   => (string) apply_filters( 'tec_tickets_rsvp_version', '' ),
			'attendee1'  => is_object( $attendee1 ) ? $attendee1->ID : ( is_wp_error( $attendee1 ) ? $attendee1->get_error_message() : $attendee1 ),
			'tc'         => $tc_id,
			'tc_type'    => get_post_type( $tc_id ),
			'attendee2'  => is_object( $attendee2 ) ? $attendee2->ID : ( is_wp_error( $attendee2 ) ? $attendee2->get_error_message() : $attendee2 ),
			'link_keys'  => $keys,
			'et_version' => Tribe__Tickets__Main::VERSION,
		)
	) . "\n";
	return;
}

if ( 'state' === $step ) {
	$tec = evfm_tec_parts();
	unset( $tec['option tribe_last_generate_rewrite_rules'] );
	list( $et, $counts ) = evfet_parts();
	$scan = Scanner::counts();
	echo wp_json_encode(
		array(
			'tec'       => md5( serialize( $tec ) ),
			'et'        => md5( serialize( $et ) ),
			'et_parts'  => $et,
			'et_counts' => $counts,
			'copies'    => evfm_copy_count(),
			'eventful'  => evfm_eventful_posts(),
			'mode'      => Mode::provider(),
			'run'       => Engine::state() ? 'yes' : 'no',
			'with_tickets' => isset( $scan['with_tickets'] ) ? $scan['with_tickets'] : null,
		)
	) . "\n";
	return;
}

if ( 'confirm' === $step ) {
	$pre = Preflight::run();
	ob_start();
	Migration::render_step( 'confirm' );
	$html = (string) ob_get_clean();
	$r    = Engine::start( array( 'backup', 'theme' ) );
	echo wp_json_encode(
		array(
			'blockers'       => array_map( static function ( $b ) { return $b[0]; }, $pre['blockers'] ),
			'messages'       => array_map( static function ( $b ) { return wp_strip_all_tags( (string) ( $b[1] ?? '' ) ); }, $pre['blockers'] ),
			'start_button'   => false !== strpos( $html, 'Start migration' ),
			'start_disabled' => (bool) preg_match( '#<button type="submit" class="button button-primary"\s+disabled#', $html ),
			'engine'         => is_wp_error( $r ) ? $r->get_error_code() : 'STARTED',
			'run_after'      => Engine::state() ? 'yes' : 'no',
		)
	) . "\n";
	return;
}
WP_CLI::error( 'Set EVF_ET_STEP to fixture, state or confirm.' );
