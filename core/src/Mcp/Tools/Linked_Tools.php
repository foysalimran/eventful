<?php
/**
 * MCP tools: list-venues, list-organizers and list-event-terms (read only).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Mcp\Tools;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mcp\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Linked_Tools {

	/**
	 * Post statuses a venue or organizer list may ask for.
	 */
	const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'any' );

	/**
	 * list-venues.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function list_venues( $input ) {
		return self::linked_list( 'venue', $input );
	}

	/**
	 * list-organizers.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function list_organizers( $input ) {
		return self::linked_list( 'organizer', $input );
	}

	/**
	 * list-event-terms.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function list_terms( $input ) {
		if ( ! Helper::calendar_ready() ) {
			return Helper::unavailable();
		}
		$in   = Helper::input( $input );
		$what = isset( $in['taxonomy'] ) ? sanitize_key( (string) $in['taxonomy'] ) : 'category';
		if ( ! in_array( $what, array( 'category', 'tag' ), true ) ) {
			return Helper::error( 'invalid_param', 'taxonomy must be category or tag.', array( 'allowed' => array( 'category', 'tag' ) ), array( 'taxonomy' ) );
		}
		list( $page, $per_page ) = Helper::paging( $in, 50 );
		$tax  = Helper::name( $what );
		$args = array(
			'taxonomy'   => $tax,
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		);
		if ( isset( $in['search'] ) && '' !== trim( (string) $in['search'] ) ) {
			$args['search'] = sanitize_text_field( (string) $in['search'] );
		}
		$total = (int) wp_count_terms( $args );
		$terms = get_terms( array_merge( $args, array( 'number' => $per_page, 'offset' => ( $page - 1 ) * $per_page ) ) );
		if ( is_wp_error( $terms ) ) {
			return Helper::error( 'internal', $terms->get_error_message() );
		}
		$counts = self::term_event_counts( $tax, wp_list_pluck( $terms, 'term_id' ) );
		$items  = array();
		foreach ( $terms as $t ) {
			$link    = get_term_link( $t );
			$items[] = array(
				'id'          => (int) $t->term_id,
				'name'        => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ),
				'slug'        => $t->slug,
				'parent'      => (int) $t->parent,
				'description' => Helper::text( $t->description, 300 ),
				'event_count' => isset( $counts[ (int) $t->term_id ] ) ? $counts[ (int) $t->term_id ] : 0,
				'url'         => is_wp_error( $link ) ? '' : (string) $link,
			);
		}
		$result = array_merge(
			array(
				'taxonomy'     => $what,
				'hierarchical' => is_taxonomy_hierarchical( $tax ),
				'items'        => $items,
			),
			Helper::page_info( $total, $page, $per_page )
		);
		if ( 'tag' === $what ) {
			$result['note'] = 'Event tags are shared with blog posts. event_count counts published events only.';
		}
		return $result;
	}

	/**
	 * A page of venues or organizers.
	 *
	 * @param string $what  venue|organizer.
	 * @param mixed  $input Input.
	 * @return array|\WP_Error
	 */
	private static function linked_list( $what, $input ) {
		if ( ! Helper::calendar_ready() || ! post_type_exists( Helper::name( $what ) ) ) {
			return Helper::unavailable();
		}
		$in = Helper::input( $input );
		list( $page, $per_page ) = Helper::paging( $in, 50 );
		$status = isset( $in['status'] ) ? sanitize_key( (string) $in['status'] ) : 'any';
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return Helper::error( 'invalid_param', 'Unknown status.', array( 'allowed' => self::STATUSES ), array( 'status' ) );
		}
		$args = array(
			'post_type'      => Helper::name( $what ),
			'post_status'    => 'any' === $status ? array( 'publish', 'draft', 'pending', 'private', 'future' ) : array( $status ),
			'perm'           => 'readable',
			'orderby'        => 'title',
			'order'          => 'ASC',
			'posts_per_page' => $per_page,
			'paged'          => $page,
		);
		if ( isset( $in['search'] ) && '' !== trim( (string) $in['search'] ) ) {
			$args['s'] = sanitize_text_field( (string) $in['search'] );
		}
		$query  = new \WP_Query( $args );
		$counts = self::linked_event_counts( $what, wp_list_pluck( $query->posts, 'ID' ) );
		$items  = array();
		foreach ( $query->posts as $post ) {
			$row = 'venue' === $what ? Event_Tools::venue( $post->ID ) : Event_Tools::organizer( $post->ID );
			$row['event_count']    = isset( $counts['all'][ $post->ID ] ) ? $counts['all'][ $post->ID ] : 0;
			$row['upcoming_count'] = isset( $counts['upcoming'][ $post->ID ] ) ? $counts['upcoming'][ $post->ID ] : 0;
			$row['url']            = 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ? (string) get_permalink( $post ) : '';
			$items[]               = $row;
		}
		return array_merge(
			array( 'items' => $items ),
			Helper::page_info( $query->found_posts, $page, $per_page )
		);
	}

	/**
	 * Published events per venue or organizer, and how many of
	 * them are upcoming, in one query each.
	 *
	 * @param string $what venue|organizer.
	 * @param int[]  $ids  Venue or organizer ids.
	 * @return array{all: array<int,int>, upcoming: array<int,int>}
	 */
	private static function linked_event_counts( $what, array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		$out = array( 'all' => array(), 'upcoming' => array() );
		if ( ! $ids ) {
			return $out;
		}
		$key   = Ids::get( 'venue' === $what ? 'META_VENUE_ID' : 'META_ORGANIZER_ID' );
		$type  = Helper::name( 'event' );
		$in    = implode( ',', array_fill( 0, count( $ids ), '%s' ) );
		$vals  = array_map( 'strval', $ids );
		$base  = "FROM {$wpdb->postmeta} pm JOIN {$wpdb->posts} p ON p.ID = pm.post_id";
		$where = "pm.meta_key = %s AND pm.meta_value IN ({$in}) AND p.post_type = %s AND p.post_status = 'publish'";

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders are built above; read-only counts.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT pm.meta_value AS id, COUNT(DISTINCT p.ID) AS n {$base} WHERE {$where} GROUP BY pm.meta_value", array_merge( array( $key ), $vals, array( $type ) ) ) );
		foreach ( (array) $rows as $r ) {
			$out['all'][ (int) $r->id ] = (int) $r->n;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders are built above; read-only counts.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT pm.meta_value AS id, COUNT(DISTINCT p.ID) AS n {$base} JOIN {$wpdb->postmeta} e ON e.post_id = p.ID AND e.meta_key = %s AND e.meta_value >= %s WHERE {$where} GROUP BY pm.meta_value", array_merge( array( Ids::get( 'META_END_UTC' ), gmdate( 'Y-m-d H:i:s' ), $key ), $vals, array( $type ) ) ) );
		foreach ( (array) $rows as $r ) {
			$out['upcoming'][ (int) $r->id ] = (int) $r->n;
		}
		return $out;
	}

	/**
	 * Published events per term (tags are shared with posts, so the term's
	 * own count is not the event count).
	 *
	 * @param string $tax Taxonomy.
	 * @param int[]  $ids Term ids.
	 * @return array<int,int>
	 */
	private static function term_event_counts( $tax, array $ids ) {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$in = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- placeholders are built above; read-only counts.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT tt.term_id AS id, COUNT(DISTINCT p.ID) AS n FROM {$wpdb->term_relationships} tr JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id JOIN {$wpdb->posts} p ON p.ID = tr.object_id WHERE tt.taxonomy = %s AND tt.term_id IN ({$in}) AND p.post_type = %s AND p.post_status = 'publish' GROUP BY tt.term_id", array_merge( array( $tax ), $ids, array( Helper::name( 'event' ) ) ) ) );
		$out  = array();
		foreach ( (array) $rows as $r ) {
			$out[ (int) $r->id ] = (int) $r->n;
		}
		return $out;
	}
}
