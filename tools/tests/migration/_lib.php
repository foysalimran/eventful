<?php
/**
 * Shared helpers for tools/tests/migration/*.php (run by migration.sh in the
 * isolated evfsnap_ install, The Events Calendar active unless noted).
 */
require_once dirname( __DIR__ ) . '/standalone/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Migration\Copier;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;
use ThemeAtelier\EventfulCore\Standalone\Migration\Slugs;

/**
 * Fixture IDs written by _fixtures.php.
 *
 * @return array
 */
function evfm_fx() {
	return (array) get_option( 'evfm_fixtures', array() );
}

/**
 * Remove every copy and all migration state WITHOUT the engine (raw SQL on
 * Eventful's own rows only), so each test starts from TEC mode, no copies.
 *
 * @return void
 */
function evfm_reset() {
	global $wpdb;
	// Copies carry the marker; Eventful's own posts (no marker) are kept.
	foreach ( array( 'EVENT', 'VENUE', 'ORGANIZER' ) as $name ) {
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = %s", Copier::MARKER, Ids::eventful( $name ) ) ) as $id ) {
			wp_delete_post( (int) $id, true );
		}
	}
	// Own events and categories moved out of a copy's way get their slugs back (D-43).
	Slugs::restore( 100000 );
	$fx = evfm_fx();
	if ( ! empty( $fx['own_conflict'] ) ) {
		// The fixture's own event keeps 'evfm-conflict' even when a test dropped the mapping table.
		$wpdb->update( $wpdb->posts, array( 'post_name' => 'evfm-conflict' ), array( 'ID' => (int) $fx['own_conflict'] ) );
		clean_post_cache( (int) $fx['own_conflict'] );
	}
	foreach ( get_terms( array( 'taxonomy' => Ids::eventful( 'CATEGORY' ), 'hide_empty' => false, 'fields' => 'ids' ) ) as $t ) {
		wp_delete_term( $t, Ids::eventful( 'CATEGORY' ) );
	}
	if ( Map::exists() ) {
		$wpdb->query( 'TRUNCATE TABLE ' . Map::table() );
	}
	delete_option( Engine::STATE );
	delete_option( Engine::LOCK );
	$s             = Mode::state();
	$s['provider'] = Mode::TEC;
	update_option( Mode::OPTION, $s );
	remove_all_actions( 'eventful_migration_item_copied' );
	remove_all_actions( 'eventful_migration_item_partial' );
	remove_all_filters( 'eventful_migration_batch_size' );
	wp_cache_flush();
}

/**
 * A fingerprint of every row of The Events Calendar's data (posts, meta,
 * category terms and term meta, term links, comments and comment meta, its
 * custom tables and options). Tag term counts are core data shared with
 * Eventful's copies and are left out.
 *
 * @return string
 */
function evfm_tec_checksum() {
	return md5( serialize( evfm_tec_parts() ) );
}

/**
 * evfm_tec_checksum() per part (to say which part changed).
 *
 * @return array part => md5
 */
function evfm_tec_parts() {
	global $wpdb;
	$types = array( Ids::tec( 'EVENT' ), Ids::tec( 'VENUE' ), Ids::tec( 'ORGANIZER' ), Ids::tec( 'SERIES' ) );
	$in    = "'" . implode( "','", array_map( 'esc_sql', $types ) ) . "'";
	$parts = array();
	$parts[] = $wpdb->get_results( "SELECT * FROM {$wpdb->posts} WHERE post_type IN ({$in}) ORDER BY ID", ARRAY_A );
	$parts[] = $wpdb->get_results( "SELECT m.* FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id AND p.post_type IN ({$in}) ORDER BY m.meta_id", ARRAY_A );
	$cat     = esc_sql( Ids::tec( 'CATEGORY' ) );
	$parts[] = $wpdb->get_results( "SELECT t.*, tt.* FROM {$wpdb->terms} t INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id AND tt.taxonomy = '{$cat}' ORDER BY t.term_id", ARRAY_A );
	$parts[] = $wpdb->get_results( "SELECT tm.* FROM {$wpdb->termmeta} tm INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = tm.term_id AND tt.taxonomy = '{$cat}' ORDER BY tm.meta_id", ARRAY_A );
	$parts[] = $wpdb->get_results( "SELECT tr.* FROM {$wpdb->term_relationships} tr INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id AND p.post_type IN ({$in}) ORDER BY tr.object_id, tr.term_taxonomy_id", ARRAY_A );
	$parts[] = $wpdb->get_results( "SELECT c.* FROM {$wpdb->comments} c INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID AND p.post_type IN ({$in}) ORDER BY c.comment_ID", ARRAY_A );
	$parts[] = $wpdb->get_results( "SELECT cm.* FROM {$wpdb->commentmeta} cm INNER JOIN {$wpdb->comments} c ON c.comment_ID = cm.comment_id INNER JOIN {$wpdb->posts} p ON p.ID = c.comment_post_ID AND p.post_type IN ({$in}) ORDER BY cm.meta_id", ARRAY_A );
	foreach ( array( 'tec_events', 'tec_occurrences', 'tec_series_relationships' ) as $t ) {
		$table = $wpdb->prefix . $t;
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
			$parts[ $t ] = $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A );
		}
	}
	foreach ( $wpdb->get_results( "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'tribe%' OR option_name LIKE 'tec\\_%' ORDER BY option_name", ARRAY_A ) as $o ) {
		$parts[ 'option ' . $o['option_name'] ] = $o['option_value'];
	}
	$names = array( 'posts', 'postmeta', 'terms', 'termmeta', 'term_links', 'comments', 'commentmeta' );
	$out   = array();
	foreach ( $parts as $i => $rows ) {
		$out[ is_int( $i ) && isset( $names[ $i ] ) ? $names[ $i ] : $i ] = md5( serialize( $rows ) );
	}
	return $out;
}

/**
 * Run a whole migration (start + all batches).
 *
 * @param array $opts Engine::start() options.
 * @return array|\WP_Error Final state.
 */
function evfm_migrate( array $opts = array() ) {
	$s = Engine::start( array( 'backup' ), $opts );
	if ( is_wp_error( $s ) ) {
		return $s;
	}
	return Engine::run();
}

/**
 * Every copy of every kind (post types), by marker.
 *
 * @return int
 */
function evfm_copy_count() {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type IN (%s, %s, %s)", Copier::MARKER, Ids::eventful( 'EVENT' ), Ids::eventful( 'VENUE' ), Ids::eventful( 'ORGANIZER' ) ) );
}

/**
 * Count rows of Eventful's post types (any).
 *
 * @return int
 */
function evfm_eventful_posts() {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type IN (%s, %s, %s)", Ids::eventful( 'EVENT' ), Ids::eventful( 'VENUE' ), Ids::eventful( 'ORGANIZER' ) ) );
}

/**
 * Copies of event categories.
 *
 * @return int
 */
function evfm_eventful_terms() {
	global $wpdb;
	return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->term_taxonomy} WHERE taxonomy = %s", Ids::eventful( 'CATEGORY' ) ) );
}
