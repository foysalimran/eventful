<?php
/**
 * A recurring event's dates as event posts (D-71): make the dates its rules
 * ask for, copy the first event's content to them, and the edits that change
 * the set: one date on its own ("this event"), a split ("this and following
 * events"), the whole series ("all events").
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Recurring;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Standalone\Additional_Fields;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Recurrence;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Series_Sync {

	/** Most dates made in one request; the rest by a scheduled run. */
	const PER_RUN = 150;

	/** Scheduled run for a root with dates still to make (named when this was in Eventful Pro; sites have it scheduled). */
	const HOOK = 'eventful_pro_recurrence_sync';

	/** @var bool Inside a sync (saves it makes are not edits). */
	private static $busy = false;

	/**
	 * Whether a sync is running.
	 *
	 * @return bool
	 */
	public static function busy() {
		return self::$busy;
	}

	/**
	 * Run $fn with the busy flag (nested calls keep it).
	 *
	 * @param callable $fn Work.
	 * @return mixed
	 */
	public static function quietly( callable $fn ) {
		$was        = self::$busy;
		self::$busy = true;
		try {
			return $fn();
		} finally {
			self::$busy = $was;
		}
	}

	/**
	 * Last day dates are made for: N months after today or the first date,
	 * whichever is later (Events → Recurring Events).
	 *
	 * @param string $d0 First day.
	 * @return string Y-m-d.
	 */
	public static function until( $d0 ) {
		$from   = max( current_time( 'Y-m-d' ), $d0 );
		$months = max( 1, (int) Settings::get( 'recurrence_months_after', 24 ) );
		return gmdate( 'Y-m-d', strtotime( $from . ' 00:00:00 UTC +' . $months . ' months' ) );
	}

	/**
	 * The dates a root asks for now.
	 *
	 * @param int    $root Root.
	 * @param string $last Last date already made (Y-m-d…), kept in the window.
	 * @return array[] [ start, end ].
	 */
	public static function wanted( $root, $last = '' ) {
		$start = (string) get_post_meta( $root, Ids::eventful( 'META_START' ), true );
		$end   = (string) get_post_meta( $root, Ids::eventful( 'META_END' ), true );
		// Dates already made further ahead (a longer window before, or copied
		// from The Events Calendar Pro) stay while the rules still ask for them.
		$until = max( self::until( substr( $start, 0, 10 ) ), substr( (string) $last, 0, 10 ) );
		return Rules::dates( Recurrence::rules( $root ), $start, '' === $end ? $start : $end, $until );
	}

	/**
	 * Make the root's dates match its rules: keep the dates still wanted
	 * (a moved time updates them), make the missing ones, delete the rest.
	 *
	 * @param int $root Root.
	 * @return array{created: int, updated: int, deleted: int, pending: int}
	 */
	public static function sync( $root ) {
		$root = (int) $root;
		return self::quietly(
			static function () use ( $root ) {
				$stats = array( 'created' => 0, 'updated' => 0, 'deleted' => 0, 'pending' => 0 );
				if ( Recurrence::is_root( $root ) && Recurrence::fixed( $root ) ) {
					return self::sync_fixed( $root, $stats );
				}
				$have = array();
				foreach ( Recurrence::occurrences( $root ) as $id ) {
					$have[ $id ] = (string) get_post_meta( $id, Recurrence::META_KEY, true );
				}
				$wanted = Recurrence::is_root( $root ) ? self::wanted( $root, $have ? max( $have ) : '' ) : array();
				$byKey = array_flip( $have );
				$left  = array();
				foreach ( $wanted as $w ) {
					if ( isset( $byKey[ $w[0] ] ) ) {
						$id = $byKey[ $w[0] ];
						unset( $have[ $id ], $byKey[ $w[0] ] );
						if ( self::set_dates( $id, $root, $w ) ) {
							++$stats['updated'];
						}
					} else {
						$left[] = $w;
					}
				}
				// Same day, other time (the series' time changed): keep the post.
				$byDay = array();
				foreach ( $have as $id => $key ) {
					$byDay[ substr( $key, 0, 10 ) ][] = $id;
				}
				$make = array();
				foreach ( $left as $w ) {
					$day = substr( $w[0], 0, 10 );
					if ( ! empty( $byDay[ $day ] ) ) {
						$id = array_shift( $byDay[ $day ] );
						unset( $have[ $id ] );
						self::set_dates( $id, $root, $w );
						++$stats['updated'];
					} else {
						$make[] = $w;
					}
				}
				foreach ( array_keys( $have ) as $id ) {
					wp_delete_post( $id, true );
					++$stats['deleted'];
				}
				foreach ( $make as $i => $w ) {
					if ( $i >= self::PER_RUN ) {
						$stats['pending'] = count( $make ) - $i;
						break;
					}
					if ( self::create( $root, $w ) ) {
						++$stats['created'];
					}
				}
				if ( $stats['pending'] && ! wp_next_scheduled( self::HOOK, array( $root ) ) ) {
					wp_schedule_single_event( time() + 30, self::HOOK, array( $root ) );
				}
				return $stats;
			}
		);
	}

	/**
	 * A series with fixed dates (copied from The Events Calendar Pro, D-72):
	 * no date is made or deleted; when the first event's time, length, all-day
	 * or time zone changed, every date follows (each keeps its own day and its
	 * own difference from the first event's time).
	 *
	 * @param int   $root  Root.
	 * @param array $stats Stats.
	 * @return array Stats.
	 */
	private static function sync_fixed( $root, array $stats ) {
		$was = Recurrence::fixed( $root );
		$now = Recurrence::fingerprint( $root );
		if ( $was == $now ) { // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- same keys, JSON-decoded values.
			return $stats;
		}
		$shift  = strtotime( '2000-01-01 ' . $now['time'] . ' UTC' ) - strtotime( '2000-01-01 ' . ( isset( $was['time'] ) ? $was['time'] : $now['time'] ) . ' UTC' );
		$change = (int) $now['length'] - (int) ( isset( $was['length'] ) ? $was['length'] : $now['length'] );
		foreach ( Recurrence::occurrences( $root ) as $id ) {
			$s = strtotime( (string) get_post_meta( $id, Ids::eventful( 'META_START' ), true ) . ' UTC' );
			$e = strtotime( (string) get_post_meta( $id, Ids::eventful( 'META_END' ), true ) . ' UTC' );
			if ( false === $s ) {
				continue;
			}
			$len = false === $e ? 0 : max( 0, $e - $s );
			$ns  = $s + $shift;
			$w   = array( gmdate( 'Y-m-d H:i:s', $ns ), gmdate( 'Y-m-d H:i:s', $ns + max( 0, $len + $change ) ) );
			if ( self::set_dates( $id, $root, $w ) ) {
				++$stats['updated'];
			}
		}
		Recurrence::set_fixed( $root, true );
		return $stats;
	}

	/**
	 * Set a date's start, end and key (from the root's all-day and time zone).
	 *
	 * @param int   $id   Date.
	 * @param int   $root Root.
	 * @param array $w    [ start, end ].
	 * @return bool Changed.
	 */
	private static function set_dates( $id, $root, array $w ) {
		$changed = (string) get_post_meta( $id, Ids::eventful( 'META_START' ), true ) !== $w[0]
			|| (string) get_post_meta( $id, Ids::eventful( 'META_END' ), true ) !== $w[1]
			|| (string) get_post_meta( $id, Ids::eventful( 'META_ALL_DAY' ), true ) !== (string) get_post_meta( $root, Ids::eventful( 'META_ALL_DAY' ), true )
			|| (string) get_post_meta( $id, Ids::eventful( 'META_TIMEZONE' ), true ) !== (string) get_post_meta( $root, Ids::eventful( 'META_TIMEZONE' ), true );
		if ( $changed ) {
			Event_Writer::save(
				$id,
				array(
					'start'    => $w[0],
					'end'      => $w[1],
					'all_day'  => Event_Writer::truthy( get_post_meta( $root, Ids::eventful( 'META_ALL_DAY' ), true ) ),
					'timezone' => (string) get_post_meta( $root, Ids::eventful( 'META_TIMEZONE' ), true ),
				)
			);
		}
		update_post_meta( $id, Recurrence::META_KEY, $w[0] );
		return $changed;
	}

	/**
	 * Make one date.
	 *
	 * @param int   $root Root.
	 * @param array $w    [ start, end ].
	 * @return int New ID (0 on failure).
	 */
	private static function create( $root, array $w ) {
		$r  = get_post( $root );
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'      => $r->post_type,
					'post_title'     => $r->post_title,
					'post_name'      => $r->post_name ? $r->post_name . '-' . substr( $w[0], 0, 10 ) : '',
					'post_content'   => $r->post_content,
					'post_excerpt'   => $r->post_excerpt,
					'post_status'    => $r->post_status,
					'post_author'    => $r->post_author,
					'post_date'      => $r->post_date,
					'post_date_gmt'  => $r->post_date_gmt,
					'comment_status' => $r->comment_status,
					'menu_order'     => $r->menu_order,
					'post_parent'    => $root,
				)
			),
			true
		);
		if ( is_wp_error( $id ) || ! $id ) {
			return 0;
		}
		update_post_meta( $id, Recurrence::META_OF, $root );
		self::copy( $root, $id, false );
		self::set_dates( $id, $root, $w );
		// Always written: the first save of an event sets its origin.
		update_post_meta( $id, Ids::eventful( 'META_ORIGIN' ), (string) get_post_meta( $root, Ids::eventful( 'META_ORIGIN' ), true ) );
		return (int) $id;
	}

	/**
	 * Meta that is the series' (not one date's).
	 *
	 * @return string[]
	 */
	private static function shared_keys() {
		$dates = array();
		foreach ( array( 'META_START', 'META_END', 'META_START_UTC', 'META_END_UTC', 'META_DURATION', 'META_ALL_DAY', 'META_TIMEZONE', 'META_TIMEZONE_ABBR' ) as $n ) {
			$dates[] = Ids::eventful( $n );
		}
		$keys = array_diff( Ids::event_meta_keys( Ids::SET_EVENTFUL ), $dates );
		if ( class_exists( Additional_Fields::class ) ) {
			foreach ( Additional_Fields::all() as $f ) {
				$keys[] = Additional_Fields::meta_key( $f['key'] );
			}
		}
		$keys[] = '_thumbnail_id';
		/**
		 * Meta copied from a recurring event's first event to its other dates.
		 *
		 * @param string[] $keys Meta keys.
		 */
		return array_values( array_unique( (array) apply_filters( 'eventful_pro_recurrence_shared_meta', $keys ) ) );
	}

	/**
	 * Copy the series' content from one event to another: meta, terms and
	 * (optionally) title, content, excerpt, status.
	 *
	 * @param int  $from        Source.
	 * @param int  $to          Target.
	 * @param bool $post_fields Also the post's own fields.
	 * @return void
	 */
	public static function copy( $from, $to, $post_fields = true ) {
		self::quietly(
			static function () use ( $from, $to, $post_fields ) {
				if ( $post_fields ) {
					$a      = get_post( $from );
					$b      = get_post( $to );
					$update = array( 'ID' => $to );
					foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_status', 'comment_status', 'menu_order', 'post_author' ) as $f ) {
						if ( (string) $a->$f !== (string) $b->$f ) {
							$update[ $f ] = $a->$f;
						}
					}
					if ( count( $update ) > 1 ) {
						wp_update_post( wp_slash( $update ) );
					}
				}
				foreach ( self::shared_keys() as $key ) {
					$src = get_post_meta( $from, $key );
					if ( get_post_meta( $to, $key ) === $src ) {
						continue;
					}
					delete_post_meta( $to, $key );
					foreach ( $src as $v ) {
						add_post_meta( $to, $key, wp_slash( $v ) );
					}
				}
				foreach ( array( Ids::eventful( 'CATEGORY' ), Ids::eventful( 'TAG' ) ) as $tax ) {
					$src = wp_get_object_terms( $from, $tax, array( 'fields' => 'ids' ) );
					$dst = wp_get_object_terms( $to, $tax, array( 'fields' => 'ids' ) );
					if ( is_array( $src ) && is_array( $dst ) ) {
						sort( $src );
						sort( $dst );
						if ( $src !== $dst ) {
							wp_set_object_terms( $to, array_map( 'intval', $src ), $tax );
						}
					}
				}
			}
		);
	}

	/**
	 * Copy the root's content to all its dates, then sync.
	 *
	 * @param int $root Root.
	 * @return array Sync stats.
	 */
	public static function update_all( $root ) {
		foreach ( Recurrence::occurrences( $root ) as $id ) {
			self::copy( $root, $id );
		}
		return self::sync( $root );
	}

	/**
	 * Take one date out of its series ("this event"): it becomes a single
	 * event and its day is excluded, so it is not made again.
	 *
	 * @param int $id Date.
	 * @return void
	 */
	public static function detach( $id ) {
		$root = Recurrence::root_of( $id );
		if ( $root === (int) $id ) {
			self::detach_root( $id );
			return;
		}
		self::quietly(
			static function () use ( $id, $root ) {
				$key = (string) get_post_meta( $id, Recurrence::META_KEY, true );
				$day = substr( '' !== $key ? $key : (string) get_post_meta( $id, Ids::eventful( 'META_START' ), true ), 0, 10 );
				$set = Recurrence::rules( $root );
				if ( $set['rules'] && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) {
					$set['exclusions'][] = array( 'type' => 'date', 'date' => $day );
					Recurrence::set_rules( $root, $set );
				}
				self::unlink( $id );
			}
		);
	}

	/**
	 * Take the first event out of its series: the next date becomes the
	 * first, with the rules ("after N" counts what is left).
	 *
	 * @param int    $root  Root.
	 * @param string $start Its start before this save ('' = as it is now).
	 * @return int The new root (0 when there was no other date).
	 */
	public static function detach_root( $root, $start = '' ) {
		return self::quietly(
			static function () use ( $root, $start ) {
				$set   = Recurrence::rules( $root );
				$fixed = (bool) Recurrence::fixed( $root );
				$occs  = Recurrence::occurrences( $root );
				Recurrence::set_rules( $root, array( 'rules' => array() ) );
				if ( ! $occs ) {
					return 0;
				}
				$next  = array_shift( $occs );
				$start = '' !== $start ? $start : (string) get_post_meta( $root, Ids::eventful( 'META_START' ), true );
				$key   = (string) get_post_meta( $next, Recurrence::META_KEY, true );
				$key   = '' !== $key ? $key : (string) get_post_meta( $next, Ids::eventful( 'META_START' ), true );
				foreach ( $set['rules'] as &$r ) {
					if ( isset( $r['end']['type'] ) && 'after' === $r['end']['type'] ) {
						// Fixed dates are not the ones the rules make: one less.
						$r['end']['count'] = $fixed ? max( 1, (int) $r['end']['count'] - 1 ) : Rules::count_from( $r, substr( $start, 0, 10 ), substr( $key, 0, 10 ) );
					}
				}
				unset( $r );
				self::unlink( $next );
				Recurrence::set_rules( $next, $set );
				if ( $fixed ) {
					Recurrence::set_fixed( $next, true );
				}
				foreach ( $occs as $id ) {
					self::link( $id, $next );
				}
				self::sync( $next );
				return $next;
			}
		);
	}

	/**
	 * "This and following events" from a date: the series before it ends the
	 * day before; from it on, a new series with $set, its first event this date.
	 *
	 * @param int        $id  Date.
	 * @param array|null $set New rules (null: the series' rules).
	 * @return int The new root.
	 */
	public static function split( $id, $set = null ) {
		$root = Recurrence::root_of( $id );
		if ( $root === (int) $id ) {
			return $root;
		}
		return self::quietly(
			static function () use ( $id, $root, $set ) {
				$old   = Recurrence::rules( $root );
				$fixed = (bool) Recurrence::fixed( $root );
				// Fixed dates stay fixed unless the new part gets other rules.
				$same  = null === $set || Rules::sanitize( $set ) === Rules::sanitize( $old );
				$start = (string) get_post_meta( $id, Ids::eventful( 'META_START' ), true );
				$key   = (string) get_post_meta( $id, Recurrence::META_KEY, true );
				$from  = '' !== $key ? $key : $start;
				$before = gmdate( 'Y-m-d', strtotime( substr( $from, 0, 10 ) . ' 00:00:00 UTC' ) - DAY_IN_SECONDS );
				$new    = null === $set ? $old : $set;
				// "After N events" left as it was: the new series has what is left
				// of the N. The dates before the split are used, also those left out
				// of the series; with fixed dates, the ones there are.
				$first = substr( (string) get_post_meta( $root, Ids::eventful( 'META_START' ), true ), 0, 10 );
				$used  = 1;
				foreach ( Recurrence::occurrences( $root ) as $o ) {
					if ( (string) get_post_meta( $o, Recurrence::META_KEY, true ) < $from ) {
						++$used;
					}
				}
				foreach ( $new['rules'] as $i => $r ) {
					if ( isset( $r['end']['type'], $old['rules'][ $i ]['end']['type'] ) && 'after' === $r['end']['type'] && 'after' === $old['rules'][ $i ]['end']['type'] && (int) $r['end']['count'] === (int) $old['rules'][ $i ]['end']['count'] ) {
						$new['rules'][ $i ]['end']['count'] = $fixed ? max( 1, (int) $r['end']['count'] - $used ) : Rules::count_from( $old['rules'][ $i ], $first, substr( $from, 0, 10 ) );
					}
				}
				foreach ( $old['rules'] as &$r ) {
					if ( 'date' === $r['type'] ) {
						continue;
					}
					if ( 'on' !== $r['end']['type'] || $r['end']['date'] > $before ) {
						$r['end'] = array( 'type' => 'on', 'date' => $before );
					}
				}
				unset( $r );
				$old['rules'] = array_values(
					array_filter(
						$old['rules'],
						static function ( $r ) use ( $before ) {
							return 'date' !== $r['type'] || $r['date'] <= $before;
						}
					)
				);
				// Later dates move to the new series (kept, so their IDs and links stay).
				$later = array();
				foreach ( Recurrence::occurrences( $root ) as $o ) {
					if ( (int) $o !== (int) $id && (string) get_post_meta( $o, Recurrence::META_KEY, true ) > $from ) {
						$later[] = $o;
					}
				}
				self::unlink( $id );
				Recurrence::set_rules( $id, $new );
				if ( $fixed && $same && Recurrence::is_root( $id ) ) {
					Recurrence::set_fixed( $id, true );
				}
				foreach ( $later as $o ) {
					self::link( $o, $id );
				}
				Recurrence::set_rules( $root, $old );
				if ( ! Recurrence::is_root( $root ) ) {
					// Nothing repeats before the split: what is left are single events.
					foreach ( Recurrence::occurrences( $root ) as $o ) {
						self::unlink( $o );
					}
				}
				self::sync( $root );
				self::update_all( $id );
				return (int) $id;
			}
		);
	}

	/**
	 * End a recurring event: its first event stays, the other dates go.
	 *
	 * @param int $root Root.
	 * @return void
	 */
	public static function stop( $root ) {
		Recurrence::set_rules( $root, array( 'rules' => array() ) );
		self::sync( $root );
	}

	/**
	 * Make a date part of a series.
	 *
	 * @param int $id   Date.
	 * @param int $root Root.
	 * @return void
	 */
	private static function link( $id, $root ) {
		update_post_meta( $id, Recurrence::META_OF, (int) $root );
		wp_update_post( array( 'ID' => $id, 'post_parent' => (int) $root ) );
	}

	/**
	 * Make a date a single event.
	 *
	 * @param int $id Date.
	 * @return void
	 */
	private static function unlink( $id ) {
		delete_post_meta( $id, Recurrence::META_OF );
		delete_post_meta( $id, Recurrence::META_KEY );
		if ( (int) get_post_field( 'post_parent', $id ) ) {
			wp_update_post( array( 'ID' => $id, 'post_parent' => 0 ) );
		}
	}
}
