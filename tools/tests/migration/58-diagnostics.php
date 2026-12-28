<?php
/**
 * Plan v2 G7: the diagnostic report holds versions, mode, the migration run
 * and its checks, and no personal data (addresses, user names or IDs,
 * emails, keys, event titles or content). The download needs the
 * capability and a nonce.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Diagnostics;
use ThemeAtelier\EventfulCore\Standalone\Settings;

evfm_reset();
$settings                     = (array) get_option( Settings::OPTION, array() );
$saved                        = $settings;
$settings['ev_maps_api_key']  = 'AIzaSECRETKEY123';
update_option( Settings::OPTION, $settings );
Settings::flush();
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
$settings['ev_before_html']    = '<p>BEFORE-HTML-MARKER</p>';
update_option( Settings::OPTION, $settings );
Settings::flush();
$s = evfm_migrate();
evft_ok( 'migrated', 'done' === $s['status'] );
// Seed what the run state can hold that a report must not (security review):
// a failed render check quoting content, a problem text, a slug conflict.
$st = get_option( \ThemeAtelier\EventfulCore\Standalone\Migration\Engine::STATE );
$st['verify']['checks'][]           = array( 'id' => 'render', 'label' => 'x', 'ok' => false, 'detail' => 'Missing on the page: 1 (CONTENT-MARKER gala, Hotel)' );
$st['report']['problems'][]         = array( 'kind' => 'event', 'old_id' => 1, 'text' => 'PROBLEM-MARKER text' );
$st['report']['slug_conflicts'][]   = array( 'kind' => 'event', 'old_id' => 1, 'existing' => 2, 'slug' => 'slug-marker-title', 'new_slug' => 'slug-marker-title-2', 'action' => 'existing_moved' );
update_option( \ThemeAtelier\EventfulCore\Standalone\Migration\Engine::STATE, $st, false );
evft_ok( 'a maps key is saved (so its absence below means something)', 'AIzaSECRETKEY123' === Settings::get( 'maps_api_key' ) );

$r    = Diagnostics::report();
$json = (string) wp_json_encode( $r );
evft_ok( 'versions', '' !== $r['environment']['wordpress'] && PHP_VERSION === $r['environment']['php'] && '' !== $r['eventful'][ 'pro' === getenv( 'EVF_EDITION' ) ? 'pro' : 'free' ] && '' !== $r['tec']['version'], wp_json_encode( $r['eventful'] ) );
evft_ok( 'mode and migration run', Mode::STANDALONE === $r['mode']['state']['provider'] && 'done' === $r['migration']['run']['status'] && ! empty( $r['migration']['run']['verify']['checks'] ) && $r['migration']['map']['event']['done'] > 0 );
evft_ok( 'preflight and content scan included', isset( $r['migration']['preflight']['blockers'], $r['migration']['content']['total'], $r['migration']['recurring'] ) );
$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
$bad  = array(
	'site host'      => $host,
	'admin email'    => (string) get_option( 'admin_email' ),
	'user login'     => '"evfsnap"',
	'maps key'       => 'AIzaSECRETKEY123',
	'event title'    => 'EVFM Full Event',
	'event content'  => 'Venue <b>body</b>',
	'comment author' => 'ann@example.invalid',
	'check details'  => 'CONTENT-MARKER',
	'problem text'   => 'PROBLEM-MARKER',
	'event slug'     => 'slug-marker-title',
	'settings HTML'  => 'BEFORE-HTML-MARKER',
);
foreach ( $bad as $what => $needle ) {
	evft_ok( "no {$what} in the report", '' !== $needle && false === stripos( $json, $needle ), $needle );
}
evft_ok( 'no user IDs (user / switched_by keys removed)', ! preg_match( '/"(user|switched_by|by)":/', $json ) );
evft_ok( 'scrub replaces emails and the host inside text', '[email] at [site]' === Diagnostics::scrub( 'a@b.co at ' . $host ) );

// Download: capability and nonce.
add_filter( 'wp_die_handler', static function () {
	return static function ( $message ) {
		throw new RuntimeException( is_string( $message ) ? $message : 'died' );
	};
} );
wp_set_current_user( 0 );
$denied = false;
try {
	Diagnostics::handle_download();
} catch ( RuntimeException $e ) {
	$denied = false !== strpos( $e->getMessage(), 'not allowed' );
}
evft_ok( 'download refused without the capability', $denied );
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
$_REQUEST['_wpnonce'] = 'bad';
$denied = false;
try {
	Diagnostics::handle_download();
} catch ( RuntimeException $e ) {
	$denied = true;
}
evft_ok( 'download refused with a bad nonce', $denied );
evft_ok( 'download link carries a nonce', false !== strpos( Diagnostics::url(), '_wpnonce=' ) && false !== strpos( Diagnostics::url(), 'action=eventful_diagnostics' ) );

update_option( Settings::OPTION, $saved );
evfm_reset();
evft_done( 'diagnostics (' . getenv( 'EVF_FIXTURE' ) . ')' );
