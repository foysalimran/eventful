<?php
/**
 * The Events Calendar Pro's recurring events in the migration (D-72; every
 * edition since D-88). Core Occurrences copies every date. Here: The Events Calendar Pro's rules
 * (`_EventRecurrence`) become Eventful's, and its "create recurring events
 * up to N months" setting becomes Events → Recurring Events.
 *
 * The copied dates are what The Events Calendar Pro made; the rules are kept
 * as "exact" only when Eventful's rules make exactly those dates (from the
 * first to the last). Otherwise the series keeps its dates as copied (core
 * Recurrence::META_FIXED) until its rules are changed.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Recurring;

use ThemeAtelier\EventfulCore\Ids;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Tec_Import {

	/** The Events Calendar Pro's ordinal words. */
	const NTH = array( 'first' => 1, 'second' => 2, 'third' => 3, 'fourth' => 4, 'fifth' => 5, 'last' => -1 );

	/**
	 * @return void
	 */
	public static function init() {
		add_filter( 'eventful_migration_recurrence_rules', array( __CLASS__, 'rules' ), 10, 4 );
		add_filter( 'eventful_settings_import', array( __CLASS__, 'settings' ), 10, 2 );
	}

	/**
	 * Settings: "Create recurring events in advance for N months".
	 *
	 * @param array $raw Standalone setting => value.
	 * @param array $tec The Events Calendar's option.
	 * @return array
	 */
	public static function settings( $raw, $tec ) {
		if ( isset( $tec['recurrenceMaxMonthsAfter'] ) && is_numeric( $tec['recurrenceMaxMonthsAfter'] ) ) {
			$raw['recurrence_months_after'] = max( 1, min( 60, (int) $tec['recurrenceMaxMonthsAfter'] ) );
		}
		return $raw;
	}

	/**
	 * The rules of a copied recurring event.
	 *
	 * @param array|null $result Earlier result.
	 * @param mixed      $raw    `_EventRecurrence`.
	 * @param int        $root   Root copy.
	 * @param array[]    $dates  Other copied dates, by start.
	 * @return array|null { set, exact }.
	 */
	public static function rules( $result, $raw, $root, $dates ) {
		if ( is_array( $result ) ) {
			return $result;
		}
		$start = (string) get_post_meta( $root, Ids::eventful( 'META_START' ), true );
		$end   = (string) get_post_meta( $root, Ids::eventful( 'META_END' ), true );
		$set   = self::convert( maybe_unserialize( $raw ), $start );
		if ( ! $set['rules'] ) {
			return null;
		}
		$last = $dates ? substr( (string) $dates[ count( $dates ) - 1 ][0], 0, 10 ) : substr( $start, 0, 10 );
		$made = Rules::dates( $set, $start, '' === $end ? $start : $end, $last );
		$want = array_map(
			static function ( $d ) {
				return array( (string) $d[0], (string) $d[1] );
			},
			(array) $dates
		);
		$made = array_map(
			static function ( $d ) {
				return array( (string) $d[0], (string) $d[1] );
			},
			$made
		);
		return array( 'set' => $set, 'exact' => $made === $want );
	}

	/**
	 * `_EventRecurrence` → Eventful rules (sanitized).
	 *
	 * @param mixed  $raw   The Events Calendar Pro's rules.
	 * @param string $start First event's start.
	 * @return array{rules: array, exclusions: array}
	 */
	public static function convert( $raw, $start ) {
		$raw = is_array( $raw ) ? $raw : array();
		$out = array( 'rules' => array(), 'exclusions' => array() );
		foreach ( array( 'rules' => true, 'exclusions' => false ) as $key => $with_time ) {
			foreach ( isset( $raw[ $key ] ) && is_array( $raw[ $key ] ) ? $raw[ $key ] : array() as $r ) {
				$rule = is_array( $r ) ? self::rule( $r, $start, $with_time ) : null;
				if ( $rule ) {
					$out[ $key ][] = $rule;
				}
			}
		}
		return Rules::sanitize( $out );
	}

	/**
	 * One rule.
	 *
	 * @param array  $r         The Events Calendar Pro's rule.
	 * @param string $start     First event's start.
	 * @param bool   $with_time Rules have times; exclusions don't.
	 * @return array|null
	 */
	private static function rule( array $r, $start, $with_time ) {
		$simple = array( 'Every Day' => 'Daily', 'Every Week' => 'Weekly', 'Every Month' => 'Monthly', 'Every Year' => 'Yearly' );
		$type   = isset( $r['type'] ) ? (string) $r['type'] : '';
		$c      = isset( $r['custom'] ) && is_array( $r['custom'] ) ? $r['custom'] : array();
		if ( isset( $simple[ $type ] ) ) {
			$kind = $simple[ $type ];
			$c    = array( 'interval' => 1 );
		} elseif ( 'Date' === $type ) {
			$kind = 'Date';
		} else {
			$kind = isset( $c['type'] ) ? (string) $c['type'] : '';
		}
		$ts       = strtotime( $start . ' UTC' );
		$weekday  = false !== $ts ? (int) gmdate( 'N', $ts ) : 1;
		$month    = false !== $ts ? (int) gmdate( 'n', $ts ) : 1;
		$interval = isset( $c['interval'] ) && is_numeric( $c['interval'] ) ? (int) $c['interval'] : 1;
		switch ( strtolower( $kind ) ) {
			case 'daily':
				$out = array( 'type' => 'daily', 'interval' => $interval );
				break;
			case 'weekly':
				$days = isset( $c['week']['day'] ) ? array_map( 'intval', (array) $c['week']['day'] ) : array();
				$out  = array( 'type' => 'weekly', 'interval' => $interval, 'days' => $days ? $days : array( $weekday ) );
				break;
			case 'monthly':
				$out = array( 'type' => 'monthly', 'interval' => $interval, 'on' => self::on( isset( $c['month'] ) ? (array) $c['month'] : array() ) );
				break;
			case 'yearly':
				$y      = isset( $c['year'] ) ? (array) $c['year'] : array();
				$months = isset( $y['month'] ) ? array_map( 'intval', (array) $y['month'] ) : array();
				$out    = array( 'type' => 'yearly', 'interval' => $interval, 'months' => $months ? $months : array( $month ), 'on' => self::on( $y ) );
				break;
			case 'date':
				$d = isset( $c['date']['date'] ) ? (string) $c['date']['date'] : ( isset( $r['date'] ) ? (string) $r['date'] : '' );
				$d = substr( $d, 0, 10 );
				if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) ) {
					return null;
				}
				$out = array( 'type' => 'date', 'date' => $d );
				break;
			default:
				return null;
		}
		if ( 'date' !== $out['type'] ) {
			$etype = isset( $r['end-type'] ) ? strtolower( (string) $r['end-type'] ) : 'never';
			if ( 'on' === $etype && ! empty( $r['end'] ) ) {
				$out['end'] = array( 'type' => 'on', 'date' => substr( (string) $r['end'], 0, 10 ) );
			} elseif ( 'after' === $etype && ! empty( $r['end-count'] ) ) {
				$out['end'] = array( 'type' => 'after', 'count' => (int) $r['end-count'] );
			} else {
				$out['end'] = array( 'type' => 'never' );
			}
		}
		if ( $with_time ) {
			$out['time'] = self::time( $c );
		}
		return $out;
	}

	/**
	 * Monthly / yearly "on": same day, day N, or the Nth weekday.
	 *
	 * @param array $m `month` or `year` part.
	 * @return array
	 */
	private static function on( array $m ) {
		$same = isset( $m['same-day'] ) ? (string) $m['same-day'] : '';
		$num  = isset( $m['number'] ) ? (string) $m['number'] : '';
		if ( 'yes' === $same || '' === $num ) {
			return array( 'mode' => 'same' );
		}
		if ( is_numeric( $num ) ) {
			return array( 'mode' => 'day', 'day' => (int) $num );
		}
		$nth = isset( self::NTH[ strtolower( $num ) ] ) ? self::NTH[ strtolower( $num ) ] : 1;
		$day = isset( $m['day'] ) ? (int) $m['day'] : 0;
		if ( $day >= 1 && $day <= 7 ) {
			return array( 'mode' => 'weekday', 'nth' => $nth, 'weekday' => $day );
		}
		// "Last day" (no weekday): the month's last day.
		return -1 === $nth ? array( 'mode' => 'day', 'day' => -1 ) : array( 'mode' => 'same' );
	}

	/**
	 * A rule's time: the first event's, or its own.
	 *
	 * @param array $c Custom part.
	 * @return array
	 */
	private static function time( array $c ) {
		if ( ! isset( $c['same-time'] ) || 'no' !== (string) $c['same-time'] ) {
			return array( 'same' => true );
		}
		// Older editor: { hour, minute, meridian }; block editor: "14:30:00" or "2:30pm".
		$hm      = static function ( $t, $def ) {
			if ( is_string( $t ) && preg_match( '/^\s*(\d{1,2}):(\d{2})(?::\d{2})?\s*([ap]m)?\s*$/i', $t, $x ) ) {
				$t = array( 'hour' => $x[1], 'minute' => $x[2], 'meridian' => isset( $x[3] ) ? $x[3] : '' );
			}
			if ( ! is_array( $t ) || ! isset( $t['hour'] ) ) {
				return $def;
			}
			$h  = (int) $t['hour'];
			$m  = isset( $t['minute'] ) ? (int) $t['minute'] : 0;
			$mr = isset( $t['meridian'] ) ? strtolower( (string) $t['meridian'] ) : '';
			if ( 'pm' === $mr && $h < 12 ) {
				$h += 12;
			} elseif ( 'am' === $mr && 12 === $h ) {
				$h = 0;
			}
			return sprintf( '%02d:%02d', max( 0, min( 23, $h ) ), max( 0, min( 59, $m ) ) );
		};
		$end_day = isset( $c['end-day'] ) ? (string) $c['end-day'] : 'same-day';
		$days    = 'next-day' === $end_day ? 1 : ( is_numeric( $end_day ) ? (int) $end_day : 0 );
		return array(
			'same'    => false,
			'start'   => $hm( isset( $c['start-time'] ) ? $c['start-time'] : null, '08:00' ),
			'end'     => $hm( isset( $c['end-time'] ) ? $c['end-time'] : null, '17:00' ),
			'end_day' => max( 0, min( 7, $days ) ),
		);
	}
}
