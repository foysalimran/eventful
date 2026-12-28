<?php
/**
 * MCP tools: get-settings, run-diagnostics and audit-events (read only).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Mcp\Tools;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mcp\Helper;
use ThemeAtelier\EventfulCore\Standalone\Admin\Diagnostics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Site_Tools {

	/**
	 * Setting keys that hold a secret (licence key, API keys, tokens). Their
	 * values never leave the site through MCP.
	 */
	const SECRET_PATTERN = '/(licen[cs]e|api_?key|secret|token|passw(or)?d|private_key)/i';

	/**
	 * Longest setting text returned, in characters (custom CSS can be long).
	 */
	const TEXT_LIMIT = 2000;

	/**
	 * Most events audit-events looks at in one call.
	 */
	const AUDIT_MAX = 2000;

	/**
	 * The checks audit-events runs, with what each means.
	 */
	const CHECKS = array(
		'no_venue'         => 'No venue (and not a virtual event)',
		'broken_venue'     => 'Linked venue is missing or in the trash',
		'broken_organizer' => 'A linked organizer is missing or in the trash',
		'no_image'         => 'No featured image (image-based layouts show a blank or placeholder)',
		'no_category'      => 'No event category (category filters and category views skip it)',
		'no_description'   => 'No description',
		'end_before_start' => 'Ends before it starts',
	);

	/**
	 * get-settings.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_settings( $input ) {
		$views = Helper::views();
		if ( ! $views ) {
			return Helper::error( 'unavailable', 'Settings cannot be read: no Eventful edition provides them. Update Eventful.' );
		}
		$in     = Helper::input( $input );
		$keys   = isset( $in['keys'] ) && is_array( $in['keys'] ) ? array_map( 'strval', $in['keys'] ) : array();
		$search = isset( $in['search'] ) ? strtolower( trim( (string) $in['search'] ) ) : '';
		$all    = $views->settings();
		ksort( $all );

		if ( $keys ) {
			$unknown = array_values( array_diff( $keys, array_keys( $all ) ) );
			if ( $unknown ) {
				return Helper::error( 'invalid_param', 'Unknown setting keys.', array( 'unknown' => $unknown, 'next_step' => 'Call get-settings without keys to see every key.' ), array( 'keys' ) );
			}
			$all = array_intersect_key( $all, array_flip( $keys ) );
		} elseif ( '' !== $search ) {
			$all = array_filter(
				$all,
				static function ( $key ) use ( $search ) {
					return false !== strpos( strtolower( (string) $key ), $search );
				},
				ARRAY_FILTER_USE_KEY
			);
		}

		$hidden = array();
		$values = self::clean( $all, '', $hidden );
		return array(
			'edition'     => $views->edition(),
			'settings'    => $values ? $values : new \stdClass(),
			'hidden_keys' => $hidden,
			'notes'       => array(
				'Keys starting with ev_ are the calendar settings (Eventful > Settings > Events); the rest are the layout settings.',
				'Secrets (licence key, API keys) are never returned: their value reads "(hidden)" when set.',
			),
		);
	}

	/**
	 * run-diagnostics.
	 *
	 * @param mixed $input Input (none).
	 * @return array
	 */
	public static function run_diagnostics( $input ) {
		unset( $input );
		return array(
			'report' => Diagnostics::report(),
			'note'   => 'The same report as Eventful > Migration > Download diagnostics. Personal data and secrets are already removed.',
		);
	}

	/**
	 * audit-events.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function audit_events( $input ) {
		if ( ! Helper::calendar_ready() ) {
			return Helper::unavailable();
		}
		$in    = Helper::input( $input );
		$scope = isset( $in['scope'] ) ? sanitize_key( (string) $in['scope'] ) : 'upcoming';
		if ( ! in_array( $scope, array( 'upcoming', 'all' ), true ) ) {
			return Helper::error( 'invalid_param', 'scope must be upcoming or all.', array( 'allowed' => array( 'upcoming', 'all' ) ), array( 'scope' ) );
		}
		$status = isset( $in['status'] ) ? sanitize_key( (string) $in['status'] ) : 'publish';
		if ( ! in_array( $status, array( 'publish', 'any' ), true ) ) {
			return Helper::error( 'invalid_param', 'status must be publish or any.', array( 'allowed' => array( 'publish', 'any' ) ), array( 'status' ) );
		}
		$examples = isset( $in['examples'] ) ? (int) $in['examples'] : 10;
		$examples = max( 0, min( 50, $examples ) );
		$only     = isset( $in['checks'] ) && is_array( $in['checks'] ) ? array_map( 'strval', $in['checks'] ) : array_keys( self::CHECKS );
		$unknown  = array_values( array_diff( $only, array_keys( self::CHECKS ) ) );
		if ( $unknown ) {
			return Helper::error( 'invalid_param', 'Unknown checks.', array( 'unknown' => $unknown, 'allowed' => array_keys( self::CHECKS ) ), array( 'checks' ) );
		}

		$args = Event_Tools::query_args(
			array(
				'when'   => 'upcoming' === $scope ? 'upcoming' : 'all',
				'status' => $status,
			)
		);
		if ( is_wp_error( $args ) ) {
			return $args;
		}
		$args['fields']         = 'ids';
		$args['posts_per_page'] = self::AUDIT_MAX;
		$args['no_found_rows']  = false;
		$query = new \WP_Query( $args );

		$report = array();
		foreach ( $only as $check ) {
			$report[ $check ] = array(
				'label'    => self::CHECKS[ $check ],
				'count'    => 0,
				'examples' => array(),
			);
		}
		foreach ( $query->posts as $id ) {
			foreach ( self::problems( (int) $id, $only ) as $check ) {
				$report[ $check ]['count']++;
				if ( count( $report[ $check ]['examples'] ) < $examples ) {
					$report[ $check ]['examples'][] = array(
						'id'       => (int) $id,
						'title'    => Helper::title( $id ),
						'start'    => (string) get_post_meta( $id, Ids::get( 'META_START' ), true ),
						'edit_url' => (string) get_edit_post_link( $id, 'raw' ),
					);
				}
			}
		}
		$total = (int) $query->found_posts;
		return array(
			'scope'     => $scope,
			'status'    => $status,
			'scanned'   => count( $query->posts ),
			'total'     => $total,
			'truncated' => $total > count( $query->posts ),
			'checks'    => $report,
			'note'      => $total > count( $query->posts ) ? sprintf( 'Only the first %d events (by start date) were checked.', self::AUDIT_MAX ) : '',
		);
	}

	/**
	 * Which checks an event fails.
	 *
	 * @param int      $id     Event id.
	 * @param string[] $checks Checks to run.
	 * @return string[]
	 */
	private static function problems( $id, array $checks ) {
		$found = array();
		$venue = (int) get_post_meta( $id, Ids::get( 'META_VENUE_ID' ), true );
		$alive = static function ( $linked ) {
			$s = get_post_status( $linked );
			return $s && 'trash' !== $s;
		};
		foreach ( $checks as $check ) {
			switch ( $check ) {
				case 'no_venue':
					$bad = ! $venue && ! Helper::truthy( get_post_meta( $id, Ids::get( 'META_IS_VIRTUAL' ), true ) );
					break;
				case 'broken_venue':
					$bad = $venue && ! $alive( $venue );
					break;
				case 'broken_organizer':
					$bad = false;
					foreach ( Event_Tools::organizer_ids( $id ) as $org ) {
						if ( ! $alive( $org ) ) {
							$bad = true;
						}
					}
					break;
				case 'no_image':
					$bad = ! has_post_thumbnail( $id );
					break;
				case 'no_category':
					$terms = wp_get_object_terms( $id, Helper::name( 'category' ), array( 'fields' => 'ids' ) );
					$bad   = ! is_wp_error( $terms ) && ! $terms;
					break;
				case 'no_description':
					$bad = '' === Helper::text( get_post_field( 'post_content', $id ) );
					break;
				case 'end_before_start':
					$start = (string) get_post_meta( $id, Ids::get( 'META_START' ), true );
					$end   = (string) get_post_meta( $id, Ids::get( 'META_END' ), true );
					$bad   = '' !== $start && '' !== $end && $end < $start;
					break;
				default:
					$bad = false;
			}
			if ( $bad ) {
				$found[] = $check;
			}
		}
		return $found;
	}

	/**
	 * Settings with secrets hidden and long texts cut.
	 *
	 * @param array  $values Values.
	 * @param string $prefix Parent key path, for hidden_keys.
	 * @param array  $hidden Hidden key paths (by reference).
	 * @return array
	 */
	private static function clean( array $values, $prefix, array &$hidden ) {
		$out = array();
		foreach ( $values as $key => $value ) {
			$path = '' === $prefix ? (string) $key : $prefix . '.' . $key;
			if ( is_string( $key ) && preg_match( self::SECRET_PATTERN, $key ) ) {
				$set          = is_array( $value ) ? (bool) array_filter( $value ) : '' !== trim( (string) $value );
				$out[ $key ]  = $set ? '(hidden)' : '';
				$hidden[]     = $path;
				continue;
			}
			if ( is_array( $value ) ) {
				$out[ $key ] = self::clean( $value, $path, $hidden );
				continue;
			}
			if ( is_string( $value ) && function_exists( 'mb_strlen' ) && mb_strlen( $value ) > self::TEXT_LIMIT ) {
				Helper::warn( sprintf( 'Setting %s is longer than %d characters and was cut.', $path, self::TEXT_LIMIT ) );
				$value = mb_substr( $value, 0, self::TEXT_LIMIT ) . '…';
			}
			$out[ $key ] = $value;
		}
		return $out;
	}
}
