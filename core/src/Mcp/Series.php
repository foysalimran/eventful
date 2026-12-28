<?php
/**
 * Recurring events in the MCP tools: which series an event belongs to, and
 * how many dates an edit or a move to the trash reaches.
 *
 * In Standalone mode each date of a recurring event is its own event post
 * (Recurrence, D-71). An edit then needs a scope, as in the event form: this
 * date, this and the following ones, or all of them. Without one, the edited
 * date would get the first event's content back at the next edit of the
 * series.
 *
 * Only while something keeps the dates together (Eventful Pro); without it
 * they are plain events, and an edit or the trash reaches one of them.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Mcp;

use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Records;
use ThemeAtelier\EventfulCore\Standalone\Recurrence;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Series {

	/**
	 * What an edit may cover, as in the event form.
	 */
	const SCOPES = array( 'this', 'upcoming', 'all' );

	/**
	 * The recurring event an event is part of.
	 *
	 * @param int $id Event id.
	 * @return array|null { first_event_id, is_first, dates }, or null for an
	 *                    event on its own.
	 */
	public static function info( $id ) {
		$id = (int) $id;
		if ( $id < 1 || Mode::STANDALONE !== Helper::mode() || ! ( Recurrence::is_occurrence( $id ) || Recurrence::is_root( $id ) ) ) {
			return null;
		}
		// Set by whatever keeps the dates together (Eventful Pro).
		$details = Records::event_details( $id );
		$series  = isset( $details['recurrence_info'] ) ? (array) $details['recurrence_info'] : array();
		if ( empty( $series['in_series'] ) ) {
			return null;
		}
		return array(
			'first_event_id' => (int) $series['root'],
			'is_first'       => (int) $series['root'] === $id,
			'dates'          => (int) $series['count'],
		);
	}

	/**
	 * How many dates an edit with a scope changes.
	 *
	 * @param int    $id    Event id.
	 * @param array  $info  From info().
	 * @param string $scope this|upcoming|all.
	 * @return int
	 */
	public static function reach( $id, array $info, $scope ) {
		if ( 'this' === $scope ) {
			return 1;
		}
		if ( 'all' === $scope || $info['is_first'] ) {
			return $info['dates'];
		}
		$from = (string) get_post_meta( $id, Recurrence::META_KEY, true );
		$n    = 0;
		foreach ( Recurrence::occurrences( $info['first_event_id'] ) as $date ) {
			if ( (int) $id === $date || (string) get_post_meta( $date, Recurrence::META_KEY, true ) > $from ) {
				++$n;
			}
		}
		return $n;
	}

	/**
	 * What an edit with a scope does, for the result of a tool.
	 *
	 * @param int    $id    Event id.
	 * @param array  $info  From info().
	 * @param string $scope this|upcoming|all.
	 * @return array
	 */
	public static function describe( $id, array $info, $scope ) {
		$n = self::reach( $id, $info, $scope );
		if ( 'this' === $scope ) {
			$note = 'Only this date. It leaves the recurring event and becomes an event on its own' . ( $info['is_first'] ? '; the next date becomes the first event.' : '.' );
		} elseif ( $n === $info['dates'] ) {
			$note = sprintf( 'All %d dates of this recurring event.', $n );
		} elseif ( 1 === $n ) {
			$note = 'Only this date: it is the last one. It leaves the recurring event.';
		} else {
			$note = sprintf( 'This date and the %d after it. They become a recurring event of their own.', $n - 1 );
		}
		return array_merge(
			$info,
			array(
				'recurrence_scope' => $scope,
				'dates_affected'   => $n,
				'note'             => $note,
			)
		);
	}

	/**
	 * Why a tool does not edit a date without a scope.
	 *
	 * @param array    $info   From info().
	 * @param string[] $scopes Scopes the tool takes.
	 * @return string
	 */
	public static function ask( array $info, array $scopes = self::SCOPES ) {
		$means = array(
			'this'     => 'this (only this date)',
			'upcoming' => 'upcoming (this date and the following ones)',
			'all'      => 'all (every date)',
		);
		return sprintf( 'This event is one of %d dates of a recurring event. Ask the user which dates to change, then send recurrence_scope: %s.', $info['dates'], implode( ', ', array_intersect_key( $means, array_flip( $scopes ) ) ) );
	}
}
