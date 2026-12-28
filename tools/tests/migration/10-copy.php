<?php
/**
 * D-38: a full migration copies every field, meta value, relationship, term
 * and comment; verifies; switches; and leaves The Events Calendar's data
 * byte-for-byte unchanged. Field-by-field comparison of every copy.
 */
require __DIR__ . '/_lib.php';

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Migration\Copier;
use ThemeAtelier\EventfulCore\Standalone\Migration\Engine;
use ThemeAtelier\EventfulCore\Standalone\Migration\Map;
use ThemeAtelier\EventfulCore\Standalone\Migration\Preflight;

global $wpdb;
evfm_reset();
$fx     = evfm_fx();
$before = evfm_tec_checksum();

$pre = Preflight::run();
evft_ok( 'preflight: nothing blocks', ! $pre['blockers'], wp_json_encode( $pre['blockers'] ) );
evft_ok( 'preflight: counts (trash not counted)', 10 === $pre['counts']['event']['copy'] && 1 === $pre['counts']['event']['skip'], wp_json_encode( $pre['counts'] ) );
evft_ok( 'start refused without the backup confirmation', is_wp_error( Engine::start( array() ) ) );

$s = evfm_migrate();
evft_ok( 'migration finished and switched', ! is_wp_error( $s ) && 'done' === $s['status'] && Mode::STANDALONE === Mode::provider(), is_wp_error( $s ) ? $s->get_error_message() : $s['status'] );
evft_ok( 'verification passed', ! empty( $s['verify']['ok'] ), wp_json_encode( array_values( array_filter( (array) $s['verify']['checks'], static function ( $c ) {
	return false === $c['ok'];
} ) ) ) );
evft_ok( 'The Events Calendar data unchanged', evfm_tec_checksum() === $before );
evft_ok( 'lock released', false === get_option( Engine::LOCK, false ) );

// Counts.
$mc = Map::counts();
evft_ok( 'mapped: 10 events, 2 venues, 3 organizers, 7 categories, 3 comments', 10 === $mc['event']['done'] && 2 === $mc['venue']['done'] && 3 === $mc['organizer']['done'] && 7 === $mc['category']['done'] && 3 === $mc['comment']['done'], wp_json_encode( $mc ) );
evft_ok( 'trashed event and venue not copied', ! Map::get( 'event', $fx['events']['trash'] ) && ! Map::get( 'venue', $fx['venues']['gone'] ) );

