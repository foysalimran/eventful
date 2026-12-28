<?php
/**
 * MCP write tools for events: upsert-event and bulk-update-events.
 *
 * Input is checked first, the same way for both calendar modes, into a list
 * of changes. A dry run stops there and returns them. A real run writes them
 * through the calendar's own code:
 * - Standalone: Records_Rest::create()/update(), the path of Eventful's event
 *   form, so Pro's hooks, the series sync and the caches run as in the admin;
 * - TEC: The Events Calendar's public ORM (tribe_events()), which works out
 *   the UTC dates, duration and linked posts the way TEC's own editor does.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Mcp\Tools;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mcp\Helper;
use ThemeAtelier\EventfulCore\Mcp\Series;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Rest\Records_Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Event_Write_Tools {

	/**
	 * Statuses a write may set. Not `future`: the tools take no publish date,
	 * and WordPress publishes a post without one at once.
	 */
	const STATUSES = array( 'draft', 'pending', 'publish', 'private' );

	/**
	 * Statuses that need the publish capability.
	 */
	const PUBLISHING = array( 'publish', 'private' );

	/**
	 * Most events one bulk-update-events call changes.
	 */
	const BULK_MAX = 100;

	/**
	 * Scopes bulk-update-events takes for dates of a recurring event. Not
	 * `upcoming`: with several dates of one series it would split it at each.
	 */
	const BULK_SCOPES = array( 'this', 'all' );

	/**
	 * The upsert-event input keys that change an event (all but event_id,
	 * recurrence_scope and dry_run).
	 */
	const FIELDS = array( 'title', 'description', 'excerpt', 'status', 'start', 'end', 'all_day', 'timezone', 'cost', 'currency_symbol', 'website', 'venue', 'organizers', 'categories', 'tags', 'featured', 'hide_from_listings', 'image_id' );

	/**
	 * upsert-event.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function upsert_event( $input ) {
		if ( ! Helper::calendar_ready() ) {
			return Helper::unavailable();
		}
		$in  = Helper::input( $input );
		$id  = isset( $in['event_id'] ) ? (int) $in['event_id'] : 0;
		$dry = ! empty( $in['dry_run'] );

		if ( $id ) {
			$post = get_post( $id );
			if ( ! $post || Helper::name( 'event' ) !== $post->post_type || 'trash' === $post->post_status ) {
				return Helper::error( 'not_found', 'No event has this id. Use list-events to find one; leave event_id out to create an event.', array( 'event_id' => $id ), array( 'event_id' ) );
			}
			if ( ! current_user_can( 'edit_post', $id ) ) {
				return Helper::error( 'forbidden', 'You cannot edit this event.', array( 'event_id' => $id ) );
			}
		} elseif ( ! Helper::can( 'event', 'edit_posts' ) ) {
			return Helper::error( 'forbidden', 'You cannot create events.' );
		}
		$scope = isset( $in['recurrence_scope'] ) ? sanitize_key( (string) $in['recurrence_scope'] ) : '';
		if ( '' !== $scope && ! in_array( $scope, Series::SCOPES, true ) ) {
			return Helper::error( 'invalid_param', 'Unknown recurrence_scope.', array( 'allowed' => Series::SCOPES ), array( 'recurrence_scope' ) );
		}
		$series = $id ? Series::info( $id ) : null;
		// The scope "this" alone takes a date out of its recurring event.
		if ( ! array_intersect( self::FIELDS, array_keys( $in ) ) && ! ( $series && 'this' === $scope ) ) {
			return Helper::error( 'invalid_param', 'Nothing to change: send at least one field.', array( 'allowed' => self::FIELDS ) );
		}

		$changes = self::changes( $in, $id );
		if ( is_wp_error( $changes ) ) {
			return $changes;
		}

		$covers = null;
		if ( $series ) {
			if ( '' === $scope ) {
				return Helper::error( 'recurrence_scope_needed', Series::ask( $series ), array_merge( $series, array( 'allowed' => Series::SCOPES ) ), array( 'recurrence_scope' ) );
			}
			if ( 'all' === $scope && ! $series['is_first'] && isset( $changes['start'] ) && substr( $changes['start'], 0, 10 ) !== substr( (string) get_post_meta( $id, Ids::get( 'META_START' ), true ), 0, 10 ) ) {
				return Helper::error( 'invalid_param', 'With recurrence_scope all, one date can change the time of every date, but not the day. Use this or upcoming, or change the first event.', $series, array( 'start', 'recurrence_scope' ) );
			}
			$covers = Series::describe( $id, $series, $scope );
		} elseif ( '' !== $scope ) {
			Helper::warn( 'recurrence_scope was ignored: this event is not a date of a recurring event.' );
		}

		if ( $dry ) {
			$plan = array(
				'dry_run' => true,
				'action'  => $id ? 'update' : 'create',
				'event_id' => $id ? $id : null,
				'changes' => self::describe( $changes ),
				'note'    => 'Nothing was saved. Call again without dry_run to save.',
			);
			if ( $covers ) {
				$plan['recurrence'] = $covers;
			}
			return $plan;
		}

		$saved = self::write( $id, $changes, $covers ? $scope : '' );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		$post = get_post( $saved );
		$done = array(
			'action'  => $id ? 'updated' : 'created',
			'event'   => Event_Tools::full( $post ),
			'changes' => self::describe( $changes ),
		);
		if ( $covers ) {
			// The series as it was before the edit, and what the edit covered.
			$done['recurrence'] = $covers;
		}
		return $done;
	}

	/**
	 * bulk-update-events.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function bulk_update_events( $input ) {
		if ( ! Helper::calendar_ready() ) {
			return Helper::unavailable();
		}
		$in  = Helper::input( $input );
		$ids = isset( $in['event_ids'] ) && is_array( $in['event_ids'] ) ? array_values( array_unique( array_map( 'intval', $in['event_ids'] ) ) ) : array();
		$dry = ! isset( $in['dry_run'] ) || ! empty( $in['dry_run'] );
		if ( ! $ids ) {
			return Helper::error( 'invalid_param', 'event_ids must list at least one event id.', array(), array( 'event_ids' ) );
		}
		if ( count( $ids ) > self::BULK_MAX ) {
			return Helper::error( 'invalid_param', sprintf( 'At most %d events per call.', self::BULK_MAX ), array( 'received' => count( $ids ) ), array( 'event_ids' ) );
		}

		$set = isset( $in['set'] ) && is_array( $in['set'] ) ? $in['set'] : array();
		$ops = array_intersect_key( $in, array_flip( array( 'add_categories', 'remove_categories', 'add_tags', 'remove_tags' ) ) );
		if ( ! $set && ! $ops ) {
			return Helper::error( 'invalid_param', 'Nothing to change: send set and/or add_categories, remove_categories, add_tags, remove_tags.' );
		}
		$allowed_set = array( 'status', 'venue', 'featured', 'hide_from_listings', 'cost' );
		$unknown     = array_diff( array_keys( $set ), $allowed_set );
		if ( $unknown ) {
			return Helper::error( 'invalid_param', 'set accepts only these keys.', array( 'unknown' => array_values( $unknown ), 'allowed' => $allowed_set ), array( 'set' ) );
		}

		$scope = isset( $in['recurrence_scope'] ) ? sanitize_key( (string) $in['recurrence_scope'] ) : '';
		if ( '' !== $scope && ! in_array( $scope, self::BULK_SCOPES, true ) ) {
			return Helper::error( 'invalid_param', 'recurrence_scope must be this or all here.', array( 'allowed' => self::BULK_SCOPES ), array( 'recurrence_scope' ) );
		}

		// The shared part of the change, checked once.
		$base = self::changes( $set, -1 );
		if ( is_wp_error( $base ) ) {
			return $base;
		}
		$term_ops = array();
		foreach ( array( 'add_categories' => 'category', 'remove_categories' => 'category', 'add_tags' => 'tag', 'remove_tags' => 'tag' ) as $key => $what ) {
			if ( ! isset( $in[ $key ] ) ) {
				continue;
			}
			$term_ids = self::term_ids( $what, $in[ $key ], $key );
			if ( is_wp_error( $term_ids ) ) {
				return $term_ids;
			}
			$term_ops[ $key ] = $term_ids;
		}

		$results = array();
		$counts  = array( 'changed' => 0, 'unchanged' => 0, 'skipped' => 0 );
		$reached = 0;
		$covered = array(); // First event id => the event that changes its whole series.
		foreach ( $ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || Helper::name( 'event' ) !== $post->post_type || 'trash' === $post->post_status ) {
				$results[] = array( 'id' => $id, 'result' => 'skipped', 'reason' => 'not an event, or in the trash' );
				$counts['skipped']++;
				continue;
			}
			if ( ! current_user_can( 'edit_post', $id ) ) {
				$results[] = array( 'id' => $id, 'title' => Helper::title( $post ), 'result' => 'skipped', 'reason' => 'you cannot edit it' );
				$counts['skipped']++;
				continue;
			}
			$series = Series::info( $id );
			if ( $series && '' === $scope ) {
				$results[] = array( 'id' => $id, 'title' => Helper::title( $post ), 'result' => 'skipped', 'reason' => Series::ask( $series, self::BULK_SCOPES ), 'recurrence' => $series );
				$counts['skipped']++;
				continue;
			}
			if ( $series && isset( $covered[ $series['first_event_id'] ] ) ) {
				$results[] = array( 'id' => $id, 'title' => Helper::title( $post ), 'result' => 'unchanged', 'reason' => sprintf( 'covered by event %d: a date of the same recurring event', $covered[ $series['first_event_id'] ] ) );
				$counts['unchanged']++;
				continue;
			}
			$changes = $base;
			foreach ( array( 'category' => 'categories', 'tag' => 'tags' ) as $what => $field ) {
				if ( ! isset( $term_ops[ "add_{$field}" ] ) && ! isset( $term_ops[ "remove_{$field}" ] ) ) {
					continue;
				}
				$now  = self::current_terms( $id, $what );
				$next = array_values( array_unique( array_merge( $now, isset( $term_ops[ "add_{$field}" ] ) ? $term_ops[ "add_{$field}" ] : array() ) ) );
				$next = array_values( array_diff( $next, isset( $term_ops[ "remove_{$field}" ] ) ? $term_ops[ "remove_{$field}" ] : array() ) );
				$changes[ $field ] = $next;
			}
			$diff = self::diff( $id, $changes );
			if ( ! $diff ) {
				$results[] = array( 'id' => $id, 'title' => Helper::title( $post ), 'result' => 'unchanged' );
				$counts['unchanged']++;
				continue;
			}
			$row = array( 'id' => $id, 'title' => Helper::title( $post ), 'result' => $dry ? 'would change' : 'changed', 'changes' => $diff );
			if ( $series ) {
				$row['recurrence'] = Series::describe( $id, $series, $scope );
			}
			if ( ! $dry ) {
				$saved = self::write( $id, array_intersect_key( $changes, $diff ), $series ? $scope : '' );
				if ( is_wp_error( $saved ) ) {
					$row['result'] = 'failed';
					$row['error']  = json_decode( $saved->get_error_message(), true );
					$counts['skipped']++;
					$results[] = $row;
					continue;
				}
			}
			$counts['changed']++;
			$reached += $series ? $row['recurrence']['dates_affected'] : 1;
			if ( $series && 'all' === $scope ) {
				$covered[ $series['first_event_id'] ] = $id;
			}
			$results[] = $row;
		}

		if ( $dry ) {
			// Nothing happened: say what would.
			$counts = array( 'would_change' => $counts['changed'], 'unchanged' => $counts['unchanged'], 'skipped' => $counts['skipped'] );
		}
		// With the other dates of recurring events.
		$counts['dates_affected'] = $reached;
		return array(
			'dry_run' => $dry,
			'counts'  => $counts,
			'events'  => $results,
			'note'    => $dry ? 'Nothing was saved (dry_run is on by default). Show the user this list; call again with dry_run false to save.' : '',
		);
	}

	// ─── Input → changes ───────────────────────────────────────────────────

	/**
	 * Check the input and turn it into changes (mode-independent).
	 *
	 * Keys: title, description, excerpt, status, start, end, all_day,
	 * timezone, cost, currency_symbol, website, venue_id, organizer_ids,
	 * categories (ids), tags (ids), featured, hide_from_listings, image_id.
	 *
	 * @param array $in Input.
	 * @param int   $id Event id; 0 = new; -1 = bulk (no event, no dates).
	 * @return array|\WP_Error
	 */
	private static function changes( array $in, $id ) {
		$out = array();

		if ( array_key_exists( 'title', $in ) ) {
			$title = trim( sanitize_text_field( (string) $in['title'] ) );
			if ( '' === $title ) {
				return Helper::error( 'invalid_param', 'title cannot be empty.', array(), array( 'title' ) );
			}
			$out['title'] = $title;
		} elseif ( 0 === $id ) {
			return Helper::error( 'invalid_param', 'A new event needs a title.', array(), array( 'title' ) );
		}
		if ( array_key_exists( 'description', $in ) ) {
			$out['description'] = wp_kses_post( (string) $in['description'] );
		}
		if ( array_key_exists( 'excerpt', $in ) ) {
			$out['excerpt'] = sanitize_textarea_field( (string) $in['excerpt'] );
		}

		if ( array_key_exists( 'status', $in ) ) {
			$status = sanitize_key( (string) $in['status'] );
			if ( ! in_array( $status, self::STATUSES, true ) ) {
				return Helper::error( 'invalid_param', 'Unknown status.', array( 'allowed' => self::STATUSES ), array( 'status' ) );
			}
			$out['status'] = $status;
		} elseif ( 0 === $id ) {
			$out['status'] = 'draft';
			Helper::warn( 'No status given: the event is saved as a draft. Send status "publish" to publish it.' );
		}
		if ( isset( $out['status'] ) && in_array( $out['status'], self::PUBLISHING, true ) && ! Helper::can( 'event', 'publish_posts' ) ) {
			return Helper::error( 'forbidden', 'You cannot publish events. Use status draft or pending; an editor can publish it.', array( 'allowed' => array( 'draft', 'pending' ) ), array( 'status' ) );
		}

		if ( -1 !== $id ) {
			$dates = self::dates( $in, $id );
			if ( is_wp_error( $dates ) ) {
				return $dates;
			}
			$out = array_merge( $out, $dates );
		}

		if ( array_key_exists( 'cost', $in ) ) {
			$out['cost'] = sanitize_text_field( (string) $in['cost'] );
		}
		if ( array_key_exists( 'currency_symbol', $in ) ) {
			$out['currency_symbol'] = sanitize_text_field( (string) $in['currency_symbol'] );
		}
		if ( array_key_exists( 'website', $in ) ) {
			$url = trim( (string) $in['website'] );
			if ( '' !== $url && ! wp_http_validate_url( $url ) && ! preg_match( '#^https?://#i', $url ) ) {
				return Helper::error( 'invalid_param', 'website must be a full address starting with http:// or https://.', array( 'received' => $url ), array( 'website' ) );
			}
			$out['website'] = esc_url_raw( $url );
		}

		if ( array_key_exists( 'venue', $in ) ) {
			if ( null === $in['venue'] || '' === $in['venue'] || 0 === $in['venue'] ) {
				$out['venue_id'] = 0;
			} else {
				$venue = Helper::linked_id( 'venue', $in['venue'], 'venue' );
				if ( is_wp_error( $venue ) ) {
					return $venue;
				}
				$out['venue_id'] = $venue;
			}
		}
		if ( array_key_exists( 'organizers', $in ) ) {
			$ids = array();
			foreach ( (array) $in['organizers'] as $ref ) {
				$org = Helper::linked_id( 'organizer', $ref, 'organizers' );
				if ( is_wp_error( $org ) ) {
					return $org;
				}
				$ids[] = $org;
			}
			$out['organizer_ids'] = array_values( array_unique( $ids ) );
		}
		foreach ( array( 'categories' => 'category', 'tags' => 'tag' ) as $key => $what ) {
			if ( array_key_exists( $key, $in ) ) {
				$term_ids = self::term_ids( $what, $in[ $key ], $key );
				if ( is_wp_error( $term_ids ) ) {
					return $term_ids;
				}
				$out[ $key ] = $term_ids;
			}
		}
		foreach ( array( 'featured', 'hide_from_listings' ) as $key ) {
			if ( array_key_exists( $key, $in ) ) {
				$out[ $key ] = (bool) $in[ $key ];
			}
		}
		if ( array_key_exists( 'image_id', $in ) ) {
			$image = (int) $in['image_id'];
			if ( $image && ! wp_attachment_is_image( $image ) ) {
				return Helper::error( 'invalid_param', 'image_id is not an image in the media library.', array( 'received' => $image ), array( 'image_id' ) );
			}
			$out['image_id'] = $image;
		}
		return $out;
	}

	/**
	 * Start, end, all-day and time zone, combined with the event's current
	 * values on an update. Changing only start keeps the event's length.
	 *
	 * @param array $in Input.
	 * @param int   $id Event id (0 = new).
	 * @return array|\WP_Error start, end (Y-m-d H:i:s), all_day, timezone; or none.
	 */
	private static function dates( array $in, $id ) {
		$keys = array( 'start', 'end', 'all_day', 'timezone' );
		if ( ! array_intersect( $keys, array_keys( $in ) ) ) {
			if ( 0 === $id ) {
				return Helper::error( 'invalid_param', 'A new event needs start (YYYY-MM-DD HH:MM in the event\'s time zone).', array(), array( 'start' ) );
			}
			return array();
		}

		$now = array();
		if ( $id > 0 ) {
			$now = array(
				'start'    => (string) get_post_meta( $id, Ids::get( 'META_START' ), true ),
				'end'      => (string) get_post_meta( $id, Ids::get( 'META_END' ), true ),
				'all_day'  => Helper::truthy( get_post_meta( $id, Ids::get( 'META_ALL_DAY' ), true ) ),
				'timezone' => (string) get_post_meta( $id, Ids::get( 'META_TIMEZONE' ), true ),
			);
		}

		$all_day = array_key_exists( 'all_day', $in ) ? (bool) $in['all_day'] : ( isset( $now['all_day'] ) ? $now['all_day'] : false );

		$timezone = isset( $now['timezone'] ) && '' !== $now['timezone'] ? $now['timezone'] : wp_timezone_string();
		if ( array_key_exists( 'timezone', $in ) ) {
			$timezone = trim( (string) $in['timezone'] );
			if ( '' === $timezone ) {
				$timezone = wp_timezone_string();
			} elseif ( ! self::valid_timezone( $timezone ) ) {
				return Helper::error( 'invalid_param', 'timezone must be a time zone name such as Europe/London or America/New_York, or UTC.', array( 'received' => $timezone ), array( 'timezone' ) );
			}
		}

		$start = isset( $now['start'] ) ? $now['start'] : '';
		$end   = isset( $now['end'] ) ? $now['end'] : '';
		$len   = ( '' !== $start && '' !== $end ) ? strtotime( $end ) - strtotime( $start ) : HOUR_IN_SECONDS;

		if ( array_key_exists( 'start', $in ) ) {
			$start = self::parse_moment( $in['start'], $all_day, 'start' );
			if ( is_wp_error( $start ) ) {
				return $start;
			}
		} elseif ( '' === $start ) {
			return Helper::error( 'invalid_param', 'start is needed (YYYY-MM-DD HH:MM).', array(), array( 'start' ) );
		}
		if ( array_key_exists( 'end', $in ) && null !== $in['end'] && '' !== $in['end'] ) {
			$end = self::parse_moment( $in['end'], $all_day, 'end' );
			if ( is_wp_error( $end ) ) {
				return $end;
			}
		} elseif ( array_key_exists( 'start', $in ) || '' === $end ) {
			// No end: a new event lasts an hour (all day: that day); a moved one keeps its length.
			$end = $all_day ? substr( $start, 0, 10 ) . ' 23:59:59' : gmdate( 'Y-m-d H:i:s', strtotime( $start ) + max( 0, $len ) );
		}

		if ( $all_day ) {
			$start = substr( $start, 0, 10 ) . ' 00:00:00';
			$end   = substr( $end, 0, 10 ) . ' 23:59:59';
		}
		if ( $end < $start ) {
			return Helper::error( 'invalid_param', 'The event cannot end before it starts.', array( 'start' => $start, 'end' => $end ), array( 'end' ) );
		}
		return array(
			'start'    => $start,
			'end'      => $end,
			'all_day'  => $all_day,
			'timezone' => $timezone,
		);
	}

	/**
	 * A date and time from input: YYYY-MM-DD HH:MM[:SS] (or with T). A date
	 * alone is accepted for all-day events.
	 *
	 * @param mixed  $value   Input.
	 * @param bool   $all_day All-day event.
	 * @param string $key     Parameter name.
	 * @return string|\WP_Error Y-m-d H:i:s.
	 */
	private static function parse_moment( $value, $all_day, $key ) {
		$value = trim( str_replace( 'T', ' ', (string) $value ) );
		if ( preg_match( '/^(\d{4}-\d{2}-\d{2})$/', $value, $m ) ) {
			if ( ! $all_day ) {
				return Helper::error( 'invalid_param', "{$key} needs a time (YYYY-MM-DD HH:MM), or set all_day true.", array( 'received' => $value ), array( $key ) );
			}
			$value = $m[1] . ' 00:00:00';
		} elseif ( preg_match( '/^(\d{4}-\d{2}-\d{2}) (\d{2}:\d{2})$/', $value, $m ) ) {
			$value = $m[1] . ' ' . $m[2] . ':00';
		}
		$date = \DateTime::createFromFormat( '!Y-m-d H:i:s', $value );
		if ( ! $date || $date->format( 'Y-m-d H:i:s' ) !== $value ) {
			return Helper::error( 'invalid_param', "{$key} must be YYYY-MM-DD HH:MM in the event's time zone (no offset).", array( 'received' => $value ), array( $key ) );
		}
		return $value;
	}

	/**
	 * Whether a time zone name is valid (a tz name or UTC±N as WordPress uses).
	 *
	 * @param string $name Name.
	 * @return bool
	 */
	private static function valid_timezone( $name ) {
		if ( 'UTC' === $name || in_array( $name, timezone_identifiers_list(), true ) ) {
			return true;
		}
		return (bool) preg_match( '/^(UTC)?[+-]\d{1,2}(:?\d{2})?$/', $name );
	}

	/**
	 * Term ids from ids, slugs or names.
	 *
	 * @param string $what category|tag.
	 * @param mixed  $refs Input list.
	 * @param string $key  Parameter name.
	 * @return int[]|\WP_Error
	 */
	private static function term_ids( $what, $refs, $key ) {
		$ids = array();
		foreach ( (array) $refs as $ref ) {
			$tid = Helper::term_id( $what, $ref, $key );
			if ( is_wp_error( $tid ) ) {
				return Helper::error( 'invalid_param', "No event {$what} matches \"{$ref}\". Create it first with upsert-event-term, or use list-event-terms.", array( 'received' => $ref ), array( $key ) );
			}
			$ids[] = $tid;
		}
		return array_values( array_unique( $ids ) );
	}

	/**
	 * Term ids an event has.
	 *
	 * @param int    $id   Event id.
	 * @param string $what category|tag.
	 * @return int[]
	 */
	private static function current_terms( $id, $what ) {
		$terms = wp_get_object_terms( $id, Helper::name( $what ), array( 'fields' => 'ids' ) );
		return is_wp_error( $terms ) ? array() : array_map( 'intval', $terms );
	}

	/**
	 * The changes that differ from what the event has now, as before → after.
	 *
	 * @param int   $id      Event id.
	 * @param array $changes Changes.
	 * @return array
	 */
	private static function diff( $id, array $changes ) {
		$post = get_post( $id );
		$now  = array(
			'status'             => $post->post_status,
			'venue_id'           => (int) get_post_meta( $id, Ids::get( 'META_VENUE_ID' ), true ),
			'featured'           => Helper::truthy( get_post_meta( $id, Ids::get( 'META_FEATURED' ), true ) ),
			'hide_from_listings' => Helper::truthy( get_post_meta( $id, Ids::get( 'META_HIDE_FROM_LISTS' ), true ) ),
			'cost'               => (string) get_post_meta( $id, Ids::get( 'META_COST' ), true ),
			'categories'         => self::current_terms( $id, 'category' ),
			'tags'               => self::current_terms( $id, 'tag' ),
		);
		$out = array();
		foreach ( $changes as $key => $after ) {
			if ( ! array_key_exists( $key, $now ) ) {
				$out[ $key ] = array( 'after' => $after );
				continue;
			}
			$before = $now[ $key ];
			if ( is_array( $before ) ) {
				sort( $before );
				$sorted = (array) $after;
				sort( $sorted );
				if ( $before === $sorted ) {
					continue;
				}
			} elseif ( $before === $after ) {
				continue;
			}
			$out[ $key ] = array( 'before' => self::readable( $key, $before ), 'after' => self::readable( $key, $after ) );
		}
		return $out;
	}

	/**
	 * Changes with names next to ids, for people.
	 *
	 * @param array $changes Changes.
	 * @return array
	 */
	private static function describe( array $changes ) {
		$out = array();
		foreach ( $changes as $key => $value ) {
			$out[ $key ] = self::readable( $key, $value );
		}
		if ( isset( $out['description'] ) ) {
			$out['description'] = Helper::text( $out['description'], 300 );
		}
		return $out;
	}

	/**
	 * One value with names for ids.
	 *
	 * @param string $key   Change key.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	private static function readable( $key, $value ) {
		switch ( $key ) {
			case 'venue_id':
				return $value ? array( 'id' => (int) $value, 'title' => Helper::title( $value ) ) : null;
			case 'organizer_ids':
				return array_map(
					static function ( $o ) {
						return array( 'id' => (int) $o, 'title' => Helper::title( $o ) );
					},
					(array) $value
				);
			case 'categories':
			case 'tags':
				$tax = Helper::name( 'categories' === $key ? 'category' : 'tag' );
				return array_map(
					static function ( $t ) use ( $tax ) {
						$term = get_term( (int) $t, $tax );
						return array( 'id' => (int) $t, 'name' => $term instanceof \WP_Term ? $term->name : '' );
					},
					(array) $value
				);
			default:
				return $value;
		}
	}

	// ─── Writing ───────────────────────────────────────────────────────────

	/**
	 * Write checked changes through the calendar's own code.
	 *
	 * @param int    $id      Event id (0 = new).
	 * @param array  $changes From changes().
	 * @param string $scope   Which dates of a recurring event ('' = not one).
	 * @return int|\WP_Error Event id.
	 */
	private static function write( $id, array $changes, $scope = '' ) {
		$id = Mode::TEC === Helper::mode() ? self::write_tec( $id, $changes ) : self::write_standalone( $id, $changes, $scope );
		if ( is_wp_error( $id ) ) {
			return $id;
		}
		clean_post_cache( $id );
		/**
		 * After an MCP tool created or changed an event.
		 *
		 * @param int   $id      Event id.
		 * @param array $changes The checked changes.
		 */
		do_action( 'eventful_mcp_event_saved', $id, $changes );
		return $id;
	}

	/**
	 * Standalone: the event form's path (Records_Rest).
	 *
	 * @param int    $id      Event id (0 = new).
	 * @param array  $changes Changes.
	 * @param string $scope   Which dates of a recurring event ('' = not one).
	 * @return int|\WP_Error
	 */
	private static function write_standalone( $id, array $changes, $scope = '' ) {
		if ( $id && 'this' === $scope ) {
			// Out of the series first, then changed as an event on its own: a
			// status set on the first event would reach the other dates before.
			$req = new \WP_REST_Request( 'PUT' );
			$req->set_param( 'details', array( 'recurrence_scope' => 'this' ) );
			$left = Records_Rest::update( 'event', $id, $req );
			if ( is_wp_error( $left ) ) {
				return Helper::error( 'write_failed', wp_strip_all_tags( $left->get_error_message() ), array( 'code' => $left->get_error_code() ) );
			}
			if ( ! $changes ) {
				return $id;
			}
			$scope = '';
		}

		// The event form edits the description in the block editor, not
		// through Records_Rest: write it the way the editor saves a post.
		// Before the rest, which copies the event to the other dates.
		if ( $id && array_key_exists( 'description', $changes ) ) {
			$done = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $changes['description'] ) ), true );
			if ( is_wp_error( $done ) ) {
				return Helper::error( 'write_failed', 'The event was not changed: ' . $done->get_error_message(), array( 'event_id' => $id ) );
			}
		}

		$req = new \WP_REST_Request( $id ? 'PUT' : 'POST' );
		foreach ( array( 'title' => 'title', 'status' => 'status', 'excerpt' => 'excerpt' ) as $from => $to ) {
			if ( array_key_exists( $from, $changes ) ) {
				$req->set_param( $to, $changes[ $from ] );
			}
		}
		$details = array();
		if ( isset( $changes['start'] ) ) {
			$details['start_date'] = substr( $changes['start'], 0, 10 );
			$details['start_time'] = substr( $changes['start'], 11, 5 );
			$details['end_date']   = substr( $changes['end'], 0, 10 );
			$details['end_time']   = substr( $changes['end'], 11, 5 );
			$details['all_day']    = $changes['all_day'];
			$details['timezone']   = $changes['timezone'];
		}
		$map = array(
			'cost'               => 'cost',
			'currency_symbol'    => 'currency_symbol',
			'website'            => 'url',
			'venue_id'           => 'venue_id',
			'organizer_ids'      => 'organizer_ids',
			'featured'           => 'featured',
			'hide_from_listings' => 'hide_from_listings',
		);
		foreach ( $map as $from => $to ) {
			if ( array_key_exists( $from, $changes ) ) {
				$details[ $to ] = $changes[ $from ];
			}
		}
		if ( '' !== $scope ) {
			$details['recurrence_scope'] = $scope;
		}
		if ( $details ) {
			$req->set_param( 'details', $details );
		}
		if ( array_key_exists( 'categories', $changes ) ) {
			$req->set_param( 'categories', $changes['categories'] );
		}
		if ( array_key_exists( 'tags', $changes ) ) {
			// The event form sends tag names.
			$names = array();
			foreach ( $changes['tags'] as $tid ) {
				$term = get_term( (int) $tid, Helper::name( 'tag' ) );
				if ( $term instanceof \WP_Term ) {
					$names[] = $term->name;
				}
			}
			$req->set_param( 'tags', $names );
		}
		if ( array_key_exists( 'image_id', $changes ) ) {
			$req->set_param( 'thumbnail_id', $changes['image_id'] );
		}

		$result = $id ? Records_Rest::update( 'event', $id, $req ) : Records_Rest::create( 'event', $req );
		if ( is_wp_error( $result ) ) {
			return Helper::error( 'invalid_param', wp_strip_all_tags( $result->get_error_message() ), array( 'code' => $result->get_error_code() ) );
		}
		$is_new = ! $id;
		$id     = (int) $result['id'];

		if ( $is_new && array_key_exists( 'description', $changes ) ) {
			$done = wp_update_post( wp_slash( array( 'ID' => $id, 'post_content' => $changes['description'] ) ), true );
			if ( is_wp_error( $done ) ) {
				return Helper::error( 'write_failed', 'The event was saved, but its description was not: ' . $done->get_error_message(), array( 'event_id' => $id ) );
			}
		}
		return $id;
	}

	/**
	 * TEC: The Events Calendar's ORM (tribe_events()).
	 *
	 * @param int   $id      Event id (0 = new).
	 * @param array $changes Changes.
	 * @return int|\WP_Error
	 */
	private static function write_tec( $id, array $changes ) {
		if ( ! class_exists( 'Tribe__Events__Repositories__Event' ) ) { // The ORM behind tribe_events().
			return Helper::unavailable();
		}
		$args = array();
		$map  = array(
			'title'           => 'title',
			'description'     => 'content',
			'excerpt'         => 'excerpt',
			'status'          => 'status',
			'all_day'         => 'all_day',
			'timezone'        => 'timezone',
			'cost'            => 'cost',
			'currency_symbol' => 'currency_symbol',
			'website'         => 'url',
			'categories'      => 'category',
		);
		foreach ( $map as $from => $to ) {
			if ( array_key_exists( $from, $changes ) ) {
				$args[ $to ] = $changes[ $from ];
			}
		}
		if ( isset( $changes['start'] ) ) {
			$args['start_date'] = $changes['start'];
			$args['end_date']   = $changes['end'];
		}
		if ( ! empty( $changes['venue_id'] ) ) {
			$args['venue'] = $changes['venue_id'];
		}
		if ( array_key_exists( 'organizer_ids', $changes ) ) {
			$args['organizer'] = $changes['organizer_ids'];
		}
		if ( array_key_exists( 'tags', $changes ) ) {
			$args['tag'] = $changes['tags'];
		}
		if ( ! empty( $changes['featured'] ) ) {
			$args['featured'] = true;
		}
		if ( ! empty( $changes['hide_from_listings'] ) ) {
			$args['hide_from_upcoming'] = true;
		}
		if ( ! empty( $changes['image_id'] ) ) {
			$args['image'] = $changes['image_id'];
		}

		if ( $id ) {
			if ( $args ) {
				$done = tribe_events()->in( array( $id ) )->by( 'post_status', array( 'publish', 'future', 'draft', 'pending', 'private' ) )->set_args( $args )->save();
				if ( empty( $done[ $id ] ) ) {
					return Helper::error( 'write_failed', 'The Events Calendar did not save the event. Check the dates and the time zone.', array( 'event_id' => $id ) );
				}
			}
		} else {
			$post = tribe_events()->set_args( $args )->create();
			if ( ! $post instanceof \WP_Post ) {
				return Helper::error( 'write_failed', 'The Events Calendar did not create the event. Check the title, the dates and the time zone.' );
			}
			$id = (int) $post->ID;
		}

		// What the ORM leaves alone when it is turned off or removed.
		if ( array_key_exists( 'venue_id', $changes ) && ! $changes['venue_id'] ) {
			delete_post_meta( $id, Ids::get( 'META_VENUE_ID' ) );
		}
		if ( array_key_exists( 'featured', $changes ) && ! $changes['featured'] ) {
			delete_post_meta( $id, Ids::get( 'META_FEATURED' ) );
		}
		if ( array_key_exists( 'hide_from_listings', $changes ) && ! $changes['hide_from_listings'] ) {
			delete_post_meta( $id, Ids::get( 'META_HIDE_FROM_LISTS' ) );
		}
		if ( array_key_exists( 'image_id', $changes ) && ! $changes['image_id'] ) {
			delete_post_thumbnail( $id );
		}
		return $id;
	}
}
