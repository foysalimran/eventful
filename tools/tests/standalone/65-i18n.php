<?php
/**
 * Core strings on a site without Eventful (Free) translations (round E):
 * a core string with no `eventful` translation uses the `eventful-pro`
 * translation, on the Calendar Mode page and the migration screen. An
 * `eventful` translation still wins. In the Pro run, Free is not active.
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Mode_Page;

require_once ABSPATH . WPINC . '/pomo/mo.php';

$strings = array(
	'Migrate from The Events Calendar'                                       => 'Kalendermodus',
	'This scan only reads your site. Nothing is changed.' => 'Dieser Scan liest Ihre Website nur. Nichts wird geändert.',
	'Move to Standalone (beta)'                           => 'Zu Standalone wechseln (Beta)',
);
$mo_file = static function ( array $pairs ) {
	$mo = new MO();
	foreach ( $pairs as $from => $to ) {
		$mo->add_entry( new Translation_Entry( array( 'singular' => $from, 'translations' => array( $to ) ) ) );
	}
	$file = wp_tempnam( 'evf-i18n' ) . '.mo';
	$mo->export_to_file( $file );
	return $file;
};

evft_ok( 'Free not active in the Pro run', 'pro' !== getenv( 'EVF_EDITION' ) || ! is_plugin_active( 'eventful/eventful.php' ) );
evft_ok( 'no translation loaded: core strings in English', 'Migrate from The Events Calendar' === __( 'Migrate from The Events Calendar', 'eventful' ) );

$pro_mo = $mo_file( $strings );
load_textdomain( 'eventful-pro', $pro_mo );
evft_ok( 'core string uses the eventful-pro translation', 'Kalendermodus' === __( 'Migrate from The Events Calendar', 'eventful' ) );
evft_ok( 'a string missing from both stays in English', 'Back to Migration' === __( 'Back to Migration', 'eventful' ) );

wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
set_current_screen( 'toplevel_page_' . Mode_Page::SLUG );
$render = static function ( array $get = array() ) {
	$_GET = $get;
	ob_start();
	Mode_Page::render();
	$_GET = array();
	return ob_get_clean();
};
$state     = Mode::state();
$s         = $state;
$s['provider'] = Mode::TEC;
update_option( Mode::OPTION, $s );
$page = $render();
$scan = $render( array( 'step' => 'scan' ) );
update_option( Mode::OPTION, $state );
evft_ok( 'Calendar Mode page shows the translated strings', false !== strpos( $page, 'Kalendermodus' ) && false !== strpos( $page, 'Zu Standalone wechseln (Beta)' ) );
evft_ok( 'migration screen (scan) shows the translated string', false !== strpos( $scan, 'Dieser Scan liest Ihre Website nur. Nichts wird geändert.' ), substr( wp_strip_all_tags( $scan ), 0, 300 ) );

$free_mo = $mo_file( array( 'Migrate from The Events Calendar' => 'Kalendermodus (Eventful)' ) );
load_textdomain( 'eventful', $free_mo );
evft_ok( 'an eventful translation wins over eventful-pro', 'Kalendermodus (Eventful)' === __( 'Migrate from The Events Calendar', 'eventful' ) );

unload_textdomain( 'eventful' );
unload_textdomain( 'eventful-pro' );
wp_delete_file( $pro_mo );
wp_delete_file( $free_mo );
evft_ok( 'unloaded: English again', 'Migrate from The Events Calendar' === __( 'Migrate from The Events Calendar', 'eventful' ) );
evft_done( 'core translations through eventful-pro' );
