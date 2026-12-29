<?php
/**
 * MCP tool trash-items: move events, venues, organizers or views to the
 * trash. Never deletes permanently; anything trashed can be restored from
 * the trash in the admin. Refused when the site's trash is switched off,
 * because WordPress would then delete. dry_run is on unless the call turns
 * it off.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Mcp\Tools;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mcp\Helper;
use ThemeAtelier\EventfulCore\Mcp\Series;
use ThemeAtelier\EventfulCore\Standalone\Recurrence;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Trash_Tools {

	/**
	 * Item types.
	 */
	const TYPES = array( 'event', 'venue', 'organizer', 'view' );

	/**
	 * Most items per call.
	 */
	const MAX = 100;

	/**
	 * trash-items.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function trash_items( $input ) {
		$in    = Helper::input( $input );
		$items = isset( $in['items'] ) && is_array( $in['items'] ) ? $in['items'] : array();
		$dry   = ! isset( $in['dry_run'] ) || ! empty( $in['dry_run'] );
		if ( ! $items ) {
			return Helper::error( 'invalid_param', 'items must list at least one {type, id}.', array( 'types' => self::TYPES ), array( 'items' ) );
		}
		if ( count( $items ) > self::MAX ) {
			return Helper::error( 'invalid_param', sprintf( 'At most %d items per call.', self::MAX ), array( 'received' => count( $items ) ), array( 'items' ) );
		}

		// With the trash switched off (EMPTY_TRASH_DAYS 0), wp_trash_post()
		// deletes for good, and this tool never does that.
		if ( defined( 'EMPTY_TRASH_DAYS' ) && ! EMPTY_TRASH_DAYS ) {
			return Helper::error(
				'trash_disabled',
				'The trash is switched off on this site (EMPTY_TRASH_DAYS is 0), so WordPress would delete these items for good. Nothing was changed.',
				array( 'next' => 'To hide an event, venue, organizer or view, set its status to draft instead. Deleting for good is only possible in the WordPress admin.' )
			);
		}

		$results = array();
		$counts  = array( 'trashed' => 0, 'skipped' => 0 );
		$seen    = array();
		$gone    = array(); // Event id => the first event it goes to the trash with (0 = an item itself).
		foreach ( $items as $item ) {
			$type = isset( $item['type'] ) ? sanitize_key( (string) $item['type'] ) : '';
			$id   = isset( $item['id'] ) ? (int) $item['id'] : 0;
			if ( isset( $seen[ "$type:$id" ] ) ) {
				continue;
			}
			$seen[ "$type:$id" ] = true;
			$row   = array( 'type' => $type, 'id' => $id );
			$check = self::check( $type, $id );
			if ( 'event' === $type && ! empty( $gone[ $id ] ) ) {
				$check = sprintf( 'goes to the trash with event %d, the first event of the same recurring event', $gone[ $id ] );
			}
			if ( true !== $check ) {
				$row['result'] = 'skipped';
				$row['reason'] = $check;
				$counts['skipped']++;
				$results[] = $row;
				continue;
			}
			$row['title'] = Helper::title( $id );
			$row['status'] = (string) get_post_status( $id );
			$uses          = self::uses( $type, $id );
			if ( $uses ) {
				$row['warning'] = $uses;
			}
			// Trashing the first event of a recurring event trashes every date.
			$dates  = array();
			$series = 'event' === $type ? Series::info( $id ) : null;
			if ( $series ) {
				if ( $series['is_first'] ) {
					$dates = array_values( array_diff( Recurrence::occurrences( $id ), array_keys( $gone ) ) );
				}
				if ( $dates ) {
					$row['also_trashes'] = count( $dates );
					$row['warning']      = sprintf( 'This is the first event of a recurring event: its %d other dates go to the trash too. To move only this date, first take it out of the recurring event: upsert-event with this event_id and recurrence_scope this.', count( $dates ) );
				} elseif ( ! $series['is_first'] ) {
					$row['warning'] = 'Only this date of a recurring event goes to the trash; the other dates stay. Restored, it is an event on its own.';
				}
			}
			if ( 'event' === $type ) {
				$gone[ $id ] = 0;
				$gone       += array_fill_keys( $dates, $id );
			}
			if ( $dry ) {
				$row['result'] = 'would trash';
				$counts['trashed'] += 1 + count( $dates );
				$results[] = $row;
				continue;
			}
			$done = 'view' === $type ? Helper::views()->trash_view( $id ) : wp_trash_post( $id );
			if ( $done ) {
				$row['result'] = 'trashed';
				$moved         = count( array_filter( $dates, static function ( $date ) {
					return 'trash' === get_post_status( $date );
				} ) );
				if ( $dates ) {
					$row['also_trashed'] = $moved;
					unset( $row['also_trashes'], $row['warning'] );
				}
				$counts['trashed'] += 1 + $moved;
			} else {
				$row['result'] = 'skipped';
				$row['reason'] = 'WordPress did not move it to the trash';
				$counts['skipped']++;
			}
			$results[] = $row;
		}

		if ( $dry ) {
			// Nothing happened: say what would.
			$counts = array( 'would_trash' => $counts['trashed'], 'skipped' => $counts['skipped'] );
		}
		return array(
			'dry_run' => $dry,
			'counts'  => $counts,
			'items'   => $results,
			'note'    => $dry
				? 'Nothing was moved (dry_run is on by default). Show the user this list and ask; then call again with dry_run false.'
				: 'Moved to the trash, not deleted. The user can restore them from the trash in the Eventful admin.',
		);
	}

	/**
	 * Whether the user may trash an item; a reason when not.
	 *
	 * @param string $type Type.
	 * @param int    $id   Id.
	 * @return true|string
	 */
	private static function check( $type, $id ) {
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return 'unknown type (use ' . implode( ', ', self::TYPES ) . ')';
		}
		$post = $id ? get_post( $id ) : null;
		if ( 'view' === $type ) {
			$views = Helper::views();
			if ( ! $views || ! method_exists( $views, 'trash_view' ) ) {
				return 'this Eventful edition cannot trash views through MCP';
			}
			if ( ! Helper::can_manage_views() ) {
				return 'you cannot manage views';
			}
			if ( ! $post || 'trash' === $post->post_status ) {
				return $post ? 'already in the trash' : 'no view has this id';
			}
			return $views->get_view( $id ) ? true : 'no view has this id';
		}
		if ( ! Helper::calendar_ready() ) {
			return 'the calendar is not ready';
		}
		if ( ! $post || Helper::name( $type ) !== $post->post_type ) {
			return "no {$type} has this id";
		}
		if ( 'trash' === $post->post_status ) {
			return 'already in the trash';
		}
		if ( ! current_user_can( 'delete_post', $id ) ) {
			return "you cannot delete this {$type}";
		}
		return true;
	}

	/**
	 * What trashing a venue or organizer leaves behind.
	 *
	 * @param string $type Type.
	 * @param int    $id   Id.
	 * @return string
	 */
	private static function uses( $type, $id ) {
		if ( ! in_array( $type, array( 'venue', 'organizer' ), true ) ) {
			return '';
		}
		$events = get_posts(
			array(
				'post_type'        => Helper::name( 'event' ),
				'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'fields'           => 'ids',
				'posts_per_page'   => -1,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => Ids::get( 'venue' === $type ? 'META_VENUE_ID' : 'META_ORGANIZER_ID' ),
						'value' => (string) $id,
					),
				),
			)
		);
		if ( ! $events ) {
			return '';
		}
		return sprintf( '%d event(s) use this %s; they will show no %s.', count( $events ), $type, $type );
	}
}