// Posts, field by field.
$fields = array( 'post_title', 'post_content', 'post_excerpt', 'post_content_filtered', 'post_name', 'post_status', 'post_author', 'post_date', 'post_date_gmt', 'post_modified', 'post_modified_gmt', 'post_password', 'menu_order', 'comment_status', 'ping_status' );
$all    = array( 'event' => $fx['events'], 'venue' => $fx['venues'], 'organizer' => $fx['orgs'] );
$bad    = array();
foreach ( $all as $kind => $ids ) {
	$types = Copier::post_kinds()[ $kind ];
	foreach ( $ids as $key => $old ) {
		if ( in_array( $key, array( 'trash', 'gone' ), true ) ) {
			continue;
		}
		$new = Map::new_id( $kind, $old );
		$src = get_post( $old );
		$cp  = get_post( $new );
		if ( ! $cp || $types[1] !== $cp->post_type ) {
			$bad[] = "{$kind}:{$key} missing";
			continue;
		}
		foreach ( $fields as $f ) {
			$want = $src->$f;
			if ( (string) $want !== (string) $cp->$f ) {
				$bad[] = "{$kind}:{$key}.{$f}";
			}
		}
		if ( (int) get_post_meta( $new, Copier::MARKER, true ) !== $old ) {
			$bad[] = "{$kind}:{$key} marker";
		}
		// Every mapped meta key: same raw values under the Eventful key.
		foreach ( Copier::meta_map( $kind ) as $tec_key => $ev_key ) {
			$a = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id", $old, $tec_key ) );
			$b = $wpdb->get_col( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s ORDER BY meta_id", $new, $ev_key ) );
			if ( Ids::tec( 'META_VENUE_ID' ) === $tec_key || Ids::tec( 'META_ORGANIZER_ID' ) === $tec_key ) {
				$rel = Ids::tec( 'META_VENUE_ID' ) === $tec_key ? 'venue' : 'organizer';
				$a   = array_values( array_filter( array_map( static function ( $v ) use ( $rel ) {
					return (string) Map::new_id( $rel, (int) $v );
				}, $a ) ) );
			}
			if ( $a !== $b ) {
				$bad[] = "{$kind}:{$key} {$ev_key} [" . implode( ',', $a ) . '] vs [' . implode( ',', $b ) . ']';
			}
			if ( '' !== (string) get_post_meta( $new, $tec_key, true ) ) {
				$bad[] = "{$kind}:{$key} kept TEC key {$tec_key}";
			}
		}
	}
}
evft_ok( 'every field and every mapped meta value copied', ! $bad, implode( '; ', array_slice( $bad, 0, 12 ) ) );

$e1 = Map::new_id( 'event', $fx['events']['full'] );
evft_ok( 'dates: local, UTC, duration, time zone', get_post_meta( $e1, Ids::eventful( 'META_START' ), true ) === get_post_meta( $fx['events']['full'], Ids::tec( 'META_START' ), true ) && '' !== get_post_meta( $e1, Ids::eventful( 'META_START_UTC' ), true ) && get_post_meta( $e1, Ids::eventful( 'META_TIMEZONE' ), true ) === 'America/Chicago' && '' !== get_post_meta( $e1, Ids::eventful( 'META_DURATION' ), true ) );
evft_ok( 'venue re-pointed to the copy', (int) get_post_meta( $e1, Ids::eventful( 'META_VENUE_ID' ), true ) === Map::new_id( 'venue', $fx['venues']['hall'] ) );
$orgs = array_map( 'intval', get_post_meta( $e1, Ids::eventful( 'META_ORGANIZER_ID' ) ) );
evft_ok( 'multiple organizers re-pointed, in order', array( Map::new_id( 'organizer', $fx['orgs']['a'] ), Map::new_id( 'organizer', $fx['orgs']['b'] ) ) === $orgs, wp_json_encode( $orgs ) );
$e2 = Map::new_id( 'event', $fx['events']['allday'] );
evft_ok( 'link to a draft organizer kept (drafts are copied)', (int) get_post_meta( $e2, Ids::eventful( 'META_ORGANIZER_ID' ), true ) === Map::new_id( 'organizer', $fx['orgs']['draft'] ) );
$e8 = Map::new_id( 'event', $fx['events']['orphan'] );
evft_ok( 'link to a trashed venue dropped and reported', '' === get_post_meta( $e8, Ids::eventful( 'META_VENUE_ID' ), true ) && ! empty( $s['report']['orphan_links']['venue'] ) );
evft_ok( 'featured image: same attachment', (int) get_post_thumbnail_id( $e1 ) === $fx['thumb'] && (int) get_post_thumbnail_id( Map::new_id( 'venue', $fx['venues']['hall'] ) ) === $fx['thumb'] );
evft_ok( 'custom, SEO, serialized and multi-value meta copied as is', 'custom value' === get_post_meta( $e1, 'my_custom_field', true ) && 'SEO title' === get_post_meta( $e1, '_yoast_wpseo_title', true ) && array( 'one', 'two' ) === get_post_meta( $e1, 'multi' ) && array( 'a' => 1, 'b' => array( 'c' ) ) === get_post_meta( $e1, 'serialized', true ) && 'evfm-older-slug' === get_post_meta( $e1, '_wp_old_slug', true ) && 'v-custom' === get_post_meta( Map::new_id( 'venue', $fx['venues']['hall'] ), 'venue_custom', true ) );
evft_ok( 'unknown protected meta not copied, listed in the report', '' === get_post_meta( $e1, '_some_plugin_private', true ) && isset( $s['report']['unmapped_meta']['_some_plugin_private'] ) );
evft_ok( 'other taxonomy listed in the report', isset( $s['report']['unmapped_taxonomies']['evfm_extra'] ) );
$e11 = Map::new_id( 'event', $fx['events']['money'] );
evft_ok( 'cost, currency, URL, hide, status, virtual mapped', '10-20' === get_post_meta( $e11, Ids::eventful( 'META_COST' ), true ) && '€' === get_post_meta( $e11, Ids::eventful( 'META_CURRENCY_SYMBOL' ), true ) && 'suffix' === get_post_meta( $e11, Ids::eventful( 'META_CURRENCY_POSITION' ), true ) && 'canceled' === get_post_meta( $e11, Ids::eventful( 'META_STATUS' ), true ) && 'Rain' === get_post_meta( $e11, Ids::eventful( 'META_STATUS_REASON' ), true ) && 'yes' === get_post_meta( $e11, Ids::eventful( 'META_IS_VIRTUAL' ), true ) && '' !== get_post_meta( $e11, Ids::eventful( 'META_HIDE_FROM_LISTS' ), true ) );
evft_ok( 'statuses kept: draft, pending, private, future', 'draft' === get_post_status( Map::new_id( 'event', $fx['events']['draft'] ) ) && 'pending' === get_post_status( Map::new_id( 'event', $fx['events']['pending'] ) ) && 'private' === get_post_status( Map::new_id( 'event', $fx['events']['private'] ) ) && 'future' === get_post_status( Map::new_id( 'event', $fx['events']['future'] ) ) );
evft_ok( 'scheduled copy will publish on time', (bool) wp_next_scheduled( 'publish_future_post', array( Map::new_id( 'event', $fx['events']['future'] ) ) ) );
$conf = get_post( Map::new_id( 'event', $fx['events']['conflict'] ) );
evft_ok( 'slug used by an own event (D-43): the copy keeps the address, the own event moves (recorded)', 'evfm-conflict' === $conf->post_name && 'evfm-conflict-2' === get_post( $fx['own_conflict'] )->post_name && 'evfm-conflict-2' === Map::get( 'event_moved', $fx['own_conflict'] )['new_slug'] && 'evfm-conflict' === Map::get( 'event_moved', $fx['own_conflict'] )['old_slug'] );

// Terms.
$tbad = array();
foreach ( $fx['cats'] as $key => $old ) {
	$new = Map::new_id( 'category', $old );
	$a   = get_term( $old, Ids::tec( 'CATEGORY' ) );
	$b   = get_term( $new, Ids::eventful( 'CATEGORY' ) );
	if ( ! $b || is_wp_error( $b ) ) {
		$tbad[] = "{$key} missing";
		continue;
	}
	foreach ( array( 'name', 'slug', 'description' ) as $f ) {
		if ( $a->$f !== $b->$f ) {
			$tbad[] = "{$key}.{$f}";
		}
	}
	if ( (int) $b->parent !== ( $a->parent ? Map::new_id( 'category', $a->parent ) : 0 ) ) {
		$tbad[] = "{$key}.parent";
	}
}
evft_ok( 'categories: name, slug, description, parent/child order', ! $tbad, implode( ', ', $tbad ) );
$music = Map::new_id( 'category', $fx['cats']['music'] );
evft_ok( 'category term meta copied', 'red' === get_term_meta( $music, 'color', true ) && array( 'name' => 'note', 'size' => 2 ) === get_term_meta( $music, 'icon', true ) );
evft_ok( 'empty category copied', (bool) Map::new_id( 'category', $fx['cats']['empty'] ) );
$cats = wp_get_object_terms( $e1, Ids::eventful( 'CATEGORY' ), array( 'fields' => 'ids' ) );
sort( $cats );
$want = array( Map::new_id( 'category', $fx['cats']['bebop'] ), Map::new_id( 'category', $fx['cats']['talks'] ) );
sort( $want );
evft_ok( 'event categories re-pointed', $want === array_map( 'intval', $cats ) );
$tags = wp_get_object_terms( $e1, Ids::eventful( 'TAG' ), array( 'fields' => 'ids' ) );
sort( $tags );
evft_ok( 'tags: the same tag terms', array( $fx['tags']['live'], $fx['tags']['free'] ) == $tags || array( $fx['tags']['free'], $fx['tags']['live'] ) == $tags ); // phpcs:ignore Universal.Operators.StrictComparisons

// Comments.
$cs = get_comments( array( 'post_id' => $e1, 'status' => 'all', 'orderby' => 'comment_ID', 'order' => 'ASC' ) );
evft_ok( 'comments: approved and pending copied, spam not', 3 === count( $cs ) );
$top   = Map::new_id( 'comment', $fx['comments']['top'] );
$reply = get_comment( Map::new_id( 'comment', $fx['comments']['reply'] ) );
$src   = get_comment( $fx['comments']['top'] );
$cpy   = get_comment( $top );
evft_ok( 'comment fields, meta and reply parent', $cpy && $src->comment_content === $cpy->comment_content && $src->comment_date_gmt === $cpy->comment_date_gmt && $src->comment_author_email === $cpy->comment_author_email && '5' === get_comment_meta( $top, 'rating', true ) && $reply && (int) $reply->comment_parent === $top );
evft_ok( 'comment count updated', 2 === (int) get_post( $e1 )->comment_count );

// Settings and capabilities.
evft_ok( 'capabilities granted', current_user_can( 'edit_' . Ids::eventful( 'EVENT' ) ) && current_user_can( 'edit_post', $e1 ) );

evft_done( 'copy (' . getenv( 'EVF_FIXTURE' ) . ')' );
