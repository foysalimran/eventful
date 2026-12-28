<?php
/**
 * Legacy fixture: the same data as a site whose events were never moved into
 * The Events Calendar's custom tables (post meta only). Removes the custom
 * table rows of the fixture events in the throwaway install.
 */
require __DIR__ . '/_lib.php';
global $wpdb;
$n = 0;
foreach ( array( 'tec_occurrences', 'tec_events' ) as $t ) {
	$table = $wpdb->prefix . $t;
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
		$n += (int) $wpdb->query( "DELETE FROM {$table}" ); // phpcs:ignore WordPress.DB
	}
}
WP_CLI::success( "Legacy fixture: {$n} custom-table rows removed; events live in post meta only." );
