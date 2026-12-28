<?php
/**
 * Shared helpers for Eventful's MCP tools: the error format, paging,
 * permission checks, identifier lookups and value formatting.
 *
 * Every event structure is named through Ids, so the tools read The Events
 * Calendar's data in TEC mode and Eventful's own in Standalone mode.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Mcp;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mode;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Helper {

	/**
	 * Version of the result shapes, returned as meta.schema_version on every
	 * result. Bump the major version when a field is renamed, removed or
	 * changes meaning; adding a field needs no bump.
	 */
	const SCHEMA_VERSION = '1.0.0';

	/**
	 * Largest page a list tool returns.
	 */
	const MAX_PER_PAGE = 100;

	/**
	 * Warnings collected while a tool runs (a value that was adjusted).
	 *
	 * @var string[]
	 */
	private static $warnings = array();

	// ─── Results and errors ────────────────────────────────────────────────

	/**
	 * A structured error. The message is JSON, so an agent reads the same
	 * shape for every failure: {"error": {"code", "message", "fields", "details"}}.
	 *
	 * @param string $code    Machine-readable code (invalid_param, not_found, …).
	 * @param string $message Plain sentence.
	 * @param array  $details Extra data: valid choices, a next step.
	 * @param array  $fields  Parameter names the error is about.
	 * @return \WP_Error
	 */
	public static function error( $code, $message, array $details = array(), array $fields = array() ) {
		$payload = array(
			'code'    => (string) $code,
			'message' => (string) $message,
		);
		if ( $fields ) {
			$payload['fields'] = array_values( array_map( 'strval', $fields ) );
		}
		if ( $details ) {
			$payload['details'] = $details;
		}
		$json = wp_json_encode( array( 'error' => $payload ) );
		return new \WP_Error( (string) $code, $json ? $json : (string) $message, $details );
	}

	/**
	 * Note an adjusted value; returned in meta.warnings.
	 *
	 * @param string $message Plain sentence.
	 * @return void
	 */
	public static function warn( $message ) {
		self::$warnings[] = (string) $message;
	}

	/**
	 * Add meta (schema version, calendar mode, warnings) to a result.
	 *
	 * @param array $data Result.
	 * @return array
	 */
	public static function finish( array $data ) {
		$meta = isset( $data['meta'] ) && is_array( $data['meta'] ) ? $data['meta'] : array();
		$meta = array_merge(
			$meta,
			array(
				'schema_version' => self::SCHEMA_VERSION,
				'mode'           => self::mode(),
			)
		);
		if ( self::$warnings ) {
			$meta['warnings'] = self::$warnings;
		}
		self::$warnings = array();
		$data['meta']   = $meta;
		return $data;
	}

	/**
	 * Start a tool call with no warnings left over from an earlier one.
	 *
	 * @return void
	 */
	public static function reset() {
		self::$warnings = array();
	}

	// ─── Input ─────────────────────────────────────────────────────────────

	/**
	 * The tool input as an array (a call without arguments arrives as null).
	 *
	 * @param mixed $input Input.
	 * @return array
	 */
	public static function input( $input ) {
		return is_array( $input ) ? $input : array();
	}

	/**
	 * Page and page size from the input, with the size capped.
	 *
	 * @param array $in      Input.
	 * @param int   $default Default page size.
	 * @return int[] array( page, per_page )
	 */
	public static function paging( array $in, $default = 20 ) {
		$page     = isset( $in['page'] ) ? max( 1, (int) $in['page'] ) : 1;
		$per_page = isset( $in['per_page'] ) ? (int) $in['per_page'] : (int) $default;
		if ( $per_page < 1 ) {
			$per_page = (int) $default;
		}
		if ( $per_page > self::MAX_PER_PAGE ) {
			self::warn( sprintf( 'per_page %d is above the maximum; %d was used.', $per_page, self::MAX_PER_PAGE ) );
			$per_page = self::MAX_PER_PAGE;
		}
		return array( $page, $per_page );
	}

	/**
	 * The paging block of a list result.
	 *
	 * @param int $total    Matching items.
	 * @param int $page     Page.
	 * @param int $per_page Page size.
	 * @return array
	 */
	public static function page_info( $total, $page, $per_page ) {
		return array(
			'total'       => (int) $total,
			'page'        => (int) $page,
			'per_page'    => (int) $per_page,
			'total_pages' => $per_page ? (int) ceil( $total / $per_page ) : 0,
		);
	}

	/**
	 * A YYYY-MM-DD date from the input, or '' when absent.
	 *
	 * @param array  $in  Input.
	 * @param string $key Key.
	 * @return string|\WP_Error
	 */
	public static function day( array $in, $key ) {
		if ( ! isset( $in[ $key ] ) || '' === $in[ $key ] ) {
			return '';
		}
		$value = (string) $in[ $key ];
		$date  = \DateTime::createFromFormat( '!Y-m-d', $value );
		if ( ! $date || $date->format( 'Y-m-d' ) !== $value ) {
			return self::error( 'invalid_param', "{$key} must be a date as YYYY-MM-DD.", array( 'received' => $value ), array( $key ) );
		}
		return $value;
	}

	// ─── Calendar structures ───────────────────────────────────────────────

	/**
	 * The calendar mode: tec, standalone or pending (not chosen yet).
	 *
	 * @return string
	 */
	public static function mode() {
		return (string) Mode::provider();
	}

	/**
	 * Post type or taxonomy name for the active calendar.
	 *
	 * @param string $what event|venue|organizer|category|tag.
	 * @return string
	 */
	public static function name( $what ) {
		$map = array(
			'event'     => 'EVENT',
			'venue'     => 'VENUE',
			'organizer' => 'ORGANIZER',
			'category'  => 'CATEGORY',
			'tag'       => 'TAG',
		);
		return (string) Ids::get( $map[ $what ] );
	}

	/**
	 * Whether events can be read: the event post type is registered (it is
	 * not in TEC mode while The Events Calendar is inactive).
	 *
	 * @return bool
	 */
	public static function calendar_ready() {
		return post_type_exists( self::name( 'event' ) );
	}

	/**
	 * The error for a calendar whose events cannot be read.
	 *
	 * @return \WP_Error
	 */
	public static function unavailable() {
		$mode = self::mode();
		$hint = Mode::TEC === $mode
			? 'Eventful is in TEC mode and The Events Calendar is not active. Activate The Events Calendar, or switch Eventful to its own calendar under Eventful > Migration.'
			: 'The calendar is not set up yet. Choose a calendar mode under Eventful > Migration.';
		return self::error( 'calendar_unavailable', 'Events cannot be read right now. ' . $hint, array( 'mode' => $mode ) );
	}

	/**
	 * Whether the current user has a capability of a post type
	 * (`edit_posts`, `edit_others_posts`, `publish_posts`, …).
	 *
	 * @param string $what event|venue|organizer.
	 * @param string $cap  Capability key of the post type object.
	 * @return bool
	 */
	public static function can( $what, $cap = 'edit_posts' ) {
		$type = get_post_type_object( self::name( $what ) );
		if ( ! $type || ! isset( $type->cap->$cap ) ) {
			return false;
		}
		return current_user_can( $type->cap->$cap );
	}

	/**
	 * Whether the current user may see events (the events list in the admin).
	 *
	 * @return bool
	 */
	public static function can_read_events() {
		return self::can( 'event', 'edit_posts' );
	}

	/**
	 * Whether the current user may run the support diagnostics.
	 *
	 * @return bool
	 */
	public static function can_diagnose() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * The edition's view provider (layouts and settings), if it has one.
	 *
	 * @return View_Provider|null
	 */
	public static function views() {
		/**
		 * The object that reads Eventful views (layouts) and settings for MCP.
		 * Eventful and Eventful Pro each return theirs.
		 *
		 * @param View_Provider|null $provider Provider.
		 */
		$provider = apply_filters( 'eventful_mcp_view_provider', null );
		return $provider instanceof View_Provider ? $provider : null;
	}

	/**
	 * Whether the current user may read views and settings.
	 *
	 * @return bool
	 */
	public static function can_manage_views() {
		$views = self::views();
		return $views && $views->can_manage();
	}

	// ─── Lookups ───────────────────────────────────────────────────────────

	/**
	 * Resolve a term by id, slug or name.
	 *
	 * @param string     $what category|tag.
	 * @param int|string $ref  Reference.
	 * @param string     $key  Parameter name, for the error.
	 * @return int|\WP_Error Term id.
	 */
	public static function term_id( $what, $ref, $key ) {
		$tax = self::name( $what );
		if ( is_numeric( $ref ) ) {
			$term = get_term( (int) $ref, $tax );
		} else {
			$term = get_term_by( 'slug', sanitize_title( (string) $ref ), $tax );
			if ( ! $term ) {
				$term = get_term_by( 'name', (string) $ref, $tax );
			}
		}
		if ( ! $term instanceof \WP_Term ) {
			return self::error( 'invalid_param', "No event {$what} matches {$key} \"{$ref}\". Use list-event-terms to see them.", array( 'received' => $ref ), array( $key ) );
		}
		return (int) $term->term_id;
	}

	/**
	 * Resolve a venue or organizer by id or exact title.
	 *
	 * @param string     $what venue|organizer.
	 * @param int|string $ref  Reference.
	 * @param string     $key  Parameter name, for the error.
	 * @return int|\WP_Error Post id.
	 */
	public static function linked_id( $what, $ref, $key ) {
		$type = self::name( $what );
		if ( is_numeric( $ref ) ) {
			$id = (int) $ref;
			if ( $id > 0 && get_post_type( $id ) === $type ) {
				return $id;
			}
		} else {
			$found = get_posts(
				array(
					'post_type'      => $type,
					'post_status'    => 'any',
					'title'          => (string) $ref,
					'posts_per_page' => 2,
					'fields'         => 'ids',
				)
			);
			if ( 1 === count( $found ) ) {
				return (int) $found[0];
			}
			if ( count( $found ) > 1 ) {
				return self::error( 'invalid_param', "More than one {$what} is called \"{$ref}\". Pass its id instead.", array( 'ids' => array_map( 'intval', $found ) ), array( $key ) );
			}
		}
		return self::error( 'invalid_param', "No {$what} matches {$key} \"{$ref}\". Use list-{$what}s to see them.", array( 'received' => $ref ), array( $key ) );
	}

	// ─── Formatting ────────────────────────────────────────────────────────

	/**
	 * A title as plain text.
	 *
	 * @param int|\WP_Post $post Post.
	 * @return string
	 */
	public static function title( $post ) {
		return html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * HTML as plain text, cut to a length.
	 *
	 * @param string $html  HTML.
	 * @param int    $limit Characters; 0 = no limit.
	 * @return string
	 */
	public static function text( $html, $limit = 0 ) {
		$text = trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( strip_shortcodes( (string) $html ) ), ENT_QUOTES, 'UTF-8' ) ) );
		if ( $limit && function_exists( 'mb_strlen' ) && mb_strlen( $text ) > $limit ) {
			$text = rtrim( mb_substr( $text, 0, $limit ) ) . '…';
		}
		return $text;
	}

	/**
	 * A local date and time with its UTC offset (ISO 8601), or null.
	 *
	 * @param string $local    Y-m-d H:i:s in the event's time zone.
	 * @param string $timezone Time zone name; '' = the site's.
	 * @return string|null
	 */
	public static function iso( $local, $timezone = '' ) {
		if ( '' === (string) $local ) {
			return null;
		}
		try {
			$tz = '' !== (string) $timezone ? new \DateTimeZone( $timezone ) : wp_timezone();
		} catch ( \Exception $e ) {
			$tz = wp_timezone();
		}
		try {
			return ( new \DateTimeImmutable( (string) $local, $tz ) )->format( 'c' );
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/**
	 * Whether a stored flag is on ('1', 'yes', 'true', true).
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function truthy( $value ) {
		return in_array( is_string( $value ) ? strtolower( $value ) : $value, array( true, 1, '1', 'yes', 'true', 'on' ), true );
	}
}
