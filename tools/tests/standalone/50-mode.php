<?php
/**
 * 5.8–5.10 and D-38: Calendar Mode page in each state, onboarding choice,
 * Events List widget, D-10 redirects, theme safety warnings, the migration
 * steps (scan → preview → backup → copy → verify and switch) with The Events
 * Calendar deactivated, the Standalone page after a migration, return to TEC
 * (copies kept) and rollback. The Events Calendar's rows are never changed.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Compat\Theme_Check;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Widget_Events_List;
use ThemeAtelier\EventfulCore\Standalone\Admin\Mode_Page;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Frontend\Router;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;
use ThemeAtelier\EventfulCore\Standalone\Migration\Preflight;

global $wpdb;
$set_provider_raw = static function ( $p ) {
	$s             = Mode::state();
	$s['provider'] = $p;
	update_option( Mode::OPTION, $s );
};
/** The Events Calendar's rows (posts and their meta). */
$tec_rows = static function () use ( $wpdb ) {
	$in = "'" . implode( "','", array( Ids::tec( 'EVENT' ), Ids::tec( 'VENUE' ), Ids::tec( 'ORGANIZER' ) ) ) . "'";
	return md5( serialize( array(
		$wpdb->get_results( "SELECT * FROM {$wpdb->posts} WHERE post_type IN ({$in}) ORDER BY ID", ARRAY_A ),
		$wpdb->get_results( "SELECT m.* FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type IN ({$in}) ORDER BY m.meta_id", ARRAY_A ),
	) ) );
};
foreach ( get_posts( array( 'post_type' => array( Ids::EVENT(), Ids::VENUE(), Ids::ORGANIZER(), Ids::tec( 'EVENT' ), Ids::tec( 'VENUE' ) ), 'post_status' => 'any', 'posts_per_page' => -1, 'fields' => 'ids' ) ) as $old ) {
	wp_delete_post( $old, true );
}
evft_ok( 'Standalone ids in use', 'eventful_events' === Ids::EVENT() && ! class_exists( 'Tribe__Events__Main', false ) );
$venue = wp_insert_post( array( 'post_type' => Ids::VENUE(), 'post_title' => 'Hall', 'post_status' => 'publish' ) );
$ev    = wp_insert_post( array( 'post_type' => Ids::EVENT(), 'post_title' => 'Widget Event', 'post_status' => 'publish' ) );
Event_Writer::save( $ev, array( 'start' => '2030-01-05 10:00:00', 'end' => '2030-01-05 11:00:00', 'venue_id' => $venue, 'featured' => true ) );
$ev2 = wp_insert_post( array( 'post_type' => Ids::EVENT(), 'post_title' => 'Plain Event', 'post_status' => 'publish' ) );
Event_Writer::save( $ev2, array( 'start' => '2030-01-06 10:00:00', 'end' => '2030-01-06 11:00:00' ) );

// Page renders in each state.
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
set_current_screen( 'toplevel_page_' . Mode_Page::SLUG );
$render = static function ( array $get = array() ) {
	$_GET = $get;
	ob_start();
	Mode_Page::render();
	$_GET = array();
	return ob_get_clean();
};
$html = $render();
evft_ok( 'page: Standalone status + links', false !== strpos( $html, 'Standalone, beta (Eventful runs the calendar)' ) && false !== strpos( $html, 'Standalone (beta)' ) && false !== strpos( $html, 'Beta: Standalone mode' ) && false !== strpos( $html, 'post-new.php?post_type=' . Ids::EVENT() ) && false !== strpos( $html, 'Return to TEC Compatibility Mode' ) );
evft_ok( 'page: no rollback without a migration, no repair section', false === strpos( $html, 'Roll back the migration' ) && false === strpos( $html, 'Occurrence check' ) );

// Onboarding, no TEC data: Standalone directly.
$set_provider_raw( Mode::PENDING );
$html = $render();
evft_ok( 'onboarding: both choices offered', false !== strpos( $html, 'Use The Events Calendar' ) && false !== strpos( $html, 'eventful_mode_choose' ) );
ob_start();
set_current_screen( 'dashboard' );
Mode_Page::notices();
evft_ok( 'onboarding notice on other screens', false !== strpos( ob_get_clean(), 'Choose now' ) );
evft_ok( 'choose(): no TEC data → Standalone at once', 'chose-standalone' === Mode_Page::choose( Mode::STANDALONE ) && Mode::STANDALONE === Mode::provider() );

