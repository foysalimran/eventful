<?php
/**
 * Plan v2 G3 / D-38: the emergency off switch pauses moving to Standalone
 * (shipped default, site option, filter) everywhere a migration can start or
 * continue, and never blocks rollback, the return to TEC, or a fresh install
 * without The Events Calendar's data.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Admin\Mode_Page;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;
use ThemeAtelier\EventfulCore\Standalone\Migration\Preflight;

$orig_state = get_option( Mode::OPTION, false );
$orig_opt   = get_option( Migration::SWITCH_OPTION, null );
delete_option( Migration::SWITCH_OPTION );
$set_provider = static function ( $p ) {
	$s             = Mode::state();
	$s['provider'] = $p;
	update_option( Mode::OPTION, $s );
};
$render = static function ( array $get = array() ) {
	$_GET = $get;
	ob_start();
	Mode_Page::render();
	$_GET = array();
	return ob_get_clean();
};
$paused_text = 'Moving to Standalone is paused';
$all_acks    = array( 'confirm' => Migration::CONFIRM, 'ack' => array( 'backup', 'theme' ) );
// The Events Calendar's data present (the migration path, not a fresh install).
$te = wp_insert_post( array( 'post_type' => Ids::tec( 'EVENT' ), 'post_title' => 'Off switch test', 'post_status' => 'publish' ) );
foreach ( array( 'META_START' => '2030-03-01 10:00:00', 'META_END' => '2030-03-01 11:00:00', 'META_START_UTC' => '2030-03-01 10:00:00', 'META_END_UTC' => '2030-03-01 11:00:00' ) as $k => $v ) {
	add_post_meta( $te, Ids::tec( $k ), $v );
}
set_current_screen( 'toplevel_page_' . Mode_Page::SLUG );

// ── Rules ───────────────────────────────────────────────────────────────
evft_ok( 'shipped default: on', true === Migration::SWITCH_ENABLED_DEFAULT && Migration::switch_enabled() );
update_option( Migration::SWITCH_OPTION, '0' );
evft_ok( 'site option 0 pauses', ! Migration::switch_enabled() );
update_option( Migration::SWITCH_OPTION, '1' );
evft_ok( 'site option 1: on', Migration::switch_enabled() );
update_option( Migration::SWITCH_OPTION, 'no' );
evft_ok( 'site option "no" pauses', ! Migration::switch_enabled() );
$force_on = static function () {
	return true;
};
add_filter( 'eventful_migration_enabled', $force_on );
evft_ok( 'filter can turn it back on', Migration::switch_enabled() );
remove_filter( 'eventful_migration_enabled', $force_on );
delete_option( Migration::SWITCH_OPTION );
add_filter( 'eventful_migration_enabled', '__return_false' );
evft_ok( 'filter can pause (e.g. a must-use plugin)', ! Migration::switch_enabled() );
remove_filter( 'eventful_migration_enabled', '__return_false' );

// ── Paused: every entry point refuses ────────────────────────────────────
update_option( Migration::SWITCH_OPTION, '0' );
$set_provider( Mode::TEC );
$html = $render();
evft_ok( 'Calendar Mode page: no start button, paused message', false === strpos( $html, 'Start: scan this site' ) && false !== strpos( $html, $paused_text ) );
foreach ( array( 'scan', 'preview', 'backup', 'confirm' ) as $step ) {
	ob_start();
	Migration::render_step( $step );
	$out = ob_get_clean();
	evft_ok( "step {$step}: paused, no form", false !== strpos( $out, $paused_text ) && false === strpos( $out, 'eventful_migration_start' ) );
}
$v = Migration::validate_start( $all_acks, Preflight::run() );
evft_ok( 'start request refused', is_wp_error( $v ) && 'eventful_paused' === $v->get_error_code() );
$r = Engine::start( array( 'backup', 'theme' ) );
evft_ok( 'engine refuses to start', is_wp_error( $r ) && 'eventful_blocked' === $r->get_error_code() && ! Engine::state() );
evft_ok( 'provider unchanged', Mode::TEC === Mode::provider() );
evft_ok( 'TEC-missing hint does not offer Standalone', '' === Mode_Page::tec_missing_hint() );

$set_provider( Mode::PENDING );
evft_ok( 'onboarding with data: choose(standalone) → paused, no change', 'paused' === Mode_Page::choose( Mode::STANDALONE ) && Mode::PENDING === Mode::provider() );
$html = $render();
evft_ok( 'onboarding: "Start the migration" disabled, paused message', (bool) preg_match( '/<button type="submit" class="button button-primary"\s+disabled=\'disabled\'>Start the migration/', $html ) && false !== strpos( $html, $paused_text ) );
evft_ok( 'onboarding: TEC choice still works', 'chose-tec' === Mode_Page::choose( Mode::TEC ) && Mode::TEC === Mode::provider() );

// ── Paused while a migration was running: it stops, rollback works ───────
delete_option( Migration::SWITCH_OPTION );
Engine::start( array( 'backup', 'theme' ) );
for ( $i = 0; $i < 20 && ! Map::total(); $i++ ) {
	Engine::step(); // Until something was copied.
}
evft_ok( 'a migration is running', Engine::in_progress() && Map::total() > 0 );
update_option( Migration::SWITCH_OPTION, '0' );
$r = Engine::run();
evft_ok( 'paused: the running migration does not continue', is_wp_error( $r ) && 'eventful_paused' === $r->get_error_code() && Engine::in_progress() && Mode::TEC === Mode::provider() );
ob_start();
Migration::render_step( 'copy' );
$out = ob_get_clean();
evft_ok( 'progress page: paused message, rollback offered, no auto-continue', false !== strpos( $out, $paused_text ) && false !== strpos( $out, 'Roll back the migration' ) && false === strpos( $out, 'eventful-migration-continue' ) );
$html = $render();
evft_ok( 'Calendar Mode page: no "continue", rollback offered', false === strpos( $html, 'Continue the migration' ) && false !== strpos( $html, 'Roll back the migration' ) );
$r = Engine::rollback();
evft_ok( 'rollback still works while paused', ! is_wp_error( $r ) && 'rolled_back' === $r['status'] && 0 === Map::total() && Mode::TEC === Mode::provider() );
Engine::clear();

// ── Paused: never blocked ────────────────────────────────────────────────
$set_provider( Mode::STANDALONE );
Migration::return_now();
evft_ok( 'return to TEC still works', Mode::TEC === Mode::provider() );
wp_delete_post( $te, true );
$set_provider( Mode::PENDING );
evft_ok( 'fresh install (no TEC data): Standalone still selectable', ! Mode::tec_data_present() && 'chose-standalone' === Mode_Page::choose( Mode::STANDALONE ) && Mode::STANDALONE === Mode::provider() );
$te = wp_insert_post( array( 'post_type' => Ids::tec( 'EVENT' ), 'post_title' => 'Off switch test', 'post_status' => 'publish' ) );

// ── On again ─────────────────────────────────────────────────────────────
delete_option( Migration::SWITCH_OPTION );
$set_provider( Mode::TEC );
evft_ok( 'on again: start button back', false !== strpos( $render(), 'Start: scan this site' ) );
evft_ok( 'on again: start request passes validation', true === Migration::validate_start( $all_acks, Preflight::run() ) );

// Restore.
wp_delete_post( $te, true );
if ( null === $orig_opt ) {
	delete_option( Migration::SWITCH_OPTION );
} else {
	update_option( Migration::SWITCH_OPTION, $orig_opt );
}
if ( false === $orig_state ) {
	delete_option( Mode::OPTION );
} else {
	update_option( Mode::OPTION, $orig_state );
}
Ids::reset();
evft_done( 'off switch' );
