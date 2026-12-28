<?php
/**
 * Recurring events in Standalone mode (The Events Calendar Pro's; D-71): the
 * rules in the event form, "this / this and following / all events" when a
 * date of a series is saved, the dates kept up to date (on save, in the trash,
 * and daily for series without an end), the series on the event page and in
 * the Events list, and Events → Recurring Events.
 *
 * In every edition since D-88 (before: Eventful Pro). The dates of any rules
 * are kept up to date everywhere; which rules can be *changed* depends on the
 * edition: Rules::is_basic() for all, the rest with Eventful Pro (full()).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Standalone\Recurring;

use ThemeAtelier\EventfulCore\Events;
use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Event_Writer;
use ThemeAtelier\EventfulCore\Standalone\Recurrence;
use ThemeAtelier\EventfulCore\Standalone\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Recurring {

	/** Daily run that makes dates as the window moves on (named when this was in Eventful Pro; sites have it scheduled). */
	const DAILY = 'eventful_pro_recurrence_extend';

	const SCOPES = array( 'this', 'upcoming', 'all' );

	/** @var array Event ID => form input, from the details save to the end of the save. */
	private static $pending = array();

	/** @var array Event ID => { scope, start }: an event form save under way, start as before it. */
	private static $saving = array();

	/** Eventful Pro up to 3.1 has this feature itself. */
	const OLD_PRO = 'ThemeAtelier\\EventfulPro\\Calendar\\Recurrence\\Recurring';

	/**
	 * @return void
	 */
	public static function init() {
		if ( class_exists( self::OLD_PRO ) ) {
			return; // Its own hooks do the same work; both would do it twice.
		}
		add_filter( 'eventful_standalone_settings_defaults', array( __CLASS__, 'defaults' ) );
		add_filter( 'eventful_standalone_settings_sanitize', array( __CLASS__, 'sanitize' ), 10, 2 );
		// After Eventful Pro's sections (10): it goes after Default Content.
		add_filter( 'eventful_standalone_settings_sections', array( __CLASS__, 'sections' ), 20 );
		add_filter( 'eventful_calendar_admin_config', array( __CLASS__, 'admin_config' ) );
		add_filter( 'eventful_standalone_event_details', array( __CLASS__, 'details' ), 10, 2 );
		add_action( 'eventful_standalone_before_event_save', array( __CLASS__, 'saving' ), 10, 2 );
		add_action( 'eventful_standalone_save_event_details', array( __CLASS__, 'remember' ), 10, 2 );
		add_action( 'eventful_standalone_event_saved', array( __CLASS__, 'saved' ), 10, 2 );
		add_filter( 'eventful_standalone_event_row', array( __CLASS__, 'row' ), 10, 2 );
		add_action( 'eventful_standalone_single_meta', array( __CLASS__, 'single' ), 5 );
		add_action( 'init', array( __CLASS__, 'late_hooks' ), 20 );
		add_action( 'wp_trash_post', array( __CLASS__, 'trashing' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'untrashed' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'deleting' ) );
		add_action( 'transition_post_status', array( __CLASS__, 'status' ), 10, 3 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
		add_action( Series_Sync::HOOK, array( Series_Sync::class, 'sync' ) );
		add_action( self::DAILY, array( __CLASS__, 'extend' ) );
		Tec_Import::init();
		// Settings read before these filters were added are read again.
		Settings::flush();
	}

	/**
	 * Whether this edition can edit every kind of rule (Eventful Pro).
	 *
	 * @return bool
	 */
	public static function full() {
		return (bool) apply_filters( 'eventful_recurrence_full', class_exists( self::OLD_PRO ) );
	}

	/**
	 * Whether rules from the form may be saved: basic ones, any with Eventful
	 * Pro, and rules sent back as they are stored (a series made with Pro, or
	 * copied from The Events Calendar Pro, keeps them).
	 *
	 * @param array $set  Rules (sanitized).
	 * @param int   $root Series root.
	 * @return bool
	 */
	private static function may_save( array $set, $root ) {
		return Rules::is_basic( $set ) || self::full() || Rules::sanitize( Recurrence::rules( $root ) ) === $set;
	}

	/**
	 * Hooks that need the post type (registered on init).
	 *
	 * @return void
	 */
	public static function late_hooks() {
		// The block editor: saving the first event updates the other dates.
		add_action( 'rest_after_insert_' . Ids::eventful( 'EVENT' ), array( __CLASS__, 'block_editor_saved' ) );
		if ( Mode::standalone_owns_data() && ! wp_next_scheduled( self::DAILY ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', self::DAILY );
		}
	}

	/* ── Settings ───────────────────────────────────────────────────────── */

	/**
	 * @param array $d Defaults.
	 * @return array
	 */
	public static function defaults( $d ) {
		$d['recurrence_months_after'] = 24;
		return $d;
	}

	/**
	 * @param array $out Sanitized.
	 * @param array $in  Raw.
	 * @return array
	 */
	public static function sanitize( $out, $in ) {
		$v                              = isset( $in['recurrence_months_after'] ) ? (int) $in['recurrence_months_after'] : 24;
		$out['recurrence_months_after'] = max( 1, min( 60, $v ) );
		return $out;
	}

	/**
	 * Events → Recurring Events (after Default Content).
	 *
	 * @param array[] $sections Sections.
	 * @return array[]
	 */
	public static function sections( $sections ) {
		$mine   = array(
			'id'     => 'events_recurring',
			'parent' => 'events',
			'title'  => __( 'Recurring Events', 'eventful' ),
			'icon'   => 'icofont-calendar',
			'fields' => array(
				array(
					'id'       => Settings::PREFIX . 'recurrence_months_after',
					'type'     => 'number',
					'title'    => __( 'Make dates in advance for (months)', 'eventful' ),
					'subtitle' => __( 'A recurring event without an end gets its dates this far ahead. New dates are added every day as time moves on.', 'eventful' ),
					'min'      => 1,
					'max'      => 60,
					'default'  => '24',
				),
			),
		);
		$out    = array();
		$placed = false;
		foreach ( $sections as $s ) {
			$out[] = $s;
			if ( isset( $s['id'] ) && 'events_defaults' === $s['id'] ) {
				$out[]  = $mine;
				$placed = true;
			}
		}
		if ( ! $placed ) {
			$out[] = $mine;
		}
		return $out;
	}

	/**
	 * @param array $config Values.
	 * @return array
	 */
	public static function admin_config( $config ) {
		$config['recurrence']     = true;
		$config['recurrenceFull'] = self::full();
		return $config;
	}

	/* ── The event form ─────────────────────────────────────────────────── */

	/**
	 * Details: `recurrence` (the series' rules) and `recurrence_info`.
	 *
	 * @param array $details Details.
	 * @param int   $id      Event.
	 * @return array
	 */
	public static function details( $details, $id ) {
		$root                    = Recurrence::root_of( $id );
		$set                     = Recurrence::rules( $root );
		$details['recurrence']   = (object) array( 'rules' => $set['rules'], 'exclusions' => $set['exclusions'] );
		$in_series               = $root !== (int) $id || ( $set['rules'] && Recurrence::occurrences( $root ) );
		$details['recurrence_info'] = (object) array(
			'root'          => $root,
			'is_occurrence' => $root !== (int) $id,
			'in_series'     => (bool) $in_series,
			'count'         => $in_series ? 1 + count( Recurrence::occurrences( $root ) ) : 0,
			'root_title'    => $root !== (int) $id ? html_entity_decode( get_the_title( $root ), ENT_QUOTES, 'UTF-8' ) : '',
			'root_start'    => (string) get_post_meta( $root, Ids::eventful( 'META_START' ), true ),
			'fixed'         => $set['rules'] && Recurrence::fixed( $root ),
			// Rules only Eventful Pro can change: shown in words, kept as they are.
			'locked'        => ! self::full() && ! Rules::is_basic( Rules::sanitize( $set ) ),
		);
		return $details;
	}

	/**
	 * An event form save starts: which dates it is for, before the status is
	 * written (see status()), and the event's start as it was.
	 *
	 * @param int   $id Event.
	 * @param array $in Input.
	 * @return void
	 */
	public static function saving( $id, $in ) {
		if ( Series_Sync::busy() ) {
			return;
		}
		self::$saving[ (int) $id ] = array(
			'scope' => isset( $in['recurrence_scope'] ) && is_string( $in['recurrence_scope'] ) ? $in['recurrence_scope'] : '',
			'start' => (string) get_post_meta( (int) $id, Ids::eventful( 'META_START' ), true ),
		);
	}

	/**
	 * Keep the input until the whole save is done (terms and image too).
	 *
	 * @param int   $id Event.
	 * @param array $in Input.
	 * @return void
	 */
	public static function remember( $id, $in ) {
		if ( ! Series_Sync::busy() ) {
			self::$pending[ (int) $id ] = (array) $in;
		}
	}

	/**
	 * The event form saved an event.
	 *
	 * @param int $id Event.
	 * @return void
	 */
	public static function saved( $id ) {
		$in = isset( self::$pending[ (int) $id ] ) ? self::$pending[ (int) $id ] : array();
		unset( self::$pending[ (int) $id ] );
		self::apply( (int) $id, $in );
		unset( self::$saving[ (int) $id ] );
	}

	/**
	 * The block editor saved an event: the first event of a series updates
	 * its other dates (a date on its own only itself).
	 *
	 * @param \WP_Post $post Event.
	 * @return void
	 */
	public static function block_editor_saved( $post ) {
		$id = (int) $post->ID;
		unset( self::$pending[ $id ] );
		if ( ! Series_Sync::busy() && Recurrence::is_root( $id ) ) {
			Series_Sync::update_all( $id );
		}
	}

	/**
	 * Apply a saved form's recurrence input.
	 *
	 * Keys: `recurrence` (rules), `recurrence_scope` (this | upcoming | all,
	 * asked when a date of a series is saved).
	 *
	 * @param int   $id Event.
	 * @param array $in Input.
	 * @return void
	 */
	public static function apply( $id, array $in ) {
		if ( Series_Sync::busy() || Ids::eventful( 'EVENT' ) !== get_post_type( $id ) ) {
			return;
		}
		$scope = isset( $in['recurrence_scope'] ) && in_array( $in['recurrence_scope'], self::SCOPES, true ) ? $in['recurrence_scope'] : '';
		$set   = array_key_exists( 'recurrence', $in ) ? Rules::sanitize( $in['recurrence'] ) : null;
		if ( null !== $set && ! self::may_save( $set, Recurrence::root_of( $id ) ) ) {
			$set = null; // The series keeps its rules; the rest of the event is saved.
		}

		if ( Recurrence::is_occurrence( $id ) ) {
			$root = Recurrence::root_of( $id );
			if ( 'this' === $scope ) {
				Series_Sync::detach( $id );
			} elseif ( 'upcoming' === $scope ) {
				Series_Sync::split( $id, $set && $set['rules'] ? $set : null );
				if ( $set && ! $set['rules'] ) {
					Series_Sync::stop( $id );
				}
			} elseif ( 'all' === $scope ) {
				self::all_from( $id, $root, $set );
			}
			return;
		}

		$was_root = Recurrence::is_root( $id );
		if ( 'this' === $scope && $was_root && Recurrence::occurrences( $id ) ) {
			Series_Sync::detach_root( $id, isset( self::$saving[ $id ] ) ? self::$saving[ $id ]['start'] : '' );
			return;
		}
		if ( null !== $set ) {
			self::set_rules( $id, $set );
		}
		if ( Recurrence::is_root( $id ) ) {
			Series_Sync::update_all( $id );
		} elseif ( $was_root ) {
			Series_Sync::sync( $id );
		}
	}

	/**
	 * "All events" saved from a date: its content and time become the
	 * series', then every date is updated.
	 *
	 * @param int        $id   Date.
	 * @param int        $root Root.
	 * @param array|null $set  Rules.
	 * @return void
	 */
	private static function all_from( $id, $root, $set ) {
		Series_Sync::quietly(
			static function () use ( $id, $root ) {
				Series_Sync::copy( $id, $root );
				$s  = (string) get_post_meta( $id, Ids::eventful( 'META_START' ), true );
				$e  = (string) get_post_meta( $id, Ids::eventful( 'META_END' ), true );
				$rs = (string) get_post_meta( $root, Ids::eventful( 'META_START' ), true );
				if ( '' !== $s && '' !== $rs ) {
					$start = substr( $rs, 0, 10 ) . substr( $s, 10 );
					$len   = max( 0, strtotime( $e . ' UTC' ) - strtotime( $s . ' UTC' ) );
					Event_Writer::save(
						$root,
						array(
							'start'    => $start,
							'end'      => gmdate( 'Y-m-d H:i:s', strtotime( $start . ' UTC' ) + $len ),
							'all_day'  => Event_Writer::truthy( get_post_meta( $id, Ids::eventful( 'META_ALL_DAY' ), true ) ),
							'timezone' => (string) get_post_meta( $id, Ids::eventful( 'META_TIMEZONE' ), true ),
						)
					);
				}
			}
		);
		if ( null !== $set ) {
			self::set_rules( $root, $set );
		}
		Series_Sync::update_all( $root );
	}

	/**
	 * Save rules from the form: changed rules make the dates again from the
	 * rules (a series with fixed dates follows its rules from then on).
	 *
	 * @param int   $id  Root.
	 * @param array $set Rules (sanitized).
	 * @return void
	 */
	private static function set_rules( $id, array $set ) {
		if ( Recurrence::fixed( $id ) && Rules::sanitize( Recurrence::rules( $id ) ) !== $set ) {
			Recurrence::set_fixed( $id, false );
		}
		Recurrence::set_rules( $id, $set );
	}

	/* ── Trash, delete, status ──────────────────────────────────────────── */

	/**
	 * Trashing the first event trashes the series; trashing another date
	 * takes it out of the series (it is not made again).
	 *
	 * @param int $id Post.
	 * @return void
	 */
	public static function trashing( $id ) {
		if ( Series_Sync::busy() || Ids::eventful( 'EVENT' ) !== get_post_type( $id ) ) {
			return;
		}
		if ( Recurrence::is_occurrence( $id ) ) {
			Series_Sync::detach( $id );
			return;
		}
		if ( Recurrence::is_root( $id ) ) {
			Series_Sync::quietly(
				static function () use ( $id ) {
					foreach ( Recurrence::occurrences( $id ) as $o ) {
						wp_trash_post( $o );
					}
				}
			);
		}
	}

	/**
	 * Restoring the first event restores its dates.
	 *
	 * @param int $id Post.
	 * @return void
	 */
	public static function untrashed( $id ) {
		if ( Series_Sync::busy() || ! Recurrence::is_root( $id ) ) {
			return;
		}
		Series_Sync::quietly(
			static function () use ( $id ) {
				foreach ( Recurrence::occurrences( $id, array( 'trash' ) ) as $o ) {
					wp_untrash_post( $o );
				}
			}
		);
		Series_Sync::update_all( $id );
	}

	/**
	 * Deleting the first event for good deletes its dates.
	 *
	 * @param int $id Post.
	 * @return void
	 */
	public static function deleting( $id ) {
		if ( Series_Sync::busy() || ! Recurrence::is_root( $id ) ) {
			return;
		}
		Series_Sync::quietly(
			static function () use ( $id ) {
				foreach ( Recurrence::occurrences( $id, array( 'publish', 'future', 'draft', 'pending', 'private', 'trash' ) ) as $o ) {
					wp_delete_post( $o, true );
				}
			}
		);
	}

	/**
	 * Publishing (or unpublishing) the first event does the same to its
	 * dates (the trash is handled above). Not when the event form saves only
	 * the first date ("this event"): it then leaves the series.
	 *
	 * @param string   $new  New status.
	 * @param string   $old  Old status.
	 * @param \WP_Post $post Post.
	 * @return void
	 */
	public static function status( $new, $old, $post ) {
		if ( $new === $old || 'trash' === $new || 'trash' === $old || Series_Sync::busy() || Ids::eventful( 'EVENT' ) !== $post->post_type || ! Recurrence::is_root( $post->ID ) ) {
			return;
		}
		if ( isset( self::$saving[ $post->ID ] ) && 'this' === self::$saving[ $post->ID ]['scope'] ) {
			return;
		}
		Series_Sync::quietly(
			static function () use ( $post, $new ) {
				foreach ( Recurrence::occurrences( $post->ID ) as $o ) {
					if ( get_post_status( $o ) !== $new ) {
						wp_update_post( array( 'ID' => $o, 'post_status' => $new ) );
					}
				}
			}
		);
	}

	/**
	 * Daily: series without an end get the dates the window now reaches.
	 *
	 * @return void
	 */
	public static function extend() {
		if ( ! Mode::standalone_owns_data() ) {
			return;
		}
		$roots = get_posts(
			array(
				'post_type'        => Ids::eventful( 'EVENT' ),
				'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
				'posts_per_page'   => 500,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => true,
				'meta_key'         => Recurrence::META_RULES, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- the series.
			)
		);
		foreach ( $roots as $root ) {
			Series_Sync::sync( (int) $root );
		}
	}

	/* ── REST: preview ──────────────────────────────────────────────────── */

	/**
	 * @return void
	 */
	public static function routes() {
		if ( ! Mode::standalone_owns_data() ) {
			return;
		}
		register_rest_route(
			'eventful/v1',
			'/admin/recurrence/preview',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'preview' ),
				'permission_callback' => static function () {
					$obj = get_post_type_object( Ids::eventful( 'EVENT' ) );
					return $obj && current_user_can( $obj->cap->edit_posts );
				},
			)
		);
	}

	/**
	 * The rules in words and the dates they make, for the form.
	 *
	 * @param \WP_REST_Request $r recurrence, start (Y-m-d H:i), end, all_day.
	 * @return array
	 */
	public static function preview( $r ) {
		$set   = Rules::sanitize( $r->get_param( 'recurrence' ) );
		$start = preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', (string) $r->get_param( 'start' ) ) ? $r->get_param( 'start' ) . ':00' : current_time( 'Y-m-d' ) . ' 08:00:00';
		$end   = preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', (string) $r->get_param( 'end' ) ) ? $r->get_param( 'end' ) . ':00' : $start;
		$end   = $end < $start ? $start : $end;
		$until = Series_Sync::until( substr( $start, 0, 10 ) );
		$dates = Rules::dates( $set, $start, $end, $until );
		$all   = (bool) $r->get_param( 'all_day' );
		$label = static function ( $s ) use ( $all ) {
			return date_i18n( 'D, ' . get_option( 'date_format' ) . ( $all ? '' : ' ' . get_option( 'time_format' ) ), strtotime( $s . ' UTC' ) );
		};
		$words = static function ( $list, $out = false ) use ( $start ) {
			return array_values(
				array_filter(
					array_map(
						static function ( $rule ) use ( $start, $out ) {
							return Rules::describe( $rule, $start, $out );
						},
						$list
					)
				)
			);
		};
		return array(
			'rules'      => $words( $set['rules'] ),
			'exclusions' => $words( $set['exclusions'], true ),
			'count'      => $set['rules'] ? 1 + count( $dates ) : 0,
			'first'      => array_map( $label, array_merge( array( $start ), array_column( array_slice( $dates, 0, 5 ), 0 ) ) ),
			'last'       => $dates ? $label( $dates[ count( $dates ) - 1 ][0] ) : '',
			'until'      => date_i18n( (string) get_option( 'date_format' ), strtotime( $until . ' UTC' ) ),
			'capped'     => count( $dates ) >= Rules::MAX - 1,
		);
	}

	/* ── Front end and the Events list ──────────────────────────────────── */

	/**
	 * "Recurring" in the Events list.
	 *
	 * @param array    $row Row.
	 * @param \WP_Post $p   Event.
	 * @return array
	 */
	public static function row( $row, $p ) {
		if ( Recurrence::is_occurrence( $p->ID ) || Recurrence::is_root( $p->ID ) ) {
			$row['badges']   = isset( $row['badges'] ) ? (array) $row['badges'] : array();
			$row['badges'][] = array( 'recurring', __( 'Recurring', 'eventful' ) );
		}
		return $row;
	}

	/**
	 * The series on the event page: its rules and its next dates.
	 *
	 * @param int $id Event.
	 * @return void
	 */
	public static function single( $id ) {
		$root = Recurrence::root_of( $id );
		$set  = Recurrence::rules( $root );
		if ( ! $set['rules'] ) {
			return;
		}
		$start = (string) get_post_meta( $root, Ids::eventful( 'META_START' ), true );
		$now   = current_time( 'mysql' );
		$next  = array();
		foreach ( array_merge( array( $root ), Recurrence::occurrences( $root, array( 'publish' ) ) ) as $o ) {
			if ( (int) $o !== (int) $id && 'publish' === get_post_status( $o ) && (string) get_post_meta( $o, Ids::eventful( 'META_END' ), true ) >= $now ) {
				$next[] = (int) $o;
			}
		}
		$total = count( $next );
		$next  = array_slice( $next, 0, 5 );
		$words = array_filter(
			array_map(
				static function ( $r ) use ( $start ) {
					return Rules::describe( $r, $start );
				},
				$set['rules']
			)
		);
		?>
		<section class="eventful-single__recurrence">
			<h2><?php esc_html_e( 'Recurring event', 'eventful' ); ?></h2>
			<?php if ( ! Recurrence::fixed( $root ) ) : // Fixed dates: the rules don't describe them exactly. ?>
				<p class="eventful-single__recurrence-rule"><?php echo esc_html( implode( '; ', $words ) ); ?></p>
			<?php endif; ?>
			<?php if ( $next ) : ?>
				<p class="eventful-single__recurrence-next"><strong><?php esc_html_e( 'Other dates', 'eventful' ); ?></strong></p>
				<ul class="eventful-single__recurrence-dates">
					<?php foreach ( $next as $o ) : ?>
						<li><a href="<?php echo esc_url( get_permalink( $o ) ); ?>"><?php echo esc_html( (string) Events::start_date( $o, ! Event_Writer::truthy( get_post_meta( $o, Ids::eventful( 'META_ALL_DAY' ), true ) ) ) ); ?></a></li>
					<?php endforeach; ?>
				</ul>
				<?php if ( $total > count( $next ) ) : ?>
					<?php /* translators: %d: number of other upcoming dates not listed. */ ?>
					<p class="eventful-single__recurrence-more"><?php echo esc_html( sprintf( _n( 'and %d more date', 'and %d more dates', $total - count( $next ), 'eventful' ), $total - count( $next ) ) ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
		</section>
		<?php
	}
}
