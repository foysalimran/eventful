<?php
/**
 * D-55: which sites get Calendar Mode and which run Standalone at once.
 *
 *  - The Events Calendar's plugin not installed and the mode was set
 *    automatically → Standalone (new installs too); events it left in the
 *    database can be copied in; no Calendar Mode menu when nothing is left;
 *  - The Events Calendar installed, a mode the user chose, or a move in
 *    progress → nothing changes;
 *  - TEC Compatibility Mode with no TEC data → "Use Eventful" starts fresh.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Mode_Page;

global $wpdb;
$orig = get_option( Mode::OPTION );

$installed = false;
add_filter( 'eventful_tec_installed', static function () use ( &$installed ) {
	return $installed;
} );
/** A classified state, as classify_if_needed() writes it. */
$state = static function ( $provider, $by = 'auto', array $extra = array() ) {
	update_option( Mode::OPTION, array_merge( array(
		'schema'          => Mode::SCHEMA,
		'status'          => 'existing',
		'provider'        => $provider,
		'provider_set_by' => $by,
		'history'         => array(),
		'migration'       => array(),
	), $extra ) );
};
$tec_posts = static function () use ( $wpdb ) {
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN (%s,%s,%s)", Ids::tec( 'EVENT' ), Ids::tec( 'VENUE' ), Ids::tec( 'ORGANIZER' ) ) );
};
evft_ok( 'fixture: no TEC data in this install', 0 === $tec_posts() && ! Mode::tec_data_present() );
evft_ok( 'fixture: The Events Calendar not active', ! Mode::tec_active() );

// 1. Existing site, TEC Compatibility Mode set automatically, no TEC at all.
$state( Mode::TEC );
evft_ok( 'no TEC at all: no footprint', ! Mode::tec_footprint() );
evft_ok( 'no TEC at all: Standalone automatically', true === Mode::auto_standalone() && Mode::STANDALONE === Mode::provider() );
$s    = Mode::state();
$last = end( $s['history'] );
evft_ok( 'recorded as automatic (reason no-tec)', 'auto' === $s['provider_set_by'] && 'no-tec' === $last['reason'] && Mode::TEC === $last['from'] );
evft_ok( 'Calendar Mode menu not needed', ! Mode::tec_footprint() );
evft_ok( 'runs once: nothing more to do', false === Mode::auto_standalone() );

// 2. New site that was waiting for a choice, and The Events Calendar is gone.
$state( Mode::PENDING );
evft_ok( 'pending, TEC gone and no data: Standalone', true === Mode::auto_standalone() && Mode::STANDALONE === Mode::provider() );

// 3. Cases that must never change.
$state( Mode::TEC );
$installed = true;
evft_ok( 'TEC installed (even inactive): stays TEC', false === Mode::auto_standalone() && Mode::TEC === Mode::provider() && Mode::tec_footprint() );
$installed = false;

// The plugin decides, not leftover data: The Events Calendar removed, its rows still there.
$tec_event = wp_insert_post( array( 'post_type' => Ids::tec( 'EVENT' ), 'post_title' => 'Old TEC event', 'post_status' => 'publish' ) );
$state( Mode::PENDING, 'auto', array( 'migration' => array( 'rolled_back_at' => time(), 'returned_at' => time() ) ) );
evft_ok( 'TEC removed, its data left (owner\'s test site): Standalone', $tec_event && true === Mode::auto_standalone() && Mode::STANDALONE === Mode::provider() );
evft_ok( 'leftover data can be copied in (can_import)', Mode::can_import() && Mode::tec_footprint() );
$blockers = wp_list_pluck( \ThemeAtelier\EventfulCore\Standalone\Migration\Preflight::run()['blockers'], 0 );
evft_ok( 'the check before copying does not refuse it as "already Standalone"', ! in_array( 'already', $blockers, true ), wp_json_encode( $blockers ) );
$installed = true;
evft_ok( 'with TEC installed, Standalone is a finished move (no import)', ! Mode::can_import() && in_array( 'already', wp_list_pluck( \ThemeAtelier\EventfulCore\Standalone\Migration\Preflight::run()['blockers'], 0 ), true ) );
$installed = false;
wp_delete_post( $tec_event, true );

$state( Mode::TEC, 'user' );
evft_ok( 'mode chosen by the user: stays TEC', false === Mode::auto_standalone() && Mode::TEC === Mode::provider() );

