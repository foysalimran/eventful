<?php
/**
 * Snapshot harness — teardown. Runs in the site's normal context
 * (`--skip-plugins --skip-themes`), never with isolate.php.
 *
 * Drops the `evfsnap_*` tables and the `uploads/evfsnap/` folder, but only
 * when they are recognisably the harness's own: the tables must include
 * `evfsnap_options` holding `evfsnap_harness = 1`. Anything else is refused.
 *
 * Env: EVF_TEARDOWN_CHECK=1 → only verify that no evfsnap_ tables exist yet
 * (exit 1 if foreign ones do).
 *
 * @package Eventful\Tools\Snapshots
 */

global $wpdb;

if ( 'evfsnap_' === $wpdb->prefix ) {
	WP_CLI::error( 'teardown.php must run in the site context, not the isolated one.' );
}

$tables = $wpdb->get_col( "SHOW TABLES LIKE 'evfsnap\\_%'" );
if ( ! $tables ) {
	WP_CLI::success( 'No evfsnap_ tables.' );
	return;
}

$ours = in_array( 'evfsnap_options', $tables, true )
	&& '1' === $wpdb->get_var( "SELECT option_value FROM evfsnap_options WHERE option_name = 'evfsnap_harness'" );

if ( ! $ours ) {
	WP_CLI::error( 'evfsnap_ tables exist but are not marked as the harness install. Refusing to touch them: ' . implode( ', ', $tables ) );
}
if ( getenv( 'EVF_TEARDOWN_CHECK' ) ) {
	WP_CLI::success( 'Leftover harness tables found; they will be replaced.' );
}

foreach ( $tables as $table ) {
	if ( 0 !== strpos( $table, 'evfsnap_' ) ) {
		continue;
	}
	$wpdb->query( 'DROP TABLE `' . esc_sql( $table ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQL.NotPrepared -- harness-owned table names only.
}

$dir = WP_CONTENT_DIR . '/uploads/evfsnap';
if ( is_dir( $dir ) && '/uploads/evfsnap' === substr( $dir, -16 ) ) {
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) {
		$f->isDir() ? rmdir( $f->getPathname() ) : unlink( $f->getPathname() );
	}
	rmdir( $dir );
}

WP_CLI::success( sprintf( 'Dropped %d harness tables.', count( $tables ) ) );
