<?php
/**
 * Check: TEC mode with The Events Calendar inactive (existing install).
 * Run by admin-without-tec.sh inside the isolated evfsnap_ install.
 */
require dirname( __DIR__ ) . '/snapshots/lib.php';
evfsnap_require_isolated( 'admin-without-tec.php' );
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;

$ed   = evfsnap_edition();
$fail = 0;
$ok   = static function ( $label, $cond ) use ( &$fail ) {
	echo ( $cond ? 'ok   ' : 'FAIL ' ) . $label . "\n";
	if ( ! $cond ) {
		$fail++;
	}
};
$ok( 'classified existing / provider tec', 'existing' === ( Mode::state()['status'] ?? '' ) && Mode::TEC === Mode::provider() );
$ok( 'The Events Calendar not loaded', ! Mode::tec_loaded() );
// D-50: no "Requires Plugins" header, so WordPress lets Eventful activate
// without The Events Calendar (both plugins' main files).
foreach ( array( 'eventful/eventful.php', 'eventful-pro/eventful-pro.php' ) as $main ) {
	$hdr = get_file_data( WP_PLUGIN_DIR . '/' . $main, array( 'requires' => 'Requires Plugins' ) );
	$ok( "{$main}: no Requires Plugins header", file_exists( WP_PLUGIN_DIR . '/' . $main ) && '' === $hdr['requires'] );
}
$ok( 'no event structures registered (ownership rule)', ! post_type_exists( Ids::EVENT() ) && ! taxonomy_exists( Ids::CATEGORY() ) );
$ok( 'event source not ready (front end keeps the fallback)', ! \ThemeAtelier\EventfulCore\Events::is_ready() );
foreach ( array( '/settings', '/schema/layout', '/posts/layout', '/tools/views', '/tools/compat-scan' ) as $route ) {
	$res = rest_do_request( new WP_REST_Request( 'GET', "/{$ed['ns']}{$route}" ) );
	$ok( "REST GET {$route} → 200", 200 === $res->get_status() );
	if ( '/tools/compat-scan' === $route ) {
		$tec = $res->get_data()['tec'];
		$ok( 'scan sees TEC installed, inactive', $tec['installed'] && ! $tec['active'] && ! $tec['loaded'] );
	}
}
global $wpdb;
$before = $wpdb->get_col( "SELECT option_name FROM {$wpdb->options}" );
do_action( 'admin_init' );
$added = array_diff( $wpdb->get_col( "SELECT option_name FROM {$wpdb->options}" ), $before );
$ours  = array_values( array_filter( $added, static function ( $o ) {
	return 0 === strpos( $o, 'eventful' ) || 0 === strpos( $o, 'ta_eventful' );
} ) );
echo '     (options added during admin_init: ' . ( $added ? implode( ', ', $added ) : 'none' ) . ")\n";
$ok( 'admin_init wrote no Eventful options (DB updates skipped)', ! $ours );
$ok( 'shortcode shows the admin-only fallback message', false !== strpos( do_shortcode( '[eventful id="1"]' ), 'eventful-tec-missing' ) );
wp_set_current_user( 0 );
$ok( 'shortcode shows nothing to visitors', '' === do_shortcode( '[eventful id="1"]' ) );
$ok( 'AJAX handler is the 503 stub', false !== has_action( 'wp_ajax_nopriv_event_grid_ajax', $ed['pro'] ? 'eventful_pro_tec_missing_ajax' : 'eventful_tec_missing_ajax' ) );
echo $fail ? "\n{$fail} FAILED\n" : "\nall passed\n";
exit( $fail ? 1 : 0 );