$state( Mode::PENDING );
update_option( \ThemeAtelier\EventfulCore\Standalone\Migration\Engine::STATE, array( 'status' => 'running' ), false );
evft_ok( 'a move in progress: unchanged until it ends', false === Mode::auto_standalone() && Mode::PENDING === Mode::provider() );
delete_option( \ThemeAtelier\EventfulCore\Standalone\Migration\Engine::STATE );

// New installs: the choice only where The Events Calendar is active, or installed with its events.
// A fresh site: no option an earlier Eventful version left (the suite's own settings are put back after).
$markers = array();
foreach ( Mode::MARKERS as $m ) {
	$markers[ $m ] = get_option( $m, null );
	delete_option( $m );
}
$new_install = static function ( $label, $want ) {
	delete_option( Mode::OPTION );
	Mode::classify_if_needed();
	evft_ok( 'new install, ' . $label, $want === Mode::provider() && 'new' === Mode::state()['status'], wp_json_encode( Mode::state() ) );
};
$new_install( 'TEC not installed: Standalone at once', Mode::STANDALONE );
$installed = true;
$new_install( 'TEC installed but inactive, no events: Standalone at once', Mode::STANDALONE );
$tec_event = wp_insert_post( array( 'post_type' => Ids::tec( 'EVENT' ), 'post_title' => 'Old TEC event', 'post_status' => 'publish' ) );
$new_install( 'TEC installed with its events: choice', Mode::PENDING );
$installed = false;
$new_install( 'TEC removed, its events left: Standalone (copy them in later)', Mode::STANDALONE );
evft_ok( 'new install with leftover events: can_import', Mode::can_import() );
wp_delete_post( $tec_event, true );
foreach ( $markers as $m => $v ) {
	if ( null !== $v ) {
		update_option( $m, $v );
	}
}

$state( Mode::TEC );
add_filter( 'eventful_auto_standalone', '__return_false' );
evft_ok( 'filter eventful_auto_standalone false: stays TEC', false === Mode::auto_standalone() && Mode::TEC === Mode::provider() );
remove_filter( 'eventful_auto_standalone', '__return_false' );

// 4. TEC Compatibility Mode, The Events Calendar active but empty: start fresh.
$state( Mode::TEC, 'user' );
evft_ok( 'no TEC data: "Use Eventful" starts Standalone', 'chose-standalone' === Mode_Page::choose( Mode::STANDALONE ) && Mode::STANDALONE === Mode::provider() );
$s    = Mode::state();
$last = end( $s['history'] );
evft_ok( 'recorded as the user\'s choice (reason start-fresh)', 'user' === $s['provider_set_by'] && 'start-fresh' === $last['reason'] );
$installed = true;
evft_ok( 'TEC still installed: Calendar Mode stays (Return)', Mode::tec_footprint() );
$installed = false;
evft_ok( 'TEC removed later: Calendar Mode menu goes', ! Mode::tec_footprint() );

// 5. Standalone after a real move keeps Calendar Mode even without TEC.
$state( Mode::STANDALONE, 'user', array( 'history' => array( array( 'from' => 'tec', 'to' => 'standalone', 'at' => time(), 'user' => 1, 'reason' => 'migration' ) ) ) );
evft_ok( 'after a move: Calendar Mode kept', Mode::tec_footprint() );

// 6. The Migration menu item (owner, 2026-12-19; D-85): only while The
// Events Calendar's plugin is installed, whatever the mode or history.
$spa = \ThemeAtelier\EventfulCore\Standalone\Admin\Spa::class;
evft_ok( 'Migration menu: not shown after a move once TEC is gone', false === $spa::show_mode() );
$installed = true;
evft_ok( 'Migration menu: shown while TEC is installed (after a move)', true === $spa::show_mode() );
$state( Mode::TEC, 'user' );
evft_ok( 'Migration menu: shown in TEC Compatibility Mode', true === $spa::show_mode() );
$installed = false;
evft_ok( 'Migration menu: not shown without TEC, even in TEC Compatibility Mode', false === $spa::show_mode() );
$state( Mode::STANDALONE, 'auto' );
$cfg = $spa::config();
evft_ok( 'app config carries showMode', array_key_exists( 'showMode', $cfg ) && false === $cfg['showMode'] );

// Restore.
if ( false === $orig ) {
	delete_option( Mode::OPTION );
} else {
	update_option( Mode::OPTION, $orig );
}
evft_done( 'mode conditions (D-55)' );
