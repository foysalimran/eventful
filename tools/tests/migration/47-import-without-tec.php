<?php
/**
 * D-55 (revised 2026-12-15): a site without The Events Calendar's plugin runs
 * Standalone even when TEC's events are still in the database, and Calendar
 * Mode copies them in. The whole move (check, copy, verify) works from
 * Standalone; the copies stay Standalone; a rollback removes them and stays
 * Standalone (there is no TEC to return to). TEC data is never changed.
 * "Not installed" is simulated with the filter eventful_tec_installed.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;
use ThemeAtelier\EventfulCore\Standalone\Migration\Preflight;

evfm_reset();
$before    = evfm_tec_checksum();
$installed = false;
add_filter( 'eventful_tec_installed', static function () use ( &$installed ) {
	return $installed;
} );

// TEC removed, its data left, the mode set automatically.
$s                    = Mode::state();
$s['provider_set_by'] = 'auto';
update_option( Mode::OPTION, $s );
evft_ok( 'TEC not installed, its data left: Standalone automatically', true === Mode::auto_standalone() && Mode::STANDALONE === Mode::provider() );
evft_ok( 'its data can be copied in (can_import)', Mode::can_import() && Mode::tec_data_present() && 0 === Map::total() );

$blockers = wp_list_pluck( Preflight::run()['blockers'], 0 );
evft_ok( 'the check does not refuse it as "already Standalone"', ! in_array( 'already', $blockers, true ), wp_json_encode( $blockers ) );

$r = evfm_migrate();
evft_ok( 'copy and verify from Standalone: done', ! is_wp_error( $r ) && 'done' === $r['status'] && ! empty( $r['verify']['ok'] ), is_wp_error( $r ) ? $r->get_error_message() : wp_json_encode( $r['verify'] ) );
evft_ok( 'copies made, still Standalone', evfm_copy_count() > 0 && Mode::STANDALONE === Mode::provider() );
evft_ok( 'the copies are mapped (the Events list banner goes)', Map::total() > 0 );
evft_ok( 'TEC data unchanged by the copy', evfm_tec_checksum() === $before );

Engine::rollback();
evft_ok( 'rollback: copies removed', 'rolled_back' === Engine::state()['status'] && 0 === evfm_copy_count() );
evft_ok( 'rollback without TEC installed: stays Standalone', Mode::STANDALONE === Mode::provider() );
evft_ok( 'TEC data unchanged by the rollback', evfm_tec_checksum() === $before );

// Negative control: with TEC installed, Standalone is a finished move and a rollback returns to TEC.
$installed = true;
Engine::clear();
evft_ok( 'TEC installed: no import', ! Mode::can_import() && in_array( 'already', wp_list_pluck( Preflight::run()['blockers'], 0 ), true ) );
$s             = Mode::state();
$s['provider'] = Mode::TEC;
update_option( Mode::OPTION, $s );
$r = evfm_migrate();
Engine::rollback();
evft_ok( 'TEC installed: a rollback returns to TEC', ! is_wp_error( $r ) && Mode::TEC === Mode::provider() );
$installed = false;

evfm_reset();
evft_done( 'migration/47-import-without-tec (' . getenv( 'EVF_FIXTURE' ) . ')' );
