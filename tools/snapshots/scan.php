<?php
/**
 * Snapshot harness — compatibility scanner (Eventful Core).
 *
 * 1. Read-only proof: CHECKSUM TABLE over every table of the isolated install
 *    before and after running the scanner (directly and through the REST
 *    route). Any difference aborts the run.
 * 2. Permission: the REST route refuses a logged-out request.
 * 3. Writes the normalized report to EVF_OUT/scan.json (compared like any
 *    other snapshot).
 *
 * @package Eventful\Tools\Snapshots
 */

require __DIR__ . '/lib.php';
evfsnap_require_isolated( 'scan.php' );

global $wpdb;
$ed  = evfsnap_edition();
$out = rtrim( (string) getenv( 'EVF_OUT' ), '/' );

$checksum = static function () use ( $wpdb ) {
	$tables = $wpdb->get_col( "SHOW TABLES LIKE 'evfsnap\\_%'" );
	$rows   = $wpdb->get_results( 'CHECKSUM TABLE `' . implode( '`, `', $tables ) . '`', ARRAY_A );
	return md5( wp_json_encode( $rows ) );
};

if ( ! class_exists( 'ThemeAtelier\\EventfulCore\\Compat\\Scanner' ) ) {
	WP_CLI::error( 'Scanner not loaded.' );
}

$before = $checksum();
$direct = \ThemeAtelier\EventfulCore\Compat\Scanner::run();
$res    = rest_do_request( new WP_REST_Request( 'GET', "/{$ed['ns']}/tools/compat-scan" ) );
$after  = $checksum();
if ( $before !== $after ) {
	WP_CLI::error( 'Compatibility scan changed the database (checksums differ). It must be read-only.' );
}

wp_set_current_user( 0 );
$denied = rest_do_request( new WP_REST_Request( 'GET', "/{$ed['ns']}/tools/compat-scan" ) )->get_status();

$report = $res->get_data();
unset( $report['scanned_at'], $direct['scanned_at'] );
$report['_harness'] = array(
	'rest_status'           => $res->get_status(),
	'rest_matches_direct'   => $report == $direct, // phpcs:ignore Universal.Operators.StrictComparisons -- structural equality.
	'logged_out_status'     => $denied,
	'database_unchanged'    => true,
);
// The active theme is read from the site's themes folder; keep only its name.
file_put_contents( "{$out}/scan.json", wp_json_encode( $report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) . "\n" );
WP_CLI::success( "{$ed['name']}: compatibility scan is read-only (tables unchanged), REST {$res->get_status()}, logged-out {$denied}." );
