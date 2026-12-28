<?php
/**
 * Recurrence rules (The Events Calendar Pro's "recurring events"): the shape,
 * the dates they make, and a sentence for each (D-71). Pure functions: no
 * database. Dates are wall-clock times in the event's time zone
 * ('Y-m-d H:i:s'), so a weekly 10:00 event stays at 10:00 across daylight
 * saving changes.
 *
 * A rule:
 *   type      daily | weekly | monthly | yearly | date
 *   interval  every N days/weeks/months/years (1–99)
 *   days      weekly: ISO weekdays (1 = Monday … 7 = Sunday); empty = the first event's
 *   on        monthly/yearly: { mode: same | day | weekday, day: 1–31 or -1 (last),
 *             nth: 1–5 or -1 (last), weekday: 1–7 }
 *   months    yearly: 1–12; empty = the first event's month
 *   date      date: Y-m-d
 *   end       { type: never | on | after, date: Y-m-d, count: N } (count includes the first event)
 *   time      { same: true } or { same: false, start: H:i, end: H:i, end_day: 0–7 }
 * Exclusions have the same shape (no time): their dates are left out.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Recurring;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Rules {

	const TYPES = array( 'daily', 'weekly', 'monthly', 'yearly', 'date' );

	/** Rule types every edition can edit (see is_basic()). */
	const BASIC_TYPES = array( 'daily', 'weekly', 'monthly' );

	/** Most dates one recurring event makes (with the first). */
	const MAX = 1000;

	/** Loop guard per rule. */
	const MAX_STEPS = 20000;

	/* ── Shape ──────────────────────────────────────────────────────────── */

	/**
	 * Clean rules and exclusions from input.
	 *
	 * @param mixed $in { rules: [], exclusions: [] }.
	 * @return array{rules: array, exclusions: array}
	 */
	public static function sanitize( $in ) {
		$in  = is_object( $in ) ? (array) $in : ( is_array( $in ) ? $in : array() );
		$out = array( 'rules' => array(), 'exclusions' => array() );
		foreach ( array( 'rules' => true, 'exclusions' => false ) as $key => $with_time ) {
			$list = isset( $in[ $key ] ) && is_array( $in[ $key ] ) ? $in[ $key ] : array();
			foreach ( array_slice( $list, 0, 20 ) as $r ) {
				$clean = self::sanitize_rule( $r, $with_time );
				if ( $clean ) {
					$out[ $key ][] = $clean;
				}
			}
		}
		if ( ! $out['rules'] ) {
			$out['exclusions'] = array();
		}
		return $out;
	}

	/**
	 * @param mixed $r         Rule.
	 * @param bool  $with_time Keep the time part.
	 * @return array|null
	 */
	private static function sanitize_rule( $r, $with_time ) {
		$r    = is_object( $r ) ? json_decode( wp_json_encode( $r ), true ) : $r;
		$type = is_array( $r ) && isset( $r['type'] ) ? sanitize_key( (string) $r['type'] ) : '';
		if ( ! in_array( $type, self::TYPES, true ) ) {
			return null;
		}
		$int  = static function ( $v, $min, $max, $def ) {
			$v = is_numeric( $v ) ? (int) $v : $def;
			return max( $min, min( $max, $v ) );
		};
		$date = static function ( $v ) {
			$v = (string) $v;
			return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $v ) && checkdate( (int) substr( $v, 5, 2 ), (int) substr( $v, 8, 2 ), (int) substr( $v, 0, 4 ) ) ? $v : '';
		};
		$list = static function ( $v, $min, $max ) {
			$v = array_values( array_unique( array_filter( array_map( 'intval', (array) $v ), static function ( $n ) use ( $min, $max ) {
				return $n >= $min && $n <= $max;
			} ) ) );
			sort( $v );
			return $v;
		};
		$out = array( 'type' => $type );
		if ( 'date' === $type ) {
			$out['date'] = $date( isset( $r['date'] ) ? $r['date'] : '' );
			if ( '' === $out['date'] ) {
				return null;
			}
		} else {
			$out['interval'] = $int( isset( $r['interval'] ) ? $r['interval'] : 1, 1, 99, 1 );
			if ( 'weekly' === $type ) {
				$out['days'] = $list( isset( $r['days'] ) ? $r['days'] : array(), 1, 7 );
			}
			if ( 'yearly' === $type ) {
				$out['months'] = $list( isset( $r['months'] ) ? $r['months'] : array(), 1, 12 );
			}
			if ( 'monthly' === $type || 'yearly' === $type ) {
				$on        = isset( $r['on'] ) && is_array( $r['on'] ) ? $r['on'] : array();
				$mode      = isset( $on['mode'] ) && in_array( $on['mode'], array( 'same', 'day', 'weekday' ), true ) ? $on['mode'] : 'same';
				$out['on'] = array( 'mode' => $mode );
				if ( 'day' === $mode ) {
					$day              = isset( $on['day'] ) ? (int) $on['day'] : 1;
					$out['on']['day'] = -1 === $day ? -1 : $int( $day, 1, 31, 1 );
				} elseif ( 'weekday' === $mode ) {
					$nth                  = isset( $on['nth'] ) ? (int) $on['nth'] : 1;
					$out['on']['nth']     = -1 === $nth ? -1 : $int( $nth, 1, 5, 1 );
					$out['on']['weekday'] = $int( isset( $on['weekday'] ) ? $on['weekday'] : 1, 1, 7, 1 );
				}
			}
			$end   = isset( $r['end'] ) && is_array( $r['end'] ) ? $r['end'] : array();
			$etype = isset( $end['type'] ) && in_array( $end['type'], array( 'never', 'on', 'after' ), true ) ? $end['type'] : 'never';
			if ( 'on' === $etype ) {
				$d          = $date( isset( $end['date'] ) ? $end['date'] : '' );
				$out['end'] = '' === $d ? array( 'type' => 'never' ) : array( 'type' => 'on', 'date' => $d );
			} elseif ( 'after' === $etype ) {
				$out['end'] = array( 'type' => 'after', 'count' => $int( isset( $end['count'] ) ? $end['count'] : 2, 1, self::MAX, 2 ) );
			} else {
				$out['end'] = array( 'type' => 'never' );
			}
		}
		if ( $with_time ) {
			$t    = isset( $r['time'] ) && is_array( $r['time'] ) ? $r['time'] : array();
			$same = ! isset( $t['same'] ) || ! empty( $t['same'] );
			$hm   = static function ( $v, $def ) {
				return preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v ) ? (string) $v : $def;
			};
			$out['time'] = $same ? array( 'same' => true ) : array(
				'same'    => false,
				'start'   => $hm( isset( $t['start'] ) ? $t['start'] : '', '08:00' ),
				'end'     => $hm( isset( $t['end'] ) ? $t['end'] : '', '17:00' ),
				'end_day' => $int( isset( $t['end_day'] ) ? $t['end_day'] : 0, 0, 7, 0 ),
			);
		}
		return $out;
	}

	/**
	 * Whether every edition can edit these rules (D-88): one daily, weekly or
	 * monthly rule at the event's own time, with single dates left out (a date
	 * taken out of its series is one). Anything else needs Eventful Pro.
	 *
	 * @param array $set { rules, exclusions } (sanitized).
	 * @return bool
	 */
	public static function is_basic( array $set ) {
		foreach ( $set['rules'] as $r ) {
			if ( ! in_array( $r['type'], self::BASIC_TYPES, true ) || empty( $r['time']['same'] ) ) {
				return false;
			}
		}
		foreach ( $set['exclusions'] as $x ) {
			if ( 'date' !== $x['type'] ) {
				return false;
			}
		}
		return count( $set['rules'] ) <= 1;
	}

	/* ── Dates ──────────────────────────────────────────────────────────── */

	/**
	 * The other dates of a recurring event: [ [ start, end ], … ] by start,
	 * without the first event's own date.
	 *
	 * @param array  $set   { rules, exclusions } (sanitized).
	 * @param string $start First event's start (Y-m-d H:i:s).
	 * @param string $end   First event's end.
	 * @param string $until Last day to make dates for (Y-m-d).
	 * @param int    $max   Most dates (with the first event).
	 * @return array[]
	 */
	public static function dates( array $set, $start, $end, $until, $max = self::MAX ) {
		if ( empty( $set['rules'] ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}/', (string) $start ) ) {
			return array();
		}
		$d0       = substr( $start, 0, 10 );
		$t0       = strlen( $start ) >= 16 ? substr( $start, 11, 8 ) : '00:00:00';
		$t0       = 8 === strlen( $t0 ) ? $t0 : $t0 . ':00';
		$duration = max( 0, self::ts( $end ) - self::ts( $start ) );
		$out      = array();
		foreach ( $set['rules'] as $rule ) {
			foreach ( self::days( $rule, $d0, $until ) as $day ) {
				$time = isset( $rule['time'] ) ? $rule['time'] : array( 'same' => true );
				if ( ! empty( $time['same'] ) ) {
					$s = $day . ' ' . $t0;
					$e = gmdate( 'Y-m-d H:i:s', self::ts( $s ) + $duration );
				} else {
					$s = $day . ' ' . $time['start'] . ':00';
					$e = gmdate( 'Y-m-d', self::ts( $day ) + (int) $time['end_day'] * DAY_IN_SECONDS ) . ' ' . $time['end'] . ':00';
					$e = $e < $s ? $s : $e;
				}
				$out[ $s ] = array( $s, $e );
			}
		}
		$skip = array();
		foreach ( isset( $set['exclusions'] ) ? $set['exclusions'] : array() as $x ) {
			foreach ( self::days( $x, $d0, $until ) as $day ) {
				$skip[ $day ] = true;
			}
		}
		$out = array_filter(
			$out,
			static function ( $o ) use ( $skip ) {
				return ! isset( $skip[ substr( $o[0], 0, 10 ) ] );
			}
		);
		ksort( $out );
		return array_slice( array_values( $out ), 0, max( 0, $max - 1 ) );
	}

	/**
	 * The days (Y-m-d) one rule makes after the first event's day.
	 *
	 * @param array  $rule  Rule.
	 * @param string $d0    First day.
	 * @param string $until Last day.
	 * @return string[]
	 */
	public static function days( array $rule, $d0, $until ) {
		$type = isset( $rule['type'] ) ? $rule['type'] : '';
		if ( 'date' === $type ) {
			return ( $rule['date'] > $d0 && $rule['date'] <= $until ) ? array( $rule['date'] ) : array();
		}
		$end   = isset( $rule['end'] ) ? $rule['end'] : array( 'type' => 'never' );
		$last  = 'on' === $end['type'] && $end['date'] < $until ? $end['date'] : $until;
		$count = 'after' === $end['type'] ? (int) $end['count'] : PHP_INT_MAX;
		$every = max( 1, (int) ( isset( $rule['interval'] ) ? $rule['interval'] : 1 ) );
		$out   = array();
		// "After N events" counts the first event, whether or not the
		// pattern falls on its day; that day is not made again.
		$seen  = 1;
		$add   = static function ( $d ) use ( &$out, &$seen, $d0, $last, $count ) {
			if ( $d <= $d0 ) {
				return true;
			}
			if ( $d > $last || $seen >= $count ) {
				return false;
			}
			++$seen;
			$out[] = $d;
			return true;
		};
		$base = self::ts( $d0 );
		$y0   = (int) substr( $d0, 0, 4 );
		$m0   = (int) substr( $d0, 5, 2 );
		for ( $i = 0; $i < self::MAX_STEPS; $i++ ) {
			switch ( $type ) {
				case 'daily':
					if ( ! $add( gmdate( 'Y-m-d', $base + $i * $every * DAY_IN_SECONDS ) ) ) {
						break 2;
					}
					break;
				case 'weekly':
					$days   = ! empty( $rule['days'] ) ? $rule['days'] : array( (int) gmdate( 'N', $base ) );
					$monday = $base - ( (int) gmdate( 'N', $base ) - 1 ) * DAY_IN_SECONDS + $i * $every * 7 * DAY_IN_SECONDS;
					foreach ( $days as $wd ) {
						if ( ! $add( gmdate( 'Y-m-d', $monday + ( $wd - 1 ) * DAY_IN_SECONDS ) ) ) {
							break 3;
						}
					}
					break;
				case 'monthly':
					$n = ( $m0 - 1 ) + $i * $every;
					$d = self::pick( $y0 + intdiv( $n, 12 ), $n % 12 + 1, isset( $rule['on'] ) ? $rule['on'] : array(), $d0 );
					if ( null !== $d && ! $add( $d ) ) {
						break 2;
					}
					if ( null === $d && sprintf( '%04d-%02d-01', $y0 + intdiv( $n, 12 ), $n % 12 + 1 ) > $last ) {
						break 2;
					}
					break;
				case 'yearly':
					$months = ! empty( $rule['months'] ) ? $rule['months'] : array( $m0 );
					$y      = $y0 + $i * $every;
					if ( sprintf( '%04d-01-01', $y ) > $last ) {
						break 2;
					}
					foreach ( $months as $mo ) {
						$d = self::pick( $y, $mo, isset( $rule['on'] ) ? $rule['on'] : array(), $d0 );
						if ( null !== $d && ! $add( $d ) ) {
							break 3;
						}
					}
					break;
				default:
					break 2;
			}
		}
		return $out;
	}

	/**
	 * The "after N events" of a rule for a series that starts again on one of
	 * its days: that day and the days the rule still makes after it. Days left
	 * out of the series (a date changed on its own) are used up like the rest.
	 *
	 * @param array  $rule Rule that ends after N events.
	 * @param string $d0   First day of the series so far.
	 * @param string $day  First day of the new series.
	 * @return int
	 */
	public static function count_from( array $rule, $d0, $day ) {
		$left = array_filter(
			self::days( $rule, $d0, '9999-12-31' ),
			static function ( $d ) use ( $day ) {
				return $d > $day;
			}
		);
		return 1 + count( $left );
	}

	/**
	 * A day in a month by an `on` setting, or null when the month has none
	 * (the 31st in April, a fifth Monday).
	 *
	 * @param int    $y  Year.
	 * @param int    $m  Month.
	 * @param array  $on { mode, day, nth, weekday }.
	 * @param string $d0 First event's day (for "same").
	 * @return string|null
	 */
	private static function pick( $y, $m, array $on, $d0 ) {
		$len  = (int) gmdate( 't', gmmktime( 0, 0, 0, $m, 1, $y ) );
		$mode = isset( $on['mode'] ) ? $on['mode'] : 'same';
		if ( 'weekday' === $mode ) {
			$wd    = (int) $on['weekday'];
			$first = (int) gmdate( 'N', gmmktime( 0, 0, 0, $m, 1, $y ) );
			$day1  = 1 + ( $wd - $first + 7 ) % 7;
			if ( -1 === (int) $on['nth'] ) {
				$day = $day1 + 7 * intdiv( $len - $day1, 7 );
			} else {
				$day = $day1 + 7 * ( (int) $on['nth'] - 1 );
			}
		} elseif ( 'day' === $mode ) {
			$day = -1 === (int) $on['day'] ? $len : (int) $on['day'];
		} else {
			$day = (int) substr( $d0, 8, 2 );
		}
		return $day >= 1 && $day <= $len ? sprintf( '%04d-%02d-%02d', $y, $m, $day ) : null;
	}

	/**
	 * Wall-clock 'Y-m-d[ H:i:s]' as a number (UTC-based arithmetic only).
	 *
	 * @param string $s Date.
	 * @return int
	 */
	private static function ts( $s ) {
		$t = strtotime( $s . ( strlen( $s ) <= 10 ? ' 00:00:00' : '' ) . ' UTC' );
		return false === $t ? 0 : $t;
	}

	/* ── Words ──────────────────────────────────────────────────────────── */

	/**
	 * A rule in words: "Every 2 weeks on Tuesday and Thursday, until March 1, 2027".
	 *
	 * @param array  $rule  Rule.
	 * @param string $start First event's start (for "same" parts).
	 * @param bool   $out   Dates left out: a single date is only the date.
	 * @return string
	 */
	public static function describe( array $rule, $start, $out = false ) {
		$d0    = substr( (string) $start, 0, 10 );
		$every = isset( $rule['interval'] ) ? (int) $rule['interval'] : 1;
		$wd    = static function ( $n ) {
			return date_i18n( 'l', gmmktime( 12, 0, 0, 1, 3 + (int) $n, 2027 ) ); // 2027-01-04 (n = 1) is a Monday.
		};
		$mon   = static function ( $n ) {
			return date_i18n( 'F', gmmktime( 12, 0, 0, (int) $n, 1, 2027 ) );
		};
		$and   = static function ( array $items ) {
			if ( count( $items ) < 2 ) {
				return implode( '', $items );
			}
			$last = array_pop( $items );
			/* translators: 1: a list of items, 2: the last item. */
			return sprintf( __( '%1$s and %2$s', 'eventful' ), implode( ', ', $items ), $last );
		};
		$on    = static function ( $o ) use ( $d0, $wd ) {
			$mode = isset( $o['mode'] ) ? $o['mode'] : 'same';
			if ( 'weekday' === $mode ) {
				$nths = array(
					1  => __( 'first', 'eventful' ),
					2  => __( 'second', 'eventful' ),
					3  => __( 'third', 'eventful' ),
					4  => __( 'fourth', 'eventful' ),
					5  => __( 'fifth', 'eventful' ),
					-1 => __( 'last', 'eventful' ),
				);
				/* translators: 1: first, second… or last, 2: weekday. */
				return sprintf( __( 'on the %1$s %2$s', 'eventful' ), $nths[ (int) $o['nth'] ], $wd( $o['weekday'] ) );
			}
			$day = 'day' === $mode ? (int) $o['day'] : (int) substr( $d0, 8, 2 );
			/* translators: %d: day of the month. */
			return -1 === $day ? __( 'on the last day', 'eventful' ) : sprintf( __( 'on day %d', 'eventful' ), $day );
		};
		switch ( isset( $rule['type'] ) ? $rule['type'] : '' ) {
			case 'date':
				$day = date_i18n( (string) get_option( 'date_format' ), self::ts( $rule['date'] ) );
				/* translators: %s: date. */
				return $out ? $day : sprintf( __( 'Also on %s', 'eventful' ), $day );
			case 'daily':
				/* translators: %d: number of days. */
				$text = 1 === $every ? __( 'Every day', 'eventful' ) : sprintf( _n( 'Every %d day', 'Every %d days', $every, 'eventful' ), $every );
				break;
			case 'weekly':
				$days = ! empty( $rule['days'] ) ? $rule['days'] : array( (int) gmdate( 'N', self::ts( $d0 ) ) );
				/* translators: %d: number of weeks. */
				$text = ( 1 === $every ? __( 'Every week', 'eventful' ) : sprintf( _n( 'Every %d week', 'Every %d weeks', $every, 'eventful' ), $every ) )
					/* translators: %s: weekdays. */
					. ' ' . sprintf( __( 'on %s', 'eventful' ), $and( array_map( $wd, $days ) ) );
				break;
			case 'monthly':
				/* translators: %d: number of months. */
				$text = ( 1 === $every ? __( 'Every month', 'eventful' ) : sprintf( _n( 'Every %d month', 'Every %d months', $every, 'eventful' ), $every ) )
					. ' ' . $on( isset( $rule['on'] ) ? $rule['on'] : array() );
				break;
			case 'yearly':
				$months = ! empty( $rule['months'] ) ? $rule['months'] : array( (int) substr( $d0, 5, 2 ) );
				/* translators: %d: number of years. */
				$text = ( 1 === $every ? __( 'Every year', 'eventful' ) : sprintf( _n( 'Every %d year', 'Every %d years', $every, 'eventful' ), $every ) )
					/* translators: %s: months. */
					. ' ' . sprintf( __( 'in %s', 'eventful' ), $and( array_map( $mon, $months ) ) )
					. ' ' . $on( isset( $rule['on'] ) ? $rule['on'] : array() );
				break;
			default:
				return '';
		}
		$end = isset( $rule['end'] ) ? $rule['end'] : array( 'type' => 'never' );
		if ( 'on' === $end['type'] ) {
			/* translators: %s: date. */
			$text .= ', ' . sprintf( __( 'until %s', 'eventful' ), date_i18n( (string) get_option( 'date_format' ), self::ts( $end['date'] ) ) );
		} elseif ( 'after' === $end['type'] ) {
			/* translators: %d: number of events. */
			$text .= ', ' . sprintf( _n( '%d time', '%d times', (int) $end['count'], 'eventful' ), (int) $end['count'] );
		}
		if ( isset( $rule['time'] ) && empty( $rule['time']['same'] ) ) {
			$tf = (string) get_option( 'time_format' );
			/* translators: 1: start time, 2: end time. */
			$text .= ', ' . sprintf( __( 'from %1$s to %2$s', 'eventful' ), date_i18n( $tf, self::ts( '2027-01-04 ' . $rule['time']['start'] . ':00' ) ), date_i18n( $tf, self::ts( '2027-01-04 ' . $rule['time']['end'] . ':00' ) ) );
			if ( ! empty( $rule['time']['end_day'] ) ) {
				/* translators: %d: number of days. */
				$text .= ' ' . sprintf( _n( '(%d day later)', '(%d days later)', (int) $rule['time']['end_day'], 'eventful' ), (int) $rule['time']['end_day'] );
			}
		}
		return $text;
	}
}
