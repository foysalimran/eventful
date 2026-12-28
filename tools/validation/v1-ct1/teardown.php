<?php
/** Drop the evflab_ tables (site context, --skip-plugins). Refuses unmarked tables. */
global $wpdb;
if ( 'evflab_' === $wpdb->prefix ) {
	WP_CLI::error( 'Run in the site context.' );
}
$tables = $wpdb->get_col( "SHOW TABLES LIKE 'evflab\\_%'" );
if ( ! $tables ) {
	return;
}
if ( ! in_array( 'evflab_options', $tables, true ) || '1' !== $wpdb->get_var( "SELECT option_value FROM evflab_options WHERE option_name = 'evflab_harness'" ) ) {
	WP_CLI::error( 'evflab_ tables exist but are not marked as the lab install; refusing: ' . implode( ', ', $tables ) );
}
// Some plugins create SQL views too; drop each object with the right statement.
$kinds = $wpdb->get_results( "SHOW FULL TABLES LIKE 'evflab\\_%'", ARRAY_N );
foreach ( $kinds as $row ) {
	if ( 0 === strpos( $row[0], 'evflab_' ) ) {
		$wpdb->query( ( 'VIEW' === $row[1] ? 'DROP VIEW `' : 'DROP TABLE `' ) . esc_sql( $row[0] ) . '`' );
	}
}
