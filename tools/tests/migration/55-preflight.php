<?php
/**
 * D-38: preflight blockers disable "Start migration" and stop the engine;
 * the start form needs the typed confirmation and every acknowledgement.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Preflight;

$fx = evfm_fx();
evfm_reset();

$codes = static function () {
	return array_map(
		static function ( $b ) {
			return $b[0];
		},
		Preflight::run()['blockers']
	);
};
$confirm_html = static function () {
	ob_start();
	Migration::render_step( 'confirm' );
	return (string) ob_get_clean();
};
$start_disabled = static function ( $html ) {
	return (bool) preg_match( '#<button type="submit" class="button button-primary"\s+disabled#', $html );
};

$pre = Preflight::run();
evft_ok( 'fixtures: no blockers, backup acknowledgement required', ! $pre['blockers'] && in_array( 'backup', $pre['acks'], true ), wp_json_encode( $pre['blockers'] ) );
evft_ok( 'counts what will be copied', $pre['counts']['event']['copy'] > 0 && $pre['counts']['category'] > 0, wp_json_encode( $pre['counts'] ) );
$html = $confirm_html();
evft_ok( 'no blockers: Start migration enabled', false !== strpos( $html, 'Start migration' ) && ! $start_disabled( $html ) );

$blocked = static function ( $label, $code ) use ( $codes, $confirm_html, $start_disabled ) {
	$html = $confirm_html();
	$r    = Engine::start( array( 'backup', 'theme' ) );
	evft_ok( "{$label}: blocker '{$code}', Start migration disabled, engine refuses", in_array( $code, $codes(), true ) && $start_disabled( $html ) && is_wp_error( $r ) && 'eventful_blocked' === $r->get_error_code() && ! Engine::state(), wp_json_encode( $codes() ) );
};

// Recurring events (TEC Pro's recurrence meta). Added and removed on a test
// copy of the meta row only; TEC's own rows stay as they were.
// Every edition copies them (D-72, D-88; 59-recurring). A site can turn that
// off; then they block.
$e = (int) $fx['events']['misc'];
add_post_meta( $e, Ids::tec( 'META_RECURRENCE' ), array( 'rules' => array( array( 'type' => 'Every Week' ) ) ) );
evft_ok( 'recurring events are not a blocker', ! in_array( 'recurring', $codes(), true ), wp_json_encode( $codes() ) );
add_filter( 'eventful_migration_recurring_supported', '__return_false' );
$blocked( 'recurring events, copying them turned off', 'recurring' );
remove_filter( 'eventful_migration_recurring_supported', '__return_false' );
delete_post_meta( $e, Ids::tec( 'META_RECURRENCE' ) );

// A series (TEC Pro's series post type), created and deleted by the test.
$series = wp_insert_post( array( 'post_type' => Ids::tec( 'SERIES' ), 'post_title' => 'EVFM series', 'post_status' => 'publish' ) );
evft_ok( 'a series is not a blocker', ! in_array( 'recurring', $codes(), true ), wp_json_encode( $codes() ) );
wp_delete_post( $series, true );

// Tickets / RSVPs (Event Tickets stores the event ID on the ticket post):
// an RSVP, then a Tickets Commerce ticket. With Event Tickets active they
// block the move.
$warning_codes = static function () {
	return array_map(
		static function ( $w ) {
			return $w[0];
		},
		Preflight::run()['warnings']
	);
};
add_filter( 'eventful_migration_ticketing_active', '__return_true' );
foreach ( array( '_tribe_rsvp_for_event' => 'RSVP', '_tec_tickets_commerce_event' => 'Tickets Commerce ticket' ) as $key => $what ) {
	$ticket = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'EVFM ' . $what, 'post_status' => 'publish' ) );
	add_post_meta( $ticket, $key, $e );
	$blocked( 'Event Tickets active, event with a ' . $what, 'tickets' );
	wp_delete_post( $ticket, true );
}

// Not counted: a trashed ticket, and a ticket whose event was deleted.
$ticket = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'EVFM trashed RSVP', 'post_status' => 'trash' ) );
add_post_meta( $ticket, '_tribe_rsvp_for_event', $e );
evft_ok( 'a trashed ticket does not block', ! in_array( 'tickets', $codes(), true ), wp_json_encode( $codes() ) );
wp_delete_post( $ticket, true );
$ticket = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'EVFM orphan RSVP', 'post_status' => 'publish' ) );
add_post_meta( $ticket, '_tribe_rsvp_for_event', PHP_INT_MAX );
evft_ok( 'a ticket on a deleted event does not block', ! in_array( 'tickets', $codes(), true ), wp_json_encode( $codes() ) );
wp_delete_post( $ticket, true );
remove_filter( 'eventful_migration_ticketing_active', '__return_true' );

// Tickets left by an Event Tickets that is no longer active: a warning, the
// move can start.
add_filter( 'eventful_migration_ticketing_active', '__return_false' );
$ticket = wp_insert_post( array( 'post_type' => 'post', 'post_title' => 'EVFM leftover RSVP', 'post_status' => 'publish' ) );
add_post_meta( $ticket, '_tribe_rsvp_for_event', $e );
$pre = Preflight::run();
evft_ok( 'Event Tickets inactive, leftover RSVP: a warning, not a blocker', ! $pre['blockers'] && in_array( 'tickets-leftover', $warning_codes(), true ), wp_json_encode( array( $pre['blockers'], $pre['warnings'] ) ) );
evft_ok( 'leftover RSVP: Start migration enabled', ! $start_disabled( $confirm_html() ) );
wp_delete_post( $ticket, true );
remove_filter( 'eventful_migration_ticketing_active', '__return_false' );

// An older Eventful Pro active.
$old = static function ( $v ) {
	$v['Eventful Pro'] = '2.5.4';
	return $v;
};
add_filter( 'eventful_migration_plugin_versions', $old );
$blocked( 'Eventful Pro 2.5.4 active', 'versions' );
remove_filter( 'eventful_migration_plugin_versions', $old );

// Paused (owner switch).
update_option( Migration::SWITCH_OPTION, 'no' );
$html = $confirm_html();
$r    = Engine::start( array( 'backup' ) );
evft_ok( 'paused: no form, engine refuses', in_array( 'paused', $codes(), true ) && false === strpos( $html, 'Start migration' ) && false !== strpos( $html, Migration::paused_message() ) && is_wp_error( $r ) );
delete_option( Migration::SWITCH_OPTION );

// The start form.
$pre = Preflight::run();
$v   = Migration::validate_start( array( 'ack' => array( 'backup' ) ), $pre );
evft_ok( 'start without the typed confirmation refused', is_wp_error( $v ) && 'eventful_confirm' === $v->get_error_code() );
$v = Migration::validate_start( array( 'confirm' => 'switch', 'ack' => array( 'backup' ) ), $pre );
evft_ok( 'confirmation is case-sensitive', is_wp_error( $v ) && 'eventful_confirm' === $v->get_error_code() );
$v = Migration::validate_start( array( 'confirm' => Migration::CONFIRM ), $pre );
evft_ok( 'start without the backup acknowledgement refused', is_wp_error( $v ) && 'eventful_ack' === $v->get_error_code() );
$v = Migration::validate_start( array( 'confirm' => ' ' . Migration::CONFIRM . ' ', 'ack' => array( 'backup' ) ), $pre );
evft_ok( 'confirmation and acknowledgements: start accepted', true === $v );
$r = Engine::start( array() );
evft_ok( 'engine without acknowledgements refuses', is_wp_error( $r ) && 'eventful_ack' === $r->get_error_code() );

evfm_reset();
evft_done( 'preflight (' . getenv( 'EVF_FIXTURE' ) . ')' );
