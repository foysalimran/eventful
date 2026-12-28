<?php
/**
 * Upgrade test: a JSON picture of the data an upgrade could change, written to
 * EVF_STATE. Uses only $wpdb and literal names, so it runs the same on 2.5.x
 * and 3.0.0.
 *  - every option (name => md5 of the value), except transients;
 *  - cron hooks; tables; post counts per type; The Events Calendar's data
 *    checksum (posts, meta, category terms and meta, term links, comments,
 *    comment meta, tec_* tables, tribe and tec_ options) per part;
 *  - Eventful's own rows (eventful_* post types and terms, migration map rows).
 */
global $wpdb;
$p = $wpdb->prefix;
$state = array( 'options' => array(), 'cron' => array(), 'tables' => array(), 'posts' => array(), 'tec' => array(), 'eventful' => array() );
foreach ( $wpdb->get_results( "SELECT option_name, option_value, autoload FROM {$p}options WHERE option_name NOT LIKE '\\_transient%' AND option_name NOT LIKE '\\_site\\_transient%' ORDER BY option_name", ARRAY_A ) as $o ) {
	$state['options'][ $o['option_name'] ] = md5( $o['option_value'] ) . ' ' . $o['autoload'];
}
foreach ( (array) _get_cron_array() as $ts => $hooks ) {
	foreach ( (array) $hooks as $hook => $_ ) {
		$state['cron'][] = $hook;
	}
}
$state['cron'] = array_values( array_unique( $state['cron'] ) );
sort( $state['cron'] );
$state['tables'] = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $p ) . '%' ) );
foreach ( $wpdb->get_results( "SELECT post_type, COUNT(*) n FROM {$p}posts GROUP BY post_type ORDER BY post_type", ARRAY_A ) as $r ) {
	$state['posts'][ $r['post_type'] ] = (int) $r['n'];
}
$in = "'tribe_events','tribe_venue','tribe_organizer','tribe_event_series'";
$cat = 'tribe_events_cat';
$parts = array(
	'posts'       => "SELECT * FROM {$p}posts WHERE post_type IN ({$in}) ORDER BY ID",
	'postmeta'    => "SELECT m.* FROM {$p}postmeta m INNER JOIN {$p}posts x ON x.ID = m.post_id AND x.post_type IN ({$in}) ORDER BY m.meta_id",
	'terms'       => "SELECT t.*, tt.* FROM {$p}terms t INNER JOIN {$p}term_taxonomy tt ON tt.term_id = t.term_id AND tt.taxonomy = '{$cat}' ORDER BY t.term_id",
	'termmeta'    => "SELECT tm.* FROM {$p}termmeta tm INNER JOIN {$p}term_taxonomy tt ON tt.term_id = tm.term_id AND tt.taxonomy = '{$cat}' ORDER BY tm.meta_id",
	'term_links'  => "SELECT tr.* FROM {$p}term_relationships tr INNER JOIN {$p}posts x ON x.ID = tr.object_id AND x.post_type IN ({$in}) ORDER BY tr.object_id, tr.term_taxonomy_id",
	'comments'    => "SELECT c.* FROM {$p}comments c INNER JOIN {$p}posts x ON x.ID = c.comment_post_ID AND x.post_type IN ({$in}) ORDER BY c.comment_ID",
	'commentmeta' => "SELECT cm.* FROM {$p}commentmeta cm INNER JOIN {$p}comments c ON c.comment_ID = cm.comment_id INNER JOIN {$p}posts x ON x.ID = c.comment_post_ID AND x.post_type IN ({$in}) ORDER BY cm.meta_id",
);
foreach ( $parts as $k => $sql ) {
	$state['tec'][ $k ] = md5( serialize( $wpdb->get_results( $sql, ARRAY_A ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- fixed names.
}
foreach ( array( 'tec_events', 'tec_occurrences', 'tec_series_relationships' ) as $t ) {
	if ( in_array( $p . $t, $state['tables'], true ) ) {
		$state['tec'][ $t ] = md5( serialize( $wpdb->get_results( "SELECT * FROM {$p}{$t}", ARRAY_A ) ) );
	}
}
$state['eventful']['posts'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}posts WHERE post_type IN ('eventful_events','eventful_venue','eventful_organizer')" );
$state['eventful']['terms'] = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}term_taxonomy WHERE taxonomy = 'eventful_events_cat'" );
$state['eventful']['map_rows'] = in_array( $p . 'eventful_migration_map', $state['tables'], true ) ? (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$p}eventful_migration_map" ) : -1;
$install = get_option( 'eventful_install', false );
$state['eventful']['install'] = false === $install ? null : $install;
file_put_contents( getenv( 'EVF_STATE' ), wp_json_encode( $state, JSON_PRETTY_PRINT ) );
