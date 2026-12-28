<?php
/**
 * D-53: the Calendar Mode REST routes the React screen uses (Mode_Rest):
 * status, preflight, start (confirmations), continue (time-boxed slices until
 * done), the kill switch, verify only after a failed verification, return to
 * The Events Calendar, rollback (typed confirmation) and permissions. The
 * Events Calendar's data is never changed.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;

evfm_reset();
global $wp_rest_server;
$wp_rest_server = null;
$admin          = get_user_by( 'login', 'evfsnap' )->ID;
$call           = static function ( $method, $route, array $params = array(), $as = 0 ) use ( $admin ) {
	wp_set_current_user( $as ? $as : $admin );
	$req = new WP_REST_Request( $method, '/eventful/v1/admin' . $route );
	foreach ( $params as $k => $v ) {
		$req->set_param( $k, $v );
	}
	$res = rest_do_request( $req );
	return array( $res->get_status(), $res->get_data() );
};
$before = evfm_tec_checksum();
$own    = \ThemeAtelier\EventfulCore\Standalone\Admin\Mode_Page::counts( \ThemeAtelier\EventfulCore\Ids::SET_EVENTFUL )['events']; // The fixture's own Eventful event.

// Status and preflight.
list( $code, $s ) = $call( 'GET', '/mode' );
evft_ok( 'status: TEC mode, TEC data, no run', 200 === $code && Mode::TEC === $s['provider'] && $s['tec_data'] && null === $s['run'] && $s['switch_enabled'], wp_json_encode( array( $code, $s['provider'] ?? null ) ) );
list( $code, $p ) = $call( 'GET', '/migration/preflight' );
evft_ok( 'preflight: counts, confirmations, confirm word', 200 === $code && $p['counts']['events'] > 0 && is_array( $p['acks'] ) && Migration::CONFIRM === $p['confirm'] && isset( $p['slugs']['total'], $p['content']['total'] ), wp_json_encode( $p['counts'] ?? null ) );

// Permissions.
$ed = wp_insert_user( array( 'user_login' => 'evf_mode_editor', 'user_pass' => wp_generate_password(), 'role' => 'editor', 'user_email' => 'mode-editor@example.invalid' ) );
list( $code ) = $call( 'POST', '/migration/start', array( 'ack' => $p['acks'], 'confirm' => 'SWITCH' ), $ed );
evft_ok( 'editor: start refused', in_array( $code, array( 401, 403 ), true ) && ! Engine::state(), (string) $code );

// Start: wrong word, missing confirmation, kill switch.
list( $code ) = $call( 'POST', '/migration/start', array( 'ack' => $p['acks'], 'confirm' => 'switch please' ) );
evft_ok( 'start: wrong confirmation word refused (400)', 400 === $code && ! Engine::state() );
if ( $p['acks'] ) {
	list( $code ) = $call( 'POST', '/migration/start', array( 'ack' => array(), 'confirm' => 'SWITCH' ) );
	evft_ok( 'start: missing confirmations refused (400)', 400 === $code && ! Engine::state() );
}
update_option( Migration::SWITCH_OPTION, 'off' );
list( $code, $err ) = $call( 'POST', '/migration/start', array( 'ack' => $p['acks'], 'confirm' => 'SWITCH' ) );
evft_ok( 'start: kill switch pauses it (400, paused)', 400 === $code && 'eventful_paused' === $err['code'] && ! Engine::state(), wp_json_encode( $err ) );
delete_option( Migration::SWITCH_OPTION );

list( $code, $s ) = $call( 'POST', '/migration/start', array( 'ack' => $p['acks'], 'confirm' => 'SWITCH' ) );
evft_ok( 'start: run created', 200 === $code && $s['in_progress'] && 'running' === $s['run']['status'], wp_json_encode( $s['run'] ?? $s ) );

// Kill switch during the run: continue refuses, the run waits.
update_option( Migration::SWITCH_OPTION, '0' );
list( $code ) = $call( 'POST', '/migration/continue' );
evft_ok( 'continue: kill switch → 409, nothing copied', 409 === $code && 0 === evfm_copy_count() );
delete_option( Migration::SWITCH_OPTION );

list( $code ) = $call( 'POST', '/migration/verify' );
evft_ok( 'verify: refused while the run is not in verify_failed (409)', 409 === $code );

$n = 0;
do {
	list( $code, $s ) = $call( 'POST', '/migration/continue' );
	$n++;
} while ( 200 === $code && $s['in_progress'] && $n < 200 );
evft_ok( 'continue: slices until done, switched to Standalone', 200 === $code && 'done' === $s['run']['status'] && Mode::STANDALONE === $s['provider'] && ! empty( $s['run']['verify']['ok'] ), wp_json_encode( array( $code, $n, $s['run']['status'] ?? null ) ) );
evft_ok( 'status after the move: copies, calendar URL', $s['copies'] > 0 && '' !== $s['calendar_url'] && $s['eventful_counts']['events'] === $own + $p['counts']['events'], wp_json_encode( array( $s['copies'], $s['calendar_url'], $s['eventful_counts'], $own, $p['counts'] ) ) );
evft_ok( 'The Events Calendar data unchanged after the move', evfm_tec_checksum() === $before );
list( $code ) = $call( 'POST', '/migration/start', array( 'ack' => $p['acks'], 'confirm' => 'SWITCH' ) );
evft_ok( 'start again while Standalone: refused (400)', 400 === $code );

// Verify after a failed verification: back to copying from the first step.
$st           = Engine::state();
$st['status'] = 'verify_failed';
update_option( Engine::STATE, $st, false );
list( $code, $s ) = $call( 'POST', '/migration/verify' );
evft_ok( 'verify after verify_failed: copying again from categories', 200 === $code && 'running' === $s['run']['status'] && 'categories' === $s['run']['step'] );
$n = 0;
do {
	list( $code, $s ) = $call( 'POST', '/migration/continue' );
	$n++;
} while ( 200 === $code && $s['in_progress'] && $n < 200 );
evft_ok( 'copy again and verify: done, copies unchanged in number', 'done' === $s['run']['status'] && Mode::STANDALONE === Mode::provider() && $s['eventful_counts']['events'] === $own + $p['counts']['events'], wp_json_encode( $s['run']['status'] ?? null ) );

// Return to The Events Calendar.
list( $code ) = $call( 'POST', '/mode/return', array() );
evft_ok( 'return: needs "understood" (400)', 400 === $code && Mode::STANDALONE === Mode::provider() );
list( $code, $s ) = $call( 'POST', '/mode/return', array( 'understood' => 1 ) );
evft_ok( 'return: TEC mode, copies kept', 200 === $code && Mode::TEC === $s['provider'] && $s['copies'] > 0 );

// Rollback.
list( $code ) = $call( 'POST', '/migration/rollback', array( 'confirm' => 'rollback', 'understood' => 1 ) );
evft_ok( 'rollback: wrong word refused (400)', 400 === $code && $s['copies'] > 0 );
list( $code, $s ) = $call( 'POST', '/migration/rollback', array( 'confirm' => 'ROLLBACK', 'understood' => 1 ) );
evft_ok( 'rollback: started', 200 === $code && 'rollback' === $s['run']['mode'] && $s['in_progress'], wp_json_encode( $s['run'] ?? $s ) );
$n = 0;
do {
	list( $code, $s ) = $call( 'POST', '/migration/continue' );
	$n++;
} while ( 200 === $code && $s['in_progress'] && $n < 200 );
evft_ok( 'rollback: copies deleted, TEC mode', 200 === $code && 0 === evfm_copy_count() && Mode::TEC === Mode::provider(), wp_json_encode( array( $code, $s['run']['status'] ?? null ) ) );
evft_ok( 'The Events Calendar data unchanged after the rollback', evfm_tec_checksum() === $before );

list( $code ) = $call( 'POST', '/mode/tec', array( 'action' => 'explode' ) );
evft_ok( 'TEC plugin route: unknown action refused (400)', 400 === $code );

require_once ABSPATH . 'wp-admin/includes/user.php';
wp_delete_user( $ed );
evfm_reset();
evft_done( 'migration/48-mode-rest (' . getenv( 'EVF_FIXTURE' ) . ')' );
