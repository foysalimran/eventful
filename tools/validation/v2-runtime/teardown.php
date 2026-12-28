<?php
/** Drop the evflab2_ tables (site context, --skip-plugins). Refuses unmarked tables. */
global $wpdb;
$tables = $wpdb->get_col( "SHOW TABLES LIKE 'evflab2\\_%'" );
if ( ! $tables ) {
	return;
}
if ( ! in_array( 'evflab2_options', $tables, true ) || '1' !== $wpdb->get_var( "SELECT option_value FROM evflab2_options WHERE option_name = 'evflab_harness'" ) ) {
	WP_CLI::error( 'evflab2_ tables exist but are not marked as the lab install; refusing.' );
}
// Some plugins create SQL views too; drop each object with the right statement.
$kinds = $wpdb->get_results( "SHOW FULL TABLES LIKE 'evflab2\\_%'", ARRAY_N );
foreach ( $kinds as $row ) {
	if ( 0 === strpos( $row[0], 'evflab2_' ) ) {
		$wpdb->query( ( 'VIEW' === $row[1] ? 'DROP VIEW `' : 'DROP TABLE `' ) . esc_sql( $row[0] ) . '`' );
	}
}
