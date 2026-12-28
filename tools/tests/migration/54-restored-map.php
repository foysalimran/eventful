<?php
/**
 * BUG-019: a site restored from a backup taken before the migration.
 *
 * The mapping table is created when a migration starts, so a backup taken
 * before it doesn't hold it. A restore that replaces only the tables in the
 * backup (the usual way) brings back posts, comments and options, but leaves
 * the mapping table with rows that point at copies which no longer exist.
 * New posts and comments then reuse those IDs. A second migration must make
 * new copies and never write to those unrelated rows.
 *
 * B: a leftover row of every kind is ignored by lookups and redirects, and
 *    deleted by the prune at the start of a new run (rows only).
 * C: a backup taken after the table existed (first run, Return to TEC) is
 *    restored over newer posts and comments; the next run prunes and copies.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Migration\Copier;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;
use ThemeAtelier\EventfulCore\Standalone\Migration\Redirects;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;

global $wpdb;
$fx = evfm_fx();
evfm_reset();
$tec = evfm_tec_checksum();

$first = evfm_migrate();
evft_ok( 'first run done', ! is_wp_error( $first ) && 'done' === $first['status'] );
$top       = (int) $fx['comments']['top'];
$old_event = (int) $fx['events']['money'];
$c_id      = Map::new_id( 'comment', $top );
$p_id      = Map::new_id( 'event', $old_event );
evft_ok( 'the mapping table points at a comment copy and an event copy', $c_id > 0 && $p_id > 0 );

// "Restore": the copies and the run state go, the mapping table stays.
$restore = static function () {
	global $wpdb;
	foreach ( array( 'EVENT', 'VENUE', 'ORGANIZER' ) as $name ) {
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = %s", Copier::MARKER, Ids::eventful( $name ) ) ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}
	foreach ( get_terms( array( 'taxonomy' => Ids::eventful( 'CATEGORY' ), 'hide_empty' => false, 'fields' => 'ids' ) ) as $t ) {
		wp_delete_term( $t, Ids::eventful( 'CATEGORY' ) );
	}
	delete_option( Engine::STATE );
	$s             = Mode::state();
	$s['provider'] = Mode::TEC;
	update_option( Mode::OPTION, $s );
	wp_cache_flush();
};
$restore();
evft_ok( 'after the "restore": no copies, mapping rows left', 0 === evfm_copy_count() && Map::total() > 0 && ! get_comment( $c_id ) && ! get_post( $p_id ) );

// New content takes the freed IDs: a blog post and a visitor's comment on it.
$wpdb->insert( $wpdb->posts, array( 'ID' => $p_id, 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'EVFM unrelated post', 'post_name' => 'evfm-unrelated-post', 'post_content' => 'UNRELATED-POST', 'post_date' => '2030-01-01 00:00:00', 'post_date_gmt' => '2030-01-01 00:00:00', 'post_modified' => '2030-01-01 00:00:00', 'post_modified_gmt' => '2030-01-01 00:00:00', 'post_excerpt' => '', 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '' ) );
$wpdb->insert( $wpdb->comments, array( 'comment_ID' => $c_id, 'comment_post_ID' => $p_id, 'comment_author' => 'Visitor', 'comment_author_email' => 'visitor@example.invalid', 'comment_content' => 'UNRELATED-COMMENT', 'comment_approved' => '1', 'comment_date' => '2030-01-01 00:00:00', 'comment_date_gmt' => '2030-01-01 00:00:00' ) );
add_comment_meta( $c_id, 'evfm_unrelated', 'keep' );
clean_post_cache( $p_id );
clean_comment_cache( $c_id );
$before_post    = get_post( $p_id, ARRAY_A );
$before_comment = get_comment( $c_id, ARRAY_A );

$second = evfm_migrate();
wp_cache_flush();
evft_ok( 'second run done', ! is_wp_error( $second ) && 'done' === $second['status'], is_wp_error( $second ) ? $second->get_error_message() : wp_json_encode( $second['counts'] ) );
evft_ok( 'the unrelated post is unchanged', get_post( $p_id, ARRAY_A ) == $before_post ); // phpcs:ignore Universal.Operators.StrictComparisons
evft_ok( 'the unrelated comment is unchanged, with its meta', get_comment( $c_id, ARRAY_A ) == $before_comment && 'keep' === get_comment_meta( $c_id, 'evfm_unrelated', true ) ); // phpcs:ignore Universal.Operators.StrictComparisons
$new_c = Map::new_id( 'comment', $top );
$new_p = Map::new_id( 'event', $old_event );
evft_ok( 'new copies were made, with the marker', $new_c && $new_c !== $c_id && (int) get_comment_meta( $new_c, Copier::MARKER, true ) === $top && $new_p && $new_p !== $p_id && (int) get_post_meta( $new_p, Copier::MARKER, true ) === $old_event );
evft_ok( 'the copied comment sits on the copied event', $new_c && (int) get_comment( $new_c )->comment_post_ID === Map::new_id( 'event', (int) get_comment( $top )->comment_post_ID ) );
evft_ok( "The Events Calendar's data unchanged", evfm_tec_checksum() === $tec );

// Roll back with only leftover rows: deletes nothing that isn't a marked copy.
Engine::rollback();
wp_delete_comment( $c_id, true );
wp_delete_post( $p_id, true );
evfm_reset();
$third = evfm_migrate();
$c2    = Map::new_id( 'comment', $top );
$restore();
$blog = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'EVFM blog post' ) );
$wpdb->insert( $wpdb->comments, array( 'comment_ID' => $c2, 'comment_post_ID' => $blog, 'comment_author' => 'Visitor', 'comment_author_email' => 'visitor@example.invalid', 'comment_content' => 'UNRELATED-COMMENT-2', 'comment_approved' => '1', 'comment_date' => '2030-01-01 00:00:00', 'comment_date_gmt' => '2030-01-01 00:00:00' ) );
clean_comment_cache( $c2 );
$rows = Map::total();
$rb   = Engine::rollback();
wp_cache_flush();
evft_ok( 'rollback with only leftover rows: rows removed, unrelated comment kept, TEC mode', ! is_wp_error( $third ) && $rows > 0 && ! is_wp_error( $rb ) && 0 === Map::total() && 'UNRELATED-COMMENT-2' === get_comment( $c2 )->comment_content && Mode::TEC === Mode::provider(), is_wp_error( $rb ) ? $rb->get_error_message() : '' );
evft_ok( "The Events Calendar's data unchanged after the rollback", evfm_tec_checksum() === $tec );

// B. A leftover row of every kind: lookups and redirects ignore it, and a new
// run's prune deletes exactly those rows.
evfm_reset();
$run = evfm_migrate();
Migration::return_now();
wp_cache_flush();
$valid      = Map::total();
$valid_ids  = array();
foreach ( $fx['events'] as $old ) {
	$valid_ids[ (int) $old ] = Map::new_id( 'event', (int) $old );
}
$blog2    = wp_insert_post( array( 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'EVFM blog post 2', 'post_name' => 'evfm-blog-2' ) );
$bcomment = wp_insert_comment( array( 'comment_post_ID' => $blog2, 'comment_content' => 'UNRELATED-COMMENT-3', 'comment_approved' => 1 ) );
$own_org  = wp_insert_post( array( 'post_type' => Ids::eventful( 'ORGANIZER' ), 'post_status' => 'publish', 'post_title' => 'EVFM own organizer' ) );
$own_cat  = wp_insert_term( 'EVFM own category', Ids::eventful( 'CATEGORY' ), array( 'slug' => 'evfm-own-cat' ) );
$own_cat  = is_wp_error( $own_cat ) ? 0 : (int) $own_cat['term_id'];
$own_ev   = wp_insert_post( array( 'post_type' => Ids::eventful( 'EVENT' ), 'post_status' => 'publish', 'post_title' => 'EVFM own event', 'post_name' => 'evfm-own-event' ) );
$stale    = array(
	array( 'event', 900001, $blog2 ),
	array( 'venue', 900002, 99999999 ),
	array( 'organizer', 900003, $own_org ),
	array( 'category', 900004, $own_cat ),
	array( 'comment', 900005, (int) $bcomment ),
);
foreach ( $stale as $s ) {
	Map::put( $s[0], $s[1], array( 'new_id' => $s[2], 'old_slug' => 'evfm-stale-' . $s[0], 'new_slug' => 'evfm-stale-' . $s[0], 'source_hash' => '', 'status' => 'done', 'run_id' => 'stale' ) );
}
Map::put( 'event_moved', $own_ev, array( 'new_id' => 1, 'old_slug' => 'evfm-own-event-old', 'new_slug' => 'evfm-own-event-2', 'source_hash' => '', 'status' => 'done', 'run_id' => 'stale' ) );
Map::put( 'category_moved', $own_cat, array( 'new_id' => 1, 'old_slug' => 'evfm-own-cat-old', 'new_slug' => 'evfm-own-cat-2', 'source_hash' => '', 'status' => 'done', 'run_id' => 'stale' ) );
$ignored = true;
foreach ( $stale as $s ) {
	$ignored = $ignored && 0 === Map::new_id( $s[0], $s[1] );
}
evft_ok( 'leftover rows of every kind: new_id() ignores them', ! is_wp_error( $run ) && $ignored && $valid > 0 );
evft_ok( 'leftover rows: old addresses are not redirected to unrelated content', null === Redirects::target( array( 'p' => '900001' ) ) && null === Redirects::target( array( Ids::tec( 'EVENT' ) => 'evfm-stale-event' ) ) && null === Redirects::target( array( Ids::tec( 'CATEGORY' ) => 'evfm-stale-category' ) ) );
$pruned = Map::prune();
wp_cache_flush();
$still = true;
foreach ( $valid_ids as $old => $new ) {
	$still = $still && $new === Map::new_id( 'event', $old );
}
evft_ok( 'prune deletes the 7 leftover rows and keeps every true row', 7 === $pruned && Map::total() === $valid && $still, "pruned {$pruned}, total " . Map::total() . ", valid {$valid}" );
evft_ok( 'prune changes no post, term or comment', get_post( $blog2 ) && get_post( $own_org ) && get_term( $own_cat ) && 'evfm-own-event' === get_post_field( 'post_name', $own_ev ) && 'UNRELATED-COMMENT-3' === get_comment( $bcomment )->comment_content );

// C. A restore of a backup that already held the mapping table (taken after a
// first migration and Return to TEC), while posts and comments are newer.
$backup_rows = $wpdb->get_results( 'SELECT kind, old_id, new_id, old_slug, new_slug, source_hash, status, run_id FROM ' . Map::table(), ARRAY_A );
$copy_ev     = Map::new_id( 'event', $old_event );
$copy_c      = Map::new_id( 'comment', $top );
Engine::rollback();
wp_cache_flush();
$wpdb->insert( $wpdb->posts, array( 'ID' => $copy_ev, 'post_type' => 'post', 'post_status' => 'publish', 'post_title' => 'EVFM unrelated post C', 'post_name' => 'evfm-unrelated-post-c', 'post_content' => 'UNRELATED-POST-C', 'post_date' => '2030-01-01 00:00:00', 'post_date_gmt' => '2030-01-01 00:00:00', 'post_modified' => '2030-01-01 00:00:00', 'post_modified_gmt' => '2030-01-01 00:00:00', 'post_excerpt' => '', 'to_ping' => '', 'pinged' => '', 'post_content_filtered' => '' ) );
$wpdb->insert( $wpdb->comments, array( 'comment_ID' => $copy_c, 'comment_post_ID' => $copy_ev, 'comment_author' => 'Visitor', 'comment_content' => 'UNRELATED-COMMENT-C', 'comment_approved' => '1', 'comment_date' => '2030-01-01 00:00:00', 'comment_date_gmt' => '2030-01-01 00:00:00' ) );
foreach ( $backup_rows as $r ) {
	$wpdb->insert( Map::table(), $r );
}
clean_post_cache( $copy_ev );
clean_comment_cache( $copy_c );
$before_c_post    = get_post( $copy_ev, ARRAY_A );
$before_c_comment = get_comment( $copy_c, ARRAY_A );
$sources          = $run['sources'];
$again            = evfm_migrate();
wp_cache_flush();
evft_ok( 'restored table: the new run prunes the leftover rows, copies, verifies and switches', ! is_wp_error( $again ) && 'done' === $again['status'] && (int) $again['pruned'] >= count( $backup_rows ) - 1, is_wp_error( $again ) ? $again->get_error_message() : wp_json_encode( array( $again['pruned'], count( $backup_rows ), $again['status'] ) ) );
evft_ok( 'restored table: the unrelated post and comment are unchanged', get_post( $copy_ev, ARRAY_A ) == $before_c_post && get_comment( $copy_c, ARRAY_A ) == $before_c_comment ); // phpcs:ignore Universal.Operators.StrictComparisons
evft_ok( 'restored table: one copy per source, no duplicates', evfm_copy_count() === (int) $run['counts']['event']['created'] + (int) $run['counts']['venue']['created'] + (int) $run['counts']['organizer']['created'], wp_json_encode( array( evfm_copy_count(), $run['counts'] ) ) );
evft_ok( "restored table: The Events Calendar's data unchanged", evfm_tec_checksum() === $tec );
Engine::rollback();
wp_delete_comment( $copy_c, true );
wp_delete_post( $copy_ev, true );
wp_delete_comment( $bcomment, true );
wp_delete_post( $blog2, true );
wp_delete_post( $own_org, true );
wp_delete_post( $own_ev, true );
wp_delete_term( $own_cat, Ids::eventful( 'CATEGORY' ) );

// Clean up.
wp_delete_comment( $c2, true );
wp_delete_post( $blog, true );
evfm_reset();
evft_ok( 'cleaned up', 0 === evfm_copy_count() && ! get_post( $p_id ) && ! get_comment( $c_id ) && ! get_comment( $c2 ) );
evft_done( 'restored site with a leftover mapping table (' . getenv( 'EVF_FIXTURE' ) . ')' );