// The Events Calendar's data (TEC deactivated: rows written directly, as
// TEC would have left them).
$tv = wp_insert_post( array( 'post_type' => Ids::tec( 'VENUE' ), 'post_title' => 'TEC Hall', 'post_name' => 'tec-hall', 'post_status' => 'publish' ) );
add_post_meta( $tv, Ids::tec( 'VENUE_CITY' ), 'Lisbon' );
$te = wp_insert_post( array( 'post_type' => Ids::tec( 'EVENT' ), 'post_title' => 'TEC Concert', 'post_name' => 'tec-concert', 'post_content' => 'Concert body', 'post_status' => 'publish' ) );
foreach ( array( 'META_START' => '2030-02-01 20:00:00', 'META_END' => '2030-02-01 22:00:00', 'META_START_UTC' => '2030-02-01 20:00:00', 'META_END_UTC' => '2030-02-01 22:00:00', 'META_TIMEZONE' => 'UTC', 'META_DURATION' => '7200', 'META_VENUE_ID' => $tv, 'META_COST' => '15' ) as $k => $v ) {
	add_post_meta( $te, Ids::tec( $k ), $v );
}
$tec_before = $tec_rows();

$set_provider_raw( Mode::PENDING );
set_current_screen( 'toplevel_page_' . Mode_Page::SLUG );
evft_ok( 'choose(): TEC data present → migration steps (no change)', 'migrate' === Mode_Page::choose( Mode::STANDALONE ) && Mode::PENDING === Mode::provider() );
evft_ok( 'choose(): TEC', 'chose-tec' === Mode_Page::choose( Mode::TEC ) && Mode::TEC === Mode::provider() );
evft_ok( 'choose(): only while pending', 'unchanged' === Mode_Page::choose( Mode::STANDALONE ) && Mode::TEC === Mode::provider() );
$hist = Mode::state()['history'];
evft_ok( 'choice recorded in history', 'onboarding' === end( $hist )['reason'] );

// TEC mode with TEC inactive (existing site): explanation + migration entry.
$html = $render();
evft_ok( 'TEC mode, TEC inactive: explained, migration offered', false !== strpos( $html, 'The Events Calendar is not running' ) && false !== strpos( $html, 'step=scan' ) && false !== strpos( $html, 'Move to Standalone' ) );
evft_ok( 'TEC mode: counts are The Events Calendar\'s', 1 === Mode_Page::counts()['events'] );
evft_ok( 'TEC-missing notice offers Standalone', false !== strpos( Mode_Page::tec_missing_hint(), 'Learn about Standalone mode' ) );

// Steps render.
foreach ( array( 'scan', 'preview', 'backup', 'confirm' ) as $step ) {
	$html = $render( array( 'step' => $step ) );
	evft_ok( "step {$step} renders, marked beta", false !== strpos( $html, 'Move to Standalone (beta)' ) && false !== strpos( $html, 'Beta: Standalone mode' ), substr( wp_strip_all_tags( $html ), 0, 300 ) );
}
evft_ok( 'confirm step: typed confirmation + backup ack, enabled', false !== strpos( $html, 'name="confirm"' ) && false !== strpos( $html, 'value="backup"' ) && false === strpos( $html, 'Start migration is disabled' ) );
$pre = Preflight::run();
evft_ok( 'preflight: TEC data counted with TEC inactive', ! $pre['blockers'] && 1 === $pre['counts']['event']['copy'] && 1 === $pre['counts']['venue']['copy'], wp_json_encode( $pre['blockers'] ) );

// Theme safety (5.10).
$theme = static function ( $slug ) {
	return static function () use ( $slug ) {
		return $slug;
	};
};
add_filter( 'stylesheet', $f1 = $theme( 'nightingale' ) );
add_filter( 'template', $f1 );
$w = Theme_Check::warnings( array() );
evft_ok( 'Nightingale → fatal warning', 'nightingale' === $w[0]['id'] && 'fatal' === $w[0]['severity'] );
evft_ok( 'theme fatal → extra acknowledgement required', in_array( 'theme', Preflight::run()['acks'], true ) );
remove_filter( 'stylesheet', $f1 );
remove_filter( 'template', $f1 );
add_filter( 'stylesheet', $f2 = $theme( 'kadence' ) );
add_filter( 'template', $f2 );
evft_ok( 'Kadence defaults → no warning', ! Theme_Check::warnings( array() ) );
set_theme_mod( 'tribe_events_title_elements', array( 'breadcrumb', 'title' ) );
set_theme_mod( 'tribe_events_title_element_breadcrumb', array( 'enabled' => true ) );
$w = Theme_Check::warnings( array() );
evft_ok( 'Kadence with event breadcrumbs → fatal warning', $w && 'kadence-breadcrumb' === $w[0]['id'] );
remove_theme_mod( 'tribe_events_title_elements' );
remove_theme_mod( 'tribe_events_title_element_breadcrumb' );
remove_filter( 'stylesheet', $f2 );
remove_filter( 'template', $f2 );
$w = Theme_Check::warnings( array( array( 'theme' => 'acme', 'unguarded' => array( array( 'file' => 'header.php', 'line' => 3 ) ) ) ) );
evft_ok( 'scanner: unguarded TEC calls in a theme → warning', $w && 'warning' === $w[0]['severity'] && false !== strpos( $w[0]['detail'], 'header.php' ) );

