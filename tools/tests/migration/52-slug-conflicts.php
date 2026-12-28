<?php
/**
 * D-43: slugs of The Events Calendar's events and categories that Eventful
 * already uses (its own events and categories from an earlier Standalone
 * period).
 *  - Same slug: listed by the preflight (old address, Eventful item, new
 *    slug), in the preview and the run report; the copy keeps the address,
 *    the Eventful item moves to the proposed slug.
 *  - Same slug on a different post type or taxonomy: no conflict.
 *  - Several conflicts at once, a proposed slug already used elsewhere,
 *    a draft holder, a TEC event that was not public, a category.
 *  - Running twice: nothing listed or moved again.
 *  - Rollback gives every Eventful item its slug back.
 * The Events Calendar's data is unchanged throughout.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Admin\Migration;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;
use ThemeAtelier\EventfulCore\Standalone\Migration\Preflight;
use ThemeAtelier\EventfulCore\Standalone\Migration\Slugs;

$fx     = evfm_fx();
evfm_reset();
$before = evfm_tec_checksum();
$slug   = static function ( $id ) {
	return (string) get_post_field( 'post_name', (int) $id );
};
$ev_type = Ids::eventful( 'EVENT' );
$own     = static function ( $title, $name, $status = 'publish', $type = null ) use ( $ev_type ) {
	$id = wp_insert_post( array( 'post_type' => $type ? $type : $ev_type, 'post_title' => $title, 'post_name' => $name, 'post_status' => $status ), true );
	if ( is_wp_error( $id ) ) {
		WP_CLI::error( $id->get_error_message() );
	}
	// wp_insert_post makes a draft slug unique only when published; force the exact slug.
	$GLOBALS['wpdb']->update( $GLOBALS['wpdb']->posts, array( 'post_name' => $name ), array( 'ID' => $id ) );
	clean_post_cache( $id );
	return (int) $id;
};
$money   = $slug( $fx['events']['money'] );   // evfm-money (published)
$misc    = $slug( $fx['events']['misc'] );    // published
$private = $slug( $fx['events']['private'] ); // private: not public
$full    = $slug( $fx['events']['full'] );

// ── Same slug on different post types / taxonomies: not a conflict. ──
$made   = array();
$made[] = $own( 'Own venue named like an event', $full, 'publish', Ids::eventful( 'VENUE' ) );
$made[] = $own( 'Own event named like a venue', $slug( $fx['venues']['hall'] ), 'publish' );
$made[] = (int) wp_insert_post( array( 'post_type' => 'page', 'post_title' => 'Page named like an event', 'post_name' => $misc, 'post_status' => 'publish' ) );
$tag    = wp_insert_term( 'Tag named like a category', 'post_tag', array( 'slug' => 'talks' ) );
$found  = Slugs::find();
$only   = array_map(
	static function ( $i ) {
		return $i['kind'] . ':' . $i['slug'];
	},
	$found['items']
);
evft_ok( 'other post types and taxonomies: only the fixture\'s own event is a conflict', array( 'event:evfm-conflict' ) === $only, wp_json_encode( $only ) );

// ── Several conflicts. ──
$h_money  = $own( 'Own Money', $money );                        // published holder
$h_money2 = $own( 'Own Money 2', $money . '-2' );               // so the proposal must skip -2
$h_misc   = $own( 'Own Misc draft', $misc, 'draft' );            // draft holder of a public address
$h_priv   = $own( 'Own Private', $private );                     // TEC event not public
$c_talks  = wp_insert_term( 'Own Talks', Ids::eventful( 'CATEGORY' ), array( 'slug' => 'talks' ) );
$c_music  = wp_insert_term( 'Music', Ids::eventful( 'CATEGORY' ), array( 'slug' => 'music' ) ); // same name and slug
$c_talks  = (int) $c_talks['term_id'];
$c_music  = (int) $c_music['term_id'];

$pre   = Preflight::run();
$found = $pre['slugs'];
$by    = array();
foreach ( $found['items'] as $i ) {
	$by[ $i['kind'] . ':' . $i['existing']['id'] ] = $i;
}
$want = array(
	'event:' . $fx['own_conflict'] => array( 'existing_moved', 'evfm-conflict-2' ),
	'event:' . $h_money            => array( 'existing_moved', $money . '-3' ),
	'event:' . $h_misc             => array( 'existing_moved', $misc . '-2' ),
	'event:' . $h_priv             => array( 'copy_renamed', $private . '-2' ),
	'category:' . $c_talks         => array( 'existing_moved', 'talks-2' ),
	'category:' . $c_music         => array( 'existing_moved', 'music-2' ),
);
$got = array();
foreach ( $by as $k => $i ) {
	$got[ $k ] = array( $i['action'], $i['new_slug'] );
}
ksort( $want );
ksort( $got );
evft_ok( 'preflight lists every conflict with what happens and the proposed slug', $want === $got && 6 === $found['total'], wp_json_encode( $got ) );
$ev_url = $by[ 'event:' . $h_money ]['old_url'];
evft_ok( 'old address is The Events Calendar\'s', untrailingslashit( $ev_url ) === untrailingslashit( get_permalink( $fx['events']['money'] ) ), $ev_url );
evft_ok( 'the Eventful item is named', 'Own Money' === $by[ 'event:' . $h_money ]['existing']['title'] && 'draft' === $by[ 'event:' . $h_misc ]['existing']['status'] && ! $by[ 'event:' . $h_priv ]['public'] );
$w = array_values( array_filter( $pre['warnings'], static function ( $w ) {
	return 'slugs' === $w[0];
} ) );
evft_ok( 'a warning, not a blocker', $w && ! $pre['blockers'] && false !== strpos( $w[0][1], '6 slugs' ) && false !== strpos( $w[0][1], 'move to a new slug: 5' ), $w ? $w[0][1] : '' );
wp_set_current_user( get_user_by( 'login', 'evfsnap' )->ID );
ob_start();
Migration::render_step( 'preview' );
$html = (string) ob_get_clean();
evft_ok( 'preview: table with the old address, the item and the new slug (Eventful\'s events are hidden in TEC mode, so no edit link)', false !== strpos( $html, 'Slugs already used in Eventful' ) && false !== strpos( $html, esc_html( $ev_url ) ) && false !== strpos( $html, 'Own Money' ) && false !== strpos( $html, $money . '-3' ) && false !== strpos( $html, 'Not public in The Events Calendar (private)' ), wp_json_encode( array( false !== strpos( $html, 'Slugs already used in Eventful' ), false !== strpos( $html, esc_html( $ev_url ) ), false !== strpos( $html, 'Own Money' ), false !== strpos( $html, $money . '-3' ), false !== strpos( $html, 'Not public in The Events Calendar (private)' ) ) ) );
evft_ok( 'preflight and preview wrote nothing', evfm_tec_checksum() === $before && $money === $slug( $h_money ) && 'talks' === get_term( $c_talks )->slug );

// ── Migrate. ──
$s   = evfm_migrate();
$cp  = static function ( $key ) use ( $fx ) {
	return Map::new_id( 'event', (int) $fx['events'][ $key ] );
};
$cat = static function ( $key ) use ( $fx ) {
	return get_term( Map::new_id( 'category', (int) $fx['cats'][ $key ] ) );
};
evft_ok( 'migrated and verified', 'done' === $s['status'] && $s['verify']['ok'], wp_json_encode( $s['verify'] ) );
$actual = array(
	'event:' . $fx['own_conflict'] => $slug( $fx['own_conflict'] ),
	'event:' . $h_money            => $slug( $h_money ),
	'event:' . $h_misc             => $slug( $h_misc ),
	'event:' . $h_priv             => $slug( $cp( 'private' ) ),
	'category:' . $c_talks         => get_term( $c_talks )->slug,
	'category:' . $c_music         => get_term( $c_music )->slug,
);
$promised = array_map(
	static function ( $v ) {
		return $v[1];
	},
	$want
);
ksort( $actual );
evft_ok( 'the copy did what the preflight promised', $promised === $actual, wp_json_encode( $actual ) );
evft_ok( 'copies of public events and the categories kept the old slug', $money === $slug( $cp( 'money' ) ) && $misc === $slug( $cp( 'misc' ) ) && 'evfm-conflict' === $slug( $cp( 'conflict' ) ) && 'talks' === $cat( 'talks' )->slug && 'music' === $cat( 'music' )->slug );
evft_ok( 'not-public TEC event: the Eventful event kept its slug', $private === $slug( $h_priv ) );
evft_ok( 'the -2 event was not touched', $money . '-2' === $slug( $h_money2 ) );
evft_ok( 'own category kept its name; the copy has TEC\'s', 'Music' === get_term( $c_music )->name && 'Music' === $cat( 'music' )->name && (int) get_term( $c_music )->term_id !== (int) $cat( 'music' )->term_id );
$old = get_page_by_path( $money, OBJECT, $ev_type );
evft_ok( 'the old address now finds the copy', $old && (int) $old->ID === $cp( 'money' ) );
$moved = Map::counts();
evft_ok( 'moves recorded in the mapping table', 3 === $moved['event_moved']['done'] && 2 === $moved['category_moved']['done'], wp_json_encode( $moved ) );
$rc = array();
foreach ( $s['report']['slug_conflicts'] as $c ) {
	$rc[] = $c['action'];
}
evft_ok( 'run report lists the conflicts', 6 === count( $rc ) && 1 === count( array_keys( $rc, 'copy_renamed', true ) ), wp_json_encode( $s['report']['slug_conflicts'] ) );

// ── Running twice. ──
Migration::return_now();
$again = Slugs::find();
evft_ok( 'second preflight: no conflicts left', 0 === $again['total'], wp_json_encode( $again ) );
$s2 = evfm_migrate();
evft_ok(
	'second run: nothing moved, every slug as before',
	'done' === $s2['status'] && empty( $s2['report']['slug_conflicts'] ) && Map::counts() === $moved
		&& $money . '-3' === $slug( $h_money ) && $money === $slug( $cp( 'money' ) ) && 'talks-2' === get_term( $c_talks )->slug,
	wp_json_encode( $s2['report']['slug_conflicts'] )
);

// ── Rollback: every Eventful item gets its slug back. ──
$r = Engine::rollback();
evft_ok(
	'rollback: copies deleted, own items have their slugs back',
	'rolled_back' === $r['status'] && 0 === evfm_copy_count() && 0 === Map::total()
		&& 'evfm-conflict' === $slug( $fx['own_conflict'] ) && $money === $slug( $h_money ) && $misc === $slug( $h_misc ) && $private === $slug( $h_priv ) && $money . '-2' === $slug( $h_money2 )
		&& 'talks' === get_term( $c_talks )->slug && 'music' === get_term( $c_music )->slug && 5 === $r['counts']['slugs']['restored'],
	wp_json_encode( array( $r['counts'], $r['report'] ) )
);

// A slug changed by the user meanwhile is not overwritten.
evfm_migrate();
wp_update_post( array( 'ID' => $h_money, 'post_name' => 'renamed-by-hand' ) );
$r = Engine::rollback();
evft_ok( 'rollback keeps a slug the user changed, and says so', 'renamed-by-hand' === $slug( $h_money ) && 'evfm-conflict' === $slug( $fx['own_conflict'] ) && in_array( $h_money, wp_list_pluck( $r['report']['slugs_kept'], 'id' ), true ), wp_json_encode( $r['report'] ) );
evft_ok( 'The Events Calendar\'s data unchanged', evfm_tec_checksum() === $before, wp_json_encode( array_keys( array_diff_assoc( evfm_tec_parts(), array() ) ) ) );

// Put everything back.
foreach ( array_merge( $made, array( $h_money, $h_money2, $h_misc, $h_priv ) ) as $id ) {
	wp_delete_post( $id, true );
}
wp_delete_term( $c_talks, Ids::eventful( 'CATEGORY' ) );
wp_delete_term( $c_music, Ids::eventful( 'CATEGORY' ) );
if ( ! is_wp_error( $tag ) ) {
	wp_delete_term( (int) $tag['term_id'], 'post_tag' );
}
// A term row shared with another taxonomy (pre-4.2 data) is never renamed:
// that would rename the other taxonomy's term too (security review).
global $wpdb;
$sh = wp_insert_term( 'Shared', Ids::eventful( 'CATEGORY' ), array( 'slug' => 'evfm-shared' ) );
$wpdb->insert( $wpdb->term_taxonomy, array( 'term_id' => (int) $sh['term_id'], 'taxonomy' => 'evfm_other_tax', 'description' => '', 'parent' => 0, 'count' => 0 ) );
$other_tt = (int) $wpdb->insert_id;
clean_term_cache( (int) $sh['term_id'] );
\ThemeAtelier\EventfulCore\Standalone\Migration\Copier::$report = Engine::empty_report();
Slugs::claim_category( 999999, 'evfm-shared', 0, 'test' );
$rep = \ThemeAtelier\EventfulCore\Standalone\Migration\Copier::$report['slug_conflicts'];
evft_ok( 'shared term: slug not changed, recorded as kept', 'evfm-shared' === $wpdb->get_var( $wpdb->prepare( "SELECT slug FROM {$wpdb->terms} WHERE term_id = %d", (int) $sh['term_id'] ) ) && 'kept_shared_term' === $rep[0]['action'] && ! Map::get( 'category_moved', (int) $sh['term_id'] ), wp_json_encode( $rep ) );
$wpdb->delete( $wpdb->term_taxonomy, array( 'term_taxonomy_id' => $other_tt ) );
wp_delete_term( (int) $sh['term_id'], Ids::eventful( 'CATEGORY' ) );

evfm_reset();
evft_done( 'slug conflicts (' . getenv( 'EVF_FIXTURE' ) . ')' );
