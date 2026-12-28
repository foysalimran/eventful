<?php
/**
 * 5.5: the Events section of Eventful → Settings (schema, save through the
 * real REST route, sanitizing, rewrite flush on slug change).
 */
require __DIR__ . '/_lib.php';
use ThemeAtelier\EventfulCore\Standalone\Settings;

$ed  = evfsnap_edition();
$res = rest_do_request( new WP_REST_Request( 'GET', "/{$ed['ns']}/settings" ) );
evft_ok( 'GET /settings → 200', 200 === $res->get_status() );
$data = $res->get_data();
$ids  = array();
array_walk_recursive( $data['schema'], static function ( $v, $k ) use ( &$ids ) {
	if ( 'id' === $k && is_string( $v ) ) {
		$ids[] = $v;
	}
} );
$want = array();
foreach ( array_keys( Settings::defaults() ) as $k ) {
	$want[] = Settings::PREFIX . $k;
}
$missing = array_diff( $want, $ids );
evft_ok( 'every event setting is on the screen', ! $missing, implode( ',', $missing ) );
evft_ok( 'screen defaults match TEC defaults', 'events' === $data['values']['ev_events_slug'] && '12' === (string) $data['values']['ev_events_per_page'] && array( 'list', 'month', 'day' ) === $data['values']['ev_enabled_views'] );
evft_ok( 'Settings::get defaults', 'events' === Settings::get( 'events_slug' ) && 12 === Settings::get( 'events_per_page' ) && false === Settings::get( 'show_comments' ) );

delete_option( 'eventful_rewrite_flush' );
$req = new WP_REST_Request( 'POST', "/{$ed['ns']}/settings" );
$req->set_param( 'values', array(
	'ev_events_slug'     => 'Concerts!',
	'ev_events_per_page' => '500',
	'ev_show_comments'   => true,
	'ev_enabled_views'   => array( 'month', 'bogus' ),
	'ev_default_view'    => 'week',
	'ev_multiday_cutoff' => '25:00',
	'ev_before_html'     => '<p>Hi</p><script>x</script>',
	'ev_currency_symbol' => '€',
) );
$res = rest_do_request( $req );
evft_ok( 'POST /settings → saved', 200 === $res->get_status() && ! empty( $res->get_data()['saved'] ) );
evft_ok( 'slug sanitized', 'concerts' === Settings::get( 'events_slug' ), (string) Settings::get( 'events_slug' ) );
evft_ok( 'per page clamped to 100', 100 === Settings::get( 'events_per_page' ) );
evft_ok( 'switcher saved', true === Settings::get( 'show_comments' ) );
evft_ok( 'unknown views dropped', array( 'month' ) === Settings::get( 'enabled_views' ) );
// Week is Eventful Pro's view (it may be the default even when not enabled, as in TEC).
evft_ok( 'default view: week only with Pro, otherwise list', ( class_exists( '\\ThemeAtelier\\EventfulPro\\Calendar\\Views' ) ? 'week' : 'list' ) === Settings::get( 'default_view' ), (string) Settings::get( 'default_view' ) );
evft_ok( 'invalid cutoff → 00:00', '00:00' === Settings::get( 'multiday_cutoff' ) );
evft_ok( 'HTML kses-filtered', false === strpos( (string) Settings::get( 'before_html' ), '<script' ) && false !== strpos( (string) Settings::get( 'before_html' ), '<p>Hi</p>' ) );
evft_ok( 'currency symbol', '€' === Settings::get( 'currency_symbol' ) );
evft_ok( 'slug change schedules one rewrite flush', (bool) get_option( 'eventful_rewrite_flush' ) );
$other = get_option( 'eventful_settings' );
evft_ok( 'stored as ev_ keys in eventful_settings', is_array( $other ) && isset( $other['ev_events_slug'] ) && ! get_option( 'eventful_events_settings' ) );

delete_option( 'eventful_rewrite_flush' );
$req = new WP_REST_Request( 'POST', "/{$ed['ns']}/settings" );
$req->set_param( 'values', array( 'ev_currency_symbol' => '£' ) );
rest_do_request( $req );
evft_ok( 'non-slug change: no flush', ! get_option( 'eventful_rewrite_flush' ) );

// Restore defaults for later test files.
$opt = get_option( 'eventful_settings' );
foreach ( array_keys( $opt ) as $k ) {
	if ( 0 === strpos( $k, Settings::PREFIX ) ) {
		unset( $opt[ $k ] );
	}
}
update_option( 'eventful_settings', $opt );
evft_ok( 'reset to defaults', 'events' === Settings::get( 'events_slug' ) );
evft_done( 'settings' );