// Copy, verify and switch (The Events Calendar deactivated).
$s = Engine::start( array( 'backup' ) );
$s = Engine::run();
evft_ok( 'migration with TEC inactive: copied, verified, switched', 'done' === $s['status'] && ! empty( $s['verify']['ok'] ) && Mode::STANDALONE === Mode::provider(), wp_json_encode( array( $s['status'], isset( $s['verify'] ) ? $s['verify'] : null ) ) );
$copy = Map::new_id( 'event', $te );
evft_ok( 'copy: title, slug, dates, venue', 'TEC Concert' === get_the_title( $copy ) && 'tec-concert' === get_post_field( 'post_name', $copy ) && '2030-02-01 20:00:00' === get_post_meta( $copy, Ids::eventful( 'META_START' ), true ) && Map::new_id( 'venue', $tv ) === (int) get_post_meta( $copy, Ids::eventful( 'META_VENUE_ID' ), true ) );
evft_ok( 'own events untouched by the migration', 'Widget Event' === get_the_title( $ev ) && Ids::eventful( 'EVENT' ) === get_post_type( $ev2 ) );
evft_ok( "The Events Calendar's rows unchanged", $tec_rows() === $tec_before );
$mig = Mode::state()['migration'];
evft_ok( 'migration bookkeeping', 'copy' === $mig['model'] );
$html = $render();
evft_ok( 'Standalone page: migration report, verification, rollback, return', false !== strpos( $html, 'Migration report' ) && false !== strpos( $html, 'Verification' ) && false !== strpos( $html, 'Roll back the migration' ) && false !== strpos( $html, 'Return to TEC Compatibility Mode' ) );
evft_ok( 'Standalone page: counts are Eventful\'s', 3 === Mode_Page::counts( Ids::SET_EVENTFUL )['events'] );
evft_ok( 'second start refused', is_wp_error( Migration::validate_start( array( 'confirm' => Migration::CONFIRM, 'ack' => array( 'backup' ) ), Preflight::run() ) ) );

// Return (copies kept), then rollback.
$posts = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts}" );
Migration::return_now();
evft_ok( 'returned: provider tec, copies kept, TEC rows unchanged', Mode::TEC === Mode::provider() && $posts === $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts}" ) && $tec_rows() === $tec_before && ! empty( Mode::state()['migration']['returned_at'] ) );
$html = $render();
evft_ok( 'TEC mode page after return: rollback offered', false !== strpos( $html, 'Roll back the migration' ) );
$r = Engine::rollback();
evft_ok( 'rolled back: copies gone, own events kept, TEC rows unchanged', 'rolled_back' === $r['status'] && ! get_post( $copy ) && get_post( $ev ) && get_post( $ev2 ) && 0 === Map::total() && $tec_rows() === $tec_before );
evft_ok( 'rollback notice', false !== strpos( $render( array( 'done' => 'rolled-back' ) ), 'rolled back' ) );
wp_delete_post( $te, true );
wp_delete_post( $tv, true );
Engine::clear();
$set_provider_raw( Mode::STANDALONE );
Ids::reset();

// Widget.
ob_start();
the_widget( Widget_Events_List::class, array( 'title' => 'Next up', 'limit' => 5 ), array( 'before_widget' => '<div>', 'after_widget' => '</div>', 'before_title' => '<h2>', 'after_title' => '</h2>' ) );
$wh = ob_get_clean();
evft_ok( 'widget: title, events, venue, calendar link', false !== strpos( $wh, 'Next up' ) && false !== strpos( $wh, 'Widget Event' ) && false !== strpos( $wh, 'Hall' ) && false !== strpos( $wh, 'View Calendar' ) );
evft_ok( 'widget: featured only', array( $ev ) === wp_list_pluck( Widget_Events_List::events( array( 'limit' => 5, 'featured' => true, 'category' => 0 ) ), 'ID' ) );
evft_ok( 'widget registered in Standalone', isset( $GLOBALS['wp_widget_factory']->widgets[ Widget_Events_List::class ] ) );

// D-10 redirects (Eventful Pro answers these addresses itself: its views and
// the venue/organizer pages; tested in 91-pro-views.php).
flush_rewrite_rules( false );
$public = $GLOBALS['wp']->public_query_vars;
foreach ( class_exists( '\\ThemeAtelier\\EventfulPro\\Calendar\\Views' ) ? array() : array( '/events/week/', '/events/photo/2030-01-01/', '/events/map/', '/venue/hall/', '/organizer/someone/' ) as $path ) {
	$_SERVER['REQUEST_URI'] = $path;
	$wp                    = new WP();
	$wp->public_query_vars = $public;
	$wp->parse_request();
	$GLOBALS['wp_query']->query_vars['eventful_legacy'] = isset( $wp->query_vars['eventful_legacy'] ) ? $wp->query_vars['eventful_legacy'] : '';
	evft_ok( "301 {$path} → calendar", '' !== $GLOBALS['wp_query']->query_vars['eventful_legacy'] && home_url( '/events/' ) === Router::legacy_target(), wp_json_encode( $wp->query_vars ) );
}
evft_done( 'mode' );
