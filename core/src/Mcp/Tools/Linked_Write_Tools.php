<?php
/**
 * MCP write tools: upsert-venue, upsert-organizer and upsert-event-term.
 *
 * Standalone writes go through Records_Rest (the admin's venue, organizer and
 * term screens); TEC writes through The Events Calendar's ORM
 * (tribe_venues(), tribe_organizers()) and WordPress's term functions.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Mcp\Tools;

use ThemeAtelier\EventfulCore\Ids;
use ThemeAtelier\EventfulCore\Mcp\Helper;
use ThemeAtelier\EventfulCore\Mode;
use ThemeAtelier\EventfulCore\Standalone\Admin\Rest\Records_Rest;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Linked_Write_Tools {

	/**
	 * Fields per kind: input key => [ type, TEC ORM alias ].
	 */
	const FIELDS = array(
		'venue'     => array(
			'address'        => array( 'text', 'address' ),
			'city'           => array( 'text', 'city' ),
			'state_province' => array( 'text', 'state_province' ),
			'zip'            => array( 'text', 'zip' ),
			'country'        => array( 'text', 'country' ),
			'phone'          => array( 'text', 'phone' ),
			'website'        => array( 'url', 'website' ),
		),
		'organizer' => array(
			'email'   => array( 'email', 'email' ),
			'phone'   => array( 'text', 'phone' ),
			'website' => array( 'url', 'website' ),
		),
	);

	/**
	 * Statuses a venue or organizer may get.
	 */
	const STATUSES = array( 'publish', 'draft', 'pending', 'private' );

	/**
	 * upsert-venue.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function upsert_venue( $input ) {
		return self::upsert( 'venue', Helper::input( $input ) );
	}

	/**
	 * upsert-organizer.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function upsert_organizer( $input ) {
		return self::upsert( 'organizer', Helper::input( $input ) );
	}

	/**
	 * Create or update a venue or organizer.
	 *
	 * @param string $kind venue|organizer.
	 * @param array  $in   Input.
	 * @return array|\WP_Error
	 */
	private static function upsert( $kind, array $in ) {
		if ( ! Helper::calendar_ready() ) {
			return Helper::unavailable();
		}
		$key = $kind . '_id';
		$id  = isset( $in[ $key ] ) ? (int) $in[ $key ] : 0;
		$dry = ! empty( $in['dry_run'] );

		if ( $id ) {
			$post = get_post( $id );
			if ( ! $post || Helper::name( $kind ) !== $post->post_type || 'trash' === $post->post_status ) {
				return Helper::error( 'not_found', "No {$kind} has this id. Use list-{$kind}s; leave {$key} out to create one.", array( $key => $id ), array( $key ) );
			}
			if ( ! current_user_can( 'edit_post', $id ) ) {
				return Helper::error( 'forbidden', "You cannot edit this {$kind}." );
			}
		} elseif ( ! Helper::can( $kind, 'edit_posts' ) ) {
			return Helper::error( 'forbidden', "You cannot create {$kind}s." );
		}

		$changes = array();
		if ( array_key_exists( 'title', $in ) ) {
			$title = trim( sanitize_text_field( (string) $in['title'] ) );
			if ( '' === $title ) {
				return Helper::error( 'invalid_param', 'title cannot be empty.', array(), array( 'title' ) );
			}
			$changes['title'] = $title;
		} elseif ( ! $id ) {
			return Helper::error( 'invalid_param', "A new {$kind} needs a title.", array(), array( 'title' ) );
		}
		if ( ! $id && isset( $changes['title'] ) ) {
			$same = get_posts( array( 'post_type' => Helper::name( $kind ), 'post_status' => 'any', 'title' => $changes['title'], 'fields' => 'ids', 'posts_per_page' => 1 ) );
			if ( $same ) {
				return Helper::error( 'already_exists', "A {$kind} called \"{$changes['title']}\" already exists. Update it with {$key}, or choose another title.", array( $key => (int) $same[0] ), array( 'title' ) );
			}
		}
		if ( array_key_exists( 'description', $in ) ) {
			$changes['description'] = wp_kses_post( (string) $in['description'] );
		}
		if ( array_key_exists( 'status', $in ) ) {
			$status = sanitize_key( (string) $in['status'] );
			if ( ! in_array( $status, self::STATUSES, true ) ) {
				return Helper::error( 'invalid_param', 'Unknown status.', array( 'allowed' => self::STATUSES ), array( 'status' ) );
			}
			$changes['status'] = $status;
		} elseif ( ! $id ) {
			$changes['status'] = 'publish';
		}
		if ( isset( $changes['status'] ) && in_array( $changes['status'], array( 'publish', 'private' ), true ) && ! Helper::can( $kind, 'publish_posts' ) ) {
			if ( array_key_exists( 'status', $in ) ) {
				return Helper::error( 'forbidden', "You cannot publish {$kind}s. Use status draft or pending.", array( 'allowed' => array( 'draft', 'pending' ) ), array( 'status' ) );
			}
			$changes['status'] = 'pending';
			Helper::warn( "You cannot publish {$kind}s: it is saved as pending." );
		}
		foreach ( self::FIELDS[ $kind ] as $field => $spec ) {
			if ( ! array_key_exists( $field, $in ) ) {
				continue;
			}
			$value = trim( (string) $in[ $field ] );
			if ( 'email' === $spec[0] && '' !== $value && ! is_email( $value ) ) {
				return Helper::error( 'invalid_param', "{$field} is not a valid email address.", array( 'received' => $value ), array( $field ) );
			}
			if ( 'url' === $spec[0] && '' !== $value && ! preg_match( '#^https?://#i', $value ) ) {
				return Helper::error( 'invalid_param', "{$field} must be a full address starting with http:// or https://.", array( 'received' => $value ), array( $field ) );
			}
			$changes[ $field ] = 'email' === $spec[0] ? sanitize_email( $value ) : ( 'url' === $spec[0] ? esc_url_raw( $value ) : sanitize_text_field( $value ) );
		}
		if ( $id && ! $changes ) {
			return Helper::error( 'invalid_param', 'Nothing to change: send at least one field.', array( 'allowed' => array_merge( array( 'title', 'description', 'status' ), array_keys( self::FIELDS[ $kind ] ) ) ) );
		}

		if ( $dry ) {
			return array(
				'dry_run' => true,
				'action'  => $id ? 'update' : 'create',
				$key      => $id ? $id : null,
				'changes' => $changes,
				'note'    => 'Nothing was saved. Call again without dry_run to save.',
			);
		}

		$saved = Mode::TEC === Helper::mode() ? self::write_tec( $kind, $id, $changes ) : self::write_standalone( $kind, $id, $changes );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		clean_post_cache( $saved );
		return array(
			'action'  => $id ? 'updated' : 'created',
			$kind     => 'venue' === $kind ? Event_Tools::venue( $saved ) : Event_Tools::organizer( $saved ),
			'changes' => $changes,
		);
	}

	/**
	 * Standalone: Records_Rest, as the admin's venue and organizer screens.
	 *
	 * @param string $kind    venue|organizer.
	 * @param int    $id      Post id (0 = new).
	 * @param array  $changes Changes.
	 * @return int|\WP_Error
	 */
	private static function write_standalone( $kind, $id, array $changes ) {
		$req = new \WP_REST_Request( $id ? 'PUT' : 'POST' );
		if ( isset( $changes['title'] ) ) {
			$req->set_param( 'title', $changes['title'] );
		}
		if ( isset( $changes['status'] ) ) {
			$req->set_param( 'status', $changes['status'] );
		}
		if ( array_key_exists( 'description', $changes ) ) {
			$req->set_param( 'content', $changes['description'] );
		}
		$fields = array();
		foreach ( self::FIELDS[ $kind ] as $field => $spec ) {
			if ( array_key_exists( $field, $changes ) ) {
				// Records names the venue website "url".
				$fields[ 'venue' === $kind && 'website' === $field ? 'url' : $field ] = $changes[ $field ];
			}
		}
		if ( $fields ) {
			$req->set_param( 'fields', $fields );
		}
		$result = $id ? Records_Rest::update( $kind, $id, $req ) : Records_Rest::create( $kind, $req );
		if ( is_wp_error( $result ) ) {
			return Helper::error( 'invalid_param', wp_strip_all_tags( $result->get_error_message() ), array( 'code' => $result->get_error_code() ) );
		}
		return (int) $result['id'];
	}

	/**
	 * TEC: The Events Calendar's ORM.
	 *
	 * @param string $kind    venue|organizer.
	 * @param int    $id      Post id (0 = new).
	 * @param array  $changes Changes.
	 * @return int|\WP_Error
	 */
	private static function write_tec( $kind, $id, array $changes ) {
		$repo = 'venue' === $kind ? 'tribe_venues' : 'tribe_organizers';
		if ( ! function_exists( $repo ) ) {
			return Helper::unavailable();
		}
		$args = array();
		foreach ( array( 'title' => 'title', 'description' => 'content', 'status' => 'status' ) as $from => $to ) {
			if ( array_key_exists( $from, $changes ) ) {
				$args[ $to ] = $changes[ $from ];
			}
		}
		$empty = array();
		foreach ( self::FIELDS[ $kind ] as $field => $spec ) {
			if ( ! array_key_exists( $field, $changes ) ) {
				continue;
			}
			if ( '' === $changes[ $field ] ) {
				$empty[] = $field;
				continue;
			}
			$args[ $spec[1] ] = $changes[ $field ];
		}
		if ( 'venue' === $kind && isset( $args['state_province'] ) ) {
			// TEC's venue form keeps the state (US) or province (elsewhere) as well.
			$country = isset( $changes['country'] ) ? $changes['country'] : ( $id ? (string) get_post_meta( $id, Ids::get( 'VENUE_COUNTRY' ), true ) : '' );
			$us      = in_array( strtolower( $country ), array( 'united states', 'us', 'usa' ), true );
			$args[ $us ? 'state' : 'province' ] = $args['state_province'];
		}

		if ( $id ) {
			if ( $args ) {
				$done = $repo()->in( array( $id ) )->by( 'post_status', self::STATUSES )->set_args( $args )->save();
				if ( empty( $done[ $id ] ) ) {
					return Helper::error( 'write_failed', "The Events Calendar did not save the {$kind}.", array( $kind . '_id' => $id ) );
				}
			}
		} else {
			$post = $repo()->set_args( $args )->create();
			if ( ! $post instanceof \WP_Post ) {
				return Helper::error( 'write_failed', "The Events Calendar did not create the {$kind}." );
			}
			$id = (int) $post->ID;
		}

		// A field sent empty is cleared (the ORM skips empty values).
		$names = array(
			'venue'     => array( 'address' => 'VENUE_ADDRESS', 'city' => 'VENUE_CITY', 'state_province' => 'VENUE_STATE_PROVINCE', 'zip' => 'VENUE_ZIP', 'country' => 'VENUE_COUNTRY', 'phone' => 'VENUE_PHONE', 'website' => 'VENUE_URL' ),
			'organizer' => array( 'email' => 'ORGANIZER_EMAIL', 'phone' => 'ORGANIZER_PHONE', 'website' => 'ORGANIZER_WEBSITE' ),
		);
		foreach ( $empty as $field ) {
			delete_post_meta( $id, Ids::get( $names[ $kind ][ $field ] ) );
		}
		return $id;
	}

	/**
	 * upsert-event-term.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function upsert_event_term( $input ) {
		if ( ! Helper::calendar_ready() ) {
			return Helper::unavailable();
		}
		$in   = Helper::input( $input );
		$what = isset( $in['taxonomy'] ) ? sanitize_key( (string) $in['taxonomy'] ) : 'category';
		if ( ! in_array( $what, array( 'category', 'tag' ), true ) ) {
			return Helper::error( 'invalid_param', 'taxonomy must be category or tag.', array( 'allowed' => array( 'category', 'tag' ) ), array( 'taxonomy' ) );
		}
		$tax = Helper::name( $what );
		$obj = get_taxonomy( $tax );
		$id  = isset( $in['term_id'] ) ? (int) $in['term_id'] : 0;
		$dry = ! empty( $in['dry_run'] );
		// WordPress's own term screens and REST routes use edit_terms for both.
		if ( ! $obj || ! current_user_can( $obj->cap->edit_terms ) ) {
			return Helper::error( 'forbidden', "You cannot manage event {$what}s." );
		}

		$args = array();
		$name = array_key_exists( 'name', $in ) ? trim( sanitize_text_field( (string) $in['name'] ) ) : null;
		if ( null !== $name && '' === $name ) {
			return Helper::error( 'invalid_param', 'name cannot be empty.', array(), array( 'name' ) );
		}
		if ( array_key_exists( 'slug', $in ) ) {
			$args['slug'] = sanitize_title( (string) $in['slug'] );
		}
		if ( array_key_exists( 'description', $in ) ) {
			$args['description'] = sanitize_textarea_field( (string) $in['description'] );
		}
		if ( array_key_exists( 'parent', $in ) ) {
			if ( 'tag' === $what ) {
				return Helper::error( 'invalid_param', 'Tags have no parent.', array(), array( 'parent' ) );
			}
			$parent = 0;
			if ( ! empty( $in['parent'] ) ) {
				$parent = Helper::term_id( 'category', $in['parent'], 'parent' );
				if ( is_wp_error( $parent ) ) {
					return $parent;
				}
			}
			if ( $id && $parent === $id ) {
				return Helper::error( 'invalid_param', 'A category cannot be its own parent.', array(), array( 'parent' ) );
			}
			$args['parent'] = $parent;
		}

		if ( $id ) {
			$term = get_term( $id, $tax );
			if ( ! $term instanceof \WP_Term ) {
				return Helper::error( 'not_found', "No event {$what} has this id. Use list-event-terms; leave term_id out to create one.", array( 'term_id' => $id ), array( 'term_id' ) );
			}
			if ( null !== $name ) {
				$args['name'] = $name;
			}
			if ( ! $args ) {
				return Helper::error( 'invalid_param', 'Nothing to change: send name, slug, description or parent.' );
			}
			if ( 'tag' === $what ) {
				Helper::warn( 'Tags are shared with blog posts: the change shows on posts with this tag too.' );
			}
		} else {
			if ( null === $name ) {
				return Helper::error( 'invalid_param', "A new {$what} needs a name.", array(), array( 'name' ) );
			}
			$exists = term_exists( $name, $tax );
			if ( $exists ) {
				return Helper::error( 'already_exists', "An event {$what} called \"{$name}\" already exists.", array( 'term_id' => (int) ( is_array( $exists ) ? $exists['term_id'] : $exists ) ), array( 'name' ) );
			}
		}

		if ( $dry ) {
			return array(
				'dry_run'  => true,
				'action'   => $id ? 'update' : 'create',
				'taxonomy' => $what,
				'term_id'  => $id ? $id : null,
				'changes'  => $id ? $args : array_merge( array( 'name' => $name ), $args ),
				'note'     => 'Nothing was saved. Call again without dry_run to save.',
			);
		}

		if ( Mode::STANDALONE === Helper::mode() ) {
			$req = new \WP_REST_Request( 'POST' );
			if ( null !== $name ) {
				$req->set_param( 'name', $name );
			}
			foreach ( $args as $k => $v ) {
				if ( 'name' !== $k ) {
					$req->set_param( $k, $v );
				}
			}
			$res = Records_Rest::save_term( $tax, $id, $req );
			if ( is_wp_error( $res ) ) {
				return Helper::error( 'invalid_param', wp_strip_all_tags( $res->get_error_message() ) );
			}
			$term_id = (int) $res['id'];
		} else {
			$res = $id ? wp_update_term( $id, $tax, $args ) : wp_insert_term( $name, $tax, $args );
			if ( is_wp_error( $res ) ) {
				return Helper::error( 'invalid_param', wp_strip_all_tags( $res->get_error_message() ) );
			}
			$term_id = (int) $res['term_id'];
		}
		$term = get_term( $term_id, $tax );
		return array(
			'action'   => $id ? 'updated' : 'created',
			'taxonomy' => $what,
			'term'     => array(
				'id'          => (int) $term->term_id,
				'name'        => $term->name,
				'slug'        => $term->slug,
				'parent'      => (int) $term->parent,
				'description' => $term->description,
			),
		);
	}
}
