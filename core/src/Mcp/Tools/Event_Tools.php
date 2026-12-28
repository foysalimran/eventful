<?php
/**
 * MCP tools: list-events and get-event (read only).
 *
 * Reads events with WP_Query and the active calendar's names (Ids), so the
 * same code serves The Events Calendar's events in TEC mode and Eventful's
 * own in Standalone mode. Both store dates the same way (Approach B): local
 * start/end, UTC start/end and the time zone name.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Mcp\Tools;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mcp\Helper;
use ThemeAtelier\EventfulCore\Mcp\Series;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Event_Tools {

	/**
	 * Statuses a caller may ask for. `any` = every status except trash.
	 */
	const STATUSES = array( 'publish', 'future', 'draft', 'pending', 'private', 'any' );

	/**
	 * Longest description get-event returns as text, in characters.
	 */
	const DESCRIPTION_LIMIT = 4000;

	/**
	 * list-events.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function list_events( $input ) {
		if ( ! Helper::calendar_ready() ) {
			return Helper::unavailable();
		}
		$in = Helper::input( $input );
		list( $page, $per_page ) = Helper::paging( $in );

		$args = self::query_args( $in );
		if ( is_wp_error( $args ) ) {
			return $args;
		}
		$args['posts_per_page'] = $per_page;
		$args['paged']          = $page;

		$query = new \WP_Query( $args );
		$items = array();
		foreach ( $query->posts as $post ) {
			$items[] = self::row( $post );
		}

		return array_merge(
			array( 'items' => $items ),
			Helper::page_info( $query->found_posts, $page, $per_page )
		);
	}

	/**
	 * get-event.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_event( $input ) {
		if ( ! Helper::calendar_ready() ) {
			return Helper::unavailable();
		}
		$in   = Helper::input( $input );
		$id   = isset( $in['event_id'] ) ? (int) $in['event_id'] : 0;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || Helper::name( 'event' ) !== $post->post_type || 'trash' === $post->post_status ) {
			return Helper::error( 'not_found', 'No event has this id. Use list-events to find one.', array( 'event_id' => $id ), array( 'event_id' ) );
		}
		if ( 'publish' !== $post->post_status && ! current_user_can( 'edit_post', $post->ID ) ) {
			return Helper::error( 'forbidden', 'You cannot see this event: it is not published and you cannot edit it.', array( 'event_id' => $id ) );
		}
		$html = ! empty( $in['include_html'] );
		return array( 'event' => self::full( $post, $html ) );
	}

	/**
	 * WP_Query arguments for list-events.
	 *
	 * @param array $in Input.
	 * @return array|\WP_Error
	 */
	public static function query_args( array $in ) {
		$meta = array();
		$tax  = array();

		// Status.
		$status = isset( $in['status'] ) ? sanitize_key( (string) $in['status'] ) : 'publish';
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return Helper::error( 'invalid_param', 'Unknown status.', array( 'allowed' => self::STATUSES ), array( 'status' ) );
		}
		$statuses = 'any' === $status ? array( 'publish', 'future', 'draft', 'pending', 'private' ) : array( $status );

		$args = array(
			'post_type'        => Helper::name( 'event' ),
			'post_status'      => $statuses,
			'perm'             => 'readable',
			'suppress_filters' => false,
			// Already shaped: skip Eventful's front-end query defaults.
			'eventful_suppress_query_filters' => true,
		);
		if ( array( 'publish' ) !== $statuses && ! Helper::can( 'event', 'edit_others_posts' ) ) {
			$args['author'] = get_current_user_id();
			Helper::warn( 'You can only see your own events in statuses other than publish, so only your events are listed.' );
		}

		// Dates.
		$from = Helper::day( $in, 'from' );
		$to   = Helper::day( $in, 'to' );
		foreach ( array( $from, $to ) as $d ) {
			if ( is_wp_error( $d ) ) {
				return $d;
			}
		}
		if ( '' !== $from && '' !== $to && $from > $to ) {
			return Helper::error( 'invalid_param', 'from is after to.', array( 'from' => $from, 'to' => $to ), array( 'from', 'to' ) );
		}
		$when = isset( $in['when'] ) ? sanitize_key( (string) $in['when'] ) : ( '' !== $from || '' !== $to ? 'all' : 'upcoming' );
		if ( ! in_array( $when, array( 'upcoming', 'past', 'all' ), true ) ) {
			return Helper::error( 'invalid_param', 'when must be upcoming, past or all.', array( 'allowed' => array( 'upcoming', 'past', 'all' ) ), array( 'when' ) );
		}
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( 'upcoming' === $when ) {
			$meta[] = array( 'key' => Ids::get( 'META_END_UTC' ), 'value' => $now, 'compare' => '>=', 'type' => 'DATETIME' );
		} elseif ( 'past' === $when ) {
			$meta[] = array( 'key' => Ids::get( 'META_END_UTC' ), 'value' => $now, 'compare' => '<', 'type' => 'DATETIME' );
		}
		// Events on any day of the range (site-local dates, as the calendar shows them).
		if ( '' !== $from ) {
			$meta[] = array( 'key' => Ids::get( 'META_END' ), 'value' => $from . ' 00:00:00', 'compare' => '>=', 'type' => 'DATETIME' );
		}
		if ( '' !== $to ) {
			$meta[] = array( 'key' => Ids::get( 'META_START' ), 'value' => $to . ' 23:59:59', 'compare' => '<=', 'type' => 'DATETIME' );
		}

		// Linked records and terms.
		if ( isset( $in['venue'] ) && '' !== $in['venue'] ) {
			$venue = Helper::linked_id( 'venue', $in['venue'], 'venue' );
			if ( is_wp_error( $venue ) ) {
				return $venue;
			}
			$meta[] = array( 'key' => Ids::get( 'META_VENUE_ID' ), 'value' => (string) $venue );
		}
		if ( isset( $in['organizer'] ) && '' !== $in['organizer'] ) {
			$org = Helper::linked_id( 'organizer', $in['organizer'], 'organizer' );
			if ( is_wp_error( $org ) ) {
				return $org;
			}
			$meta[] = array( 'key' => Ids::get( 'META_ORGANIZER_ID' ), 'value' => (string) $org );
		}
		foreach ( array( 'category' => 'category', 'tag' => 'tag' ) as $key => $what ) {
			if ( ! isset( $in[ $key ] ) || '' === $in[ $key ] ) {
				continue;
			}
			$term = Helper::term_id( $what, $in[ $key ], $key );
			if ( is_wp_error( $term ) ) {
				return $term;
			}
			$tax[] = array( 'taxonomy' => Helper::name( $what ), 'field' => 'term_id', 'terms' => $term );
		}
		if ( ! empty( $in['featured'] ) ) {
			$meta[] = array( 'key' => Ids::get( 'META_FEATURED' ), 'value' => '1' );
		}
		if ( isset( $in['search'] ) && '' !== trim( (string) $in['search'] ) ) {
			$args['s'] = sanitize_text_field( (string) $in['search'] );
		}

		// Order: by start date; past events newest first unless asked otherwise.
		$order = isset( $in['order'] ) ? strtoupper( (string) $in['order'] ) : ( 'past' === $when ? 'DESC' : 'ASC' );
		if ( ! in_array( $order, array( 'ASC', 'DESC' ), true ) ) {
			return Helper::error( 'invalid_param', 'order must be asc or desc.', array( 'allowed' => array( 'asc', 'desc' ) ), array( 'order' ) );
		}
		$meta['start']   = array( 'key' => Ids::get( 'META_START' ), 'compare' => 'EXISTS', 'type' => 'DATETIME' );
		$args['orderby'] = array( 'start' => $order, 'ID' => 'ASC' );

		$args['meta_query'] = array_merge( array( 'relation' => 'AND' ), $meta ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- events live in post meta.
		if ( $tax ) {
			$args['tax_query'] = $tax; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- filter.
		}
		return $args;
	}

	/**
	 * One event in a list.
	 *
	 * @param \WP_Post $post Event.
	 * @return array
	 */
	public static function row( \WP_Post $post ) {
		$m     = self::meta_reader( $post->ID );
		$tz    = $m( 'META_TIMEZONE' );
		$venue = (int) $m( 'META_VENUE_ID' );
		$event_status = $m( 'META_STATUS' );
		return array(
			'id'                   => (int) $post->ID,
			'title'                => Helper::title( $post ),
			'status'               => $post->post_status,
			'start'                => $m( 'META_START' ),
			'end'                  => $m( 'META_END' ),
			'start_iso'            => Helper::iso( $m( 'META_START' ), $tz ),
			'end_iso'              => Helper::iso( $m( 'META_END' ), $tz ),
			'all_day'              => Helper::truthy( $m( 'META_ALL_DAY' ) ),
			'timezone'             => '' !== $tz ? $tz : wp_timezone_string(),
			'venue'                => $venue ? array( 'id' => $venue, 'title' => Helper::title( $venue ) ) : null,
			'organizers'           => array_map(
				static function ( $id ) {
					return array( 'id' => $id, 'title' => Helper::title( $id ) );
				},
				self::organizer_ids( $post->ID )
			),
			'categories'           => self::term_names( $post->ID, 'category' ),
			'tags'                 => self::term_names( $post->ID, 'tag' ),
			'cost'                 => $m( 'META_COST' ),
			'featured'             => '1' === $m( 'META_FEATURED' ),
			'hidden_from_listings' => Helper::truthy( $m( 'META_HIDE_FROM_LISTS' ) ),
			'event_status'         => '' !== $event_status ? $event_status : 'scheduled',
			'has_image'            => has_post_thumbnail( $post ),
			'url'                  => 'publish' === $post->post_status ? (string) get_permalink( $post ) : '',
		);
	}

	/**
	 * One event with everything an agent may need.
	 *
	 * @param \WP_Post $post Event.
	 * @param bool     $html Also return the description as HTML.
	 * @return array
	 */
	public static function full( \WP_Post $post, $html = false ) {
		$m    = self::meta_reader( $post->ID );
		$data = self::row( $post );

		$venue_id = $data['venue'] ? (int) $data['venue']['id'] : 0;
		$data['venue'] = $venue_id ? self::venue( $venue_id ) : null;
		$data['organizers'] = array_map( array( __CLASS__, 'organizer' ), self::organizer_ids( $post->ID ) );
		$data['categories'] = self::terms( $post->ID, 'category' );
		$data['tags']       = self::terms( $post->ID, 'tag' );

		$data['description'] = Helper::text( $post->post_content, self::DESCRIPTION_LIMIT );
		if ( $html ) {
			$data['description_html'] = (string) $post->post_content;
		}
		$data['excerpt']         = Helper::text( $post->post_excerpt );
		$data['website']         = $m( 'META_URL' );
		$data['currency_symbol'] = $m( 'META_CURRENCY_SYMBOL' );
		$data['image']           = has_post_thumbnail( $post ) ? (string) get_the_post_thumbnail_url( $post, 'full' ) : null;
		$data['image_id']        = (int) get_post_thumbnail_id( $post );
		// The meeting link of a virtual event is often private: only say whether it is virtual.
		$data['is_virtual']      = Helper::truthy( $m( 'META_IS_VIRTUAL' ) );
		$series = Series::info( $post->ID );
		if ( $series ) {
			// A change then needs recurrence_scope (upsert-event).
			$data['recurrence'] = $series;
		}
		$data['author']          = (string) get_the_author_meta( 'display_name', (int) $post->post_author );
		$data['created']         = mysql_to_rfc3339( $post->post_date );
		$data['modified']        = mysql_to_rfc3339( $post->post_modified );
		$data['edit_url']        = (string) get_edit_post_link( $post->ID, 'raw' );
		if ( 'publish' !== $post->post_status ) {
			$data['preview_url'] = (string) get_preview_post_link( $post );
		}

		/**
		 * Filter one event as the MCP get-event tool returns it.
		 *
		 * @param array    $data Event.
		 * @param \WP_Post $post Event post.
		 */
		return (array) apply_filters( 'eventful_mcp_event', $data, $post );
	}

	/**
	 * A venue with its address.
	 *
	 * @param int $id Venue id.
	 * @return array
	 */
	public static function venue( $id ) {
		$m = self::meta_reader( $id );
		return array(
			'id'             => (int) $id,
			'title'          => Helper::title( $id ),
			'status'         => (string) get_post_status( $id ),
			'address'        => $m( 'VENUE_ADDRESS' ),
			'city'           => $m( 'VENUE_CITY' ),
			'state_province' => $m( 'VENUE_STATE_PROVINCE' ),
			'zip'            => $m( 'VENUE_ZIP' ),
			'country'        => $m( 'VENUE_COUNTRY' ),
			'phone'          => $m( 'VENUE_PHONE' ),
			'website'        => $m( 'VENUE_URL' ),
		);
	}

	/**
	 * An organizer with their public contact details.
	 *
	 * @param int $id Organizer id.
	 * @return array
	 */
	public static function organizer( $id ) {
		$m = self::meta_reader( $id );
		return array(
			'id'      => (int) $id,
			'title'   => Helper::title( $id ),
			'status'  => (string) get_post_status( $id ),
			'email'   => $m( 'ORGANIZER_EMAIL' ),
			'phone'   => $m( 'ORGANIZER_PHONE' ),
			'website' => $m( 'ORGANIZER_WEBSITE' ),
		);
	}

	/**
	 * Organizer ids of an event (stored as several meta rows).
	 *
	 * @param int $id Event id.
	 * @return int[]
	 */
	public static function organizer_ids( $id ) {
		return array_values( array_unique( array_filter( array_map( 'absint', (array) get_post_meta( $id, Ids::get( 'META_ORGANIZER_ID' ) ) ) ) ) );
	}

	/**
	 * Term names of an event.
	 *
	 * @param int    $id   Event id.
	 * @param string $what category|tag.
	 * @return string[]
	 */
	private static function term_names( $id, $what ) {
		$names = wp_get_object_terms( $id, Helper::name( $what ), array( 'fields' => 'names' ) );
		return is_wp_error( $names ) ? array() : array_map(
			static function ( $n ) {
				return html_entity_decode( $n, ENT_QUOTES, 'UTF-8' );
			},
			$names
		);
	}

	/**
	 * Terms of an event with ids and slugs.
	 *
	 * @param int    $id   Event id.
	 * @param string $what category|tag.
	 * @return array
	 */
	private static function terms( $id, $what ) {
		$terms = wp_get_object_terms( $id, Helper::name( $what ) );
		if ( is_wp_error( $terms ) ) {
			return array();
		}
		return array_map(
			static function ( $t ) {
				return array( 'id' => (int) $t->term_id, 'name' => html_entity_decode( $t->name, ENT_QUOTES, 'UTF-8' ), 'slug' => $t->slug );
			},
			$terms
		);
	}

	/**
	 * Reads one post's meta by Ids name, as a string.
	 *
	 * @param int $id Post id.
	 * @return callable
	 */
	private static function meta_reader( $id ) {
		return static function ( $name ) use ( $id ) {
			try {
				$key = Ids::get( $name );
			} catch ( \InvalidArgumentException $e ) {
				return ''; // A name the active calendar does not have.
			}
			return (string) get_post_meta( $id, $key, true );
		};
	}
}
