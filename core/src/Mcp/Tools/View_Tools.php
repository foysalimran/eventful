<?php
/**
 * MCP tools: list-views, get-view and get-view-schema (read only).
 *
 * A view (also called a layout) is a saved `[eventful id="…"]` shortcode:
 * which events to show and how. The edition's View_Provider reads them; these
 * tools shape the result for an agent and keep it small.
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Mcp\Tools;

use ThemeAtelier\EventfulCore\Mcp\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class View_Tools {

	/**
	 * Statuses a view list may ask for.
	 */
	const STATUSES = array( 'publish', 'draft', 'pending', 'private', 'any' );

	/**
	 * Field types that only display text in the editor and hold no value.
	 */
	const DISPLAY_ONLY = array( 'subheading', 'notice', 'heading', 'content', 'submessage' );

	/**
	 * list-views.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function list_views( $input ) {
		$views = Helper::views();
		if ( ! $views ) {
			return self::no_provider();
		}
		$in = Helper::input( $input );
		list( $page, $per_page ) = Helper::paging( $in );
		$status = isset( $in['status'] ) ? sanitize_key( (string) $in['status'] ) : 'any';
		if ( ! in_array( $status, self::STATUSES, true ) ) {
			return Helper::error( 'invalid_param', 'Unknown status.', array( 'allowed' => self::STATUSES ), array( 'status' ) );
		}
		$found = $views->list_views(
			array(
				'search'   => isset( $in['search'] ) ? sanitize_text_field( (string) $in['search'] ) : '',
				'status'   => $status,
				'page'     => $page,
				'per_page' => $per_page,
			)
		);
		return array_merge(
			array(
				'edition' => $views->edition(),
				'items'   => $found['items'],
			),
			Helper::page_info( $found['total'], $page, $per_page )
		);
	}

	/**
	 * get-view.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_view( $input ) {
		$views = Helper::views();
		if ( ! $views ) {
			return self::no_provider();
		}
		$in   = Helper::input( $input );
		$id   = isset( $in['view_id'] ) ? (int) $in['view_id'] : 0;
		$view = $id ? $views->get_view( $id ) : null;
		if ( ! $view ) {
			return Helper::error( 'not_found', 'No view has this id. Use list-views to find one.', array( 'view_id' => $id ), array( 'view_id' ) );
		}
		$all = ! empty( $in['include_defaults'] );
		$out = array(
			'view'      => $view['post'],
			'shortcode' => $view['shortcode'],
			'edition'   => $views->edition(),
		);
		foreach ( array( 'layouts', 'options' ) as $part ) {
			$out[ $part ] = $all
				? array_merge( $view[ $part . '_defaults' ], $view[ $part ] )
				: self::changed( $view[ $part ], $view[ $part . '_defaults' ] );
		}
		$out['values'] = $all ? 'all' : 'changed_from_defaults';
		if ( ! $all ) {
			$out['note'] = 'layouts and options list only the values that differ from the defaults. Pass include_defaults: true for every value; get-view-schema explains each field.';
		}
		return $out;
	}

	/**
	 * get-view-schema.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function get_view_schema( $input ) {
		$views = Helper::views();
		if ( ! $views ) {
			return self::no_provider();
		}
		$in   = Helper::input( $input );
		$part = isset( $in['part'] ) ? sanitize_key( (string) $in['part'] ) : 'options';
		if ( ! in_array( $part, array( 'layouts', 'options' ), true ) ) {
			return Helper::error( 'invalid_param', 'part must be layouts or options.', array( 'allowed' => array( 'layouts', 'options' ) ), array( 'part' ) );
		}
		$tabs   = $views->view_fields( $part );
		$tab_id = isset( $in['tab'] ) ? sanitize_key( (string) $in['tab'] ) : '';
		$search = isset( $in['search'] ) ? strtolower( trim( (string) $in['search'] ) ) : '';

		$index = array();
		foreach ( $tabs as $tab ) {
			$index[] = array(
				'id'     => (string) $tab['id'],
				'title'  => (string) $tab['title'],
				'fields' => count( self::compact_fields( $tab['fields'] ) ),
			);
		}

		// The options schema is large: without a tab or a search, return the tab list only.
		if ( 'options' === $part && '' === $tab_id && '' === $search ) {
			return array(
				'part'     => $part,
				'edition'  => $views->edition(),
				'tabs'     => $index,
				'next_step' => 'Call again with tab (one of the ids above) or search (words in a field id or title) to get the fields.',
			);
		}

		$out_tabs = array();
		foreach ( $tabs as $tab ) {
			if ( '' !== $tab_id && $tab_id !== (string) $tab['id'] ) {
				continue;
			}
			$fields = self::compact_fields( $tab['fields'] );
			if ( '' !== $search ) {
				$fields = self::search_fields( $fields, $search );
			}
			if ( $fields ) {
				$out_tabs[] = array(
					'id'     => (string) $tab['id'],
					'title'  => (string) $tab['title'],
					'fields' => $fields,
				);
			}
		}
		if ( '' !== $tab_id && ! $out_tabs && '' === $search ) {
			return Helper::error( 'invalid_param', 'No tab has this id.', array( 'tabs' => wp_list_pluck( $index, 'id' ) ), array( 'tab' ) );
		}
		return array(
			'part'    => $part,
			'edition' => $views->edition(),
			'tabs'    => $out_tabs,
			'notes'   => array(
				'pro: true marks a field only Eventful Pro saves, and a choice ending in "(Pro)" needs Eventful Pro; Eventful Free ignores them.',
				'depends_on lists conditions (field, operator, value) under which the editor shows a field; a hidden field keeps its value but has no effect.',
				'children are stored nested under the parent field id.',
				'units lists the units of a size; send one as unit, e.g. {"all":"16","unit":"px"}. Without a unit, the unit of the default is used, or else px.',
			),
		);
	}

	/**
	 * Values that differ from the defaults (and keys the defaults do not have).
	 *
	 * @param array $values   Saved values.
	 * @param array $defaults Defaults.
	 * @return array|object An empty result is an object, so it reads {} in JSON.
	 */
	private static function changed( array $values, array $defaults ) {
		$out = array();
		foreach ( $values as $key => $value ) {
			if ( ! array_key_exists( $key, $defaults ) || $defaults[ $key ] != $value ) { // phpcs:ignore Universal.Operators.StrictComparisons -- stored values mix '1' and 1.
				$out[ $key ] = $value;
			}
		}
		return $out ? $out : new \stdClass();
	}

	/**
	 * Fields as an agent needs them: id, type, title, default, options,
	 * whether Pro is needed, when the field shows, and child fields.
	 *
	 * @param array $fields Normalized fields.
	 * @return array
	 */
	public static function compact_fields( array $fields ) {
		$out = array();
		foreach ( $fields as $f ) {
			if ( ! is_array( $f ) ) {
				continue;
			}
			$type = isset( $f['type'] ) ? (string) $f['type'] : '';
			$kids = self::children( $f );
			if ( in_array( $type, self::DISPLAY_ONLY, true ) || ( empty( $f['id'] ) && ! $kids ) ) {
				continue;
			}
			if ( self::is_wrapper( $f ) ) {
				// A wrapper with no value of its own: its fields stand at this level.
				foreach ( $kids as $kid ) {
					$out[] = $kid;
				}
				continue;
			}
			$row = array(
				'id'    => (string) $f['id'],
				'type'  => $type,
				'title' => isset( $f['title'] ) && is_string( $f['title'] ) ? Helper::text( $f['title'] ) : '',
			);
			if ( ! empty( $f['subtitle'] ) && is_string( $f['subtitle'] ) ) {
				$row['help'] = Helper::text( $f['subtitle'], 200 );
			}
			if ( array_key_exists( 'default', $f ) ) {
				$row['default'] = $f['default'];
			}
			$options = isset( $f['options'] ) ? self::options( $f['options'] ) : array();
			if ( $options ) {
				$row['options'] = $options;
			}
			if ( ! empty( $f['multiple'] ) ) {
				$row['multiple'] = true;
			}
			foreach ( array( 'min', 'max', 'step', 'unit' ) as $k ) {
				if ( isset( $f[ $k ] ) && is_scalar( $f[ $k ] ) ) {
					$row[ $k ] = $f[ $k ];
				}
			}
			$units = self::units( $f );
			if ( $units ) {
				$row['units'] = $units;
			}
			if ( ! empty( $f['pro_only'] ) ) {
				$row['pro'] = true;
			}
			if ( ! empty( $f['dependency'] ) ) {
				$row['depends_on'] = $f['dependency'];
			}
			if ( $kids ) {
				$row['children'] = $kids;
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * Whether a field only groups other fields on the screen and has no value
	 * of its own, so its fields are stored one level up. True for a group
	 * without an id and for the editor's tab strips (section_tab), which have
	 * an id in Eventful Pro but store nothing under it.
	 *
	 * @param array $f Normalized field.
	 * @return bool
	 */
	public static function is_wrapper( array $f ) {
		return empty( $f['id'] ) || ( isset( $f['type'] ) && 'section_tab' === $f['type'] );
	}

	/**
	 * The units a size field accepts, e.g. px and %. Empty when the field has
	 * none, or when the editor only shows labels such as "Words (Pro)", which
	 * are not values a view can use.
	 *
	 * @param array $f Normalized field.
	 * @return string[]
	 */
	public static function units( array $f ) {
		if ( empty( $f['units'] ) ) {
			return array();
		}
		$units = array_values( array_map( 'strval', array_filter( (array) $f['units'], 'is_scalar' ) ) );
		foreach ( $units as $unit ) {
			if ( false !== strpos( $unit, '(Pro)' ) ) {
				return array();
			}
		}
		return $units;
	}

	/**
	 * Child fields of a container field (fieldset, accordion, tabs, sortable).
	 *
	 * @param array $f Field.
	 * @return array
	 */
	private static function children( array $f ) {
		$kids = array();
		if ( ! empty( $f['fields'] ) && is_array( $f['fields'] ) ) {
			$kids = array_merge( $kids, self::compact_fields( $f['fields'] ) );
		}
		foreach ( array( 'tabs', 'accordions' ) as $k ) {
			if ( empty( $f[ $k ] ) || ! is_array( $f[ $k ] ) ) {
				continue;
			}
			foreach ( $f[ $k ] as $panel ) {
				if ( is_array( $panel ) && ! empty( $panel['fields'] ) && is_array( $panel['fields'] ) ) {
					$kids = array_merge( $kids, self::compact_fields( $panel['fields'] ) );
				}
			}
		}
		return $kids;
	}

	/**
	 * Choices as value => label, with "(Pro)" on choices only Pro saves.
	 *
	 * @param mixed $options Normalized options.
	 * @return array
	 */
	private static function options( $options ) {
		if ( ! is_array( $options ) ) {
			return array();
		}
		$out = array();
		foreach ( $options as $value => $opt ) {
			if ( is_array( $opt ) && ! isset( $opt['text'] ) && ! isset( $opt['label'] ) && ! isset( $opt['image'] ) ) {
				// An option group: its choices stand at this level.
				foreach ( self::options( $opt ) as $v => $l ) {
					$out[ $v ] = $l;
				}
				continue;
			}
			if ( is_array( $opt ) ) {
				$label = isset( $opt['text'] ) ? $opt['text'] : ( isset( $opt['label'] ) ? $opt['label'] : (string) $value );
				$label = Helper::text( is_scalar( $label ) ? (string) $label : (string) $value );
				if ( ! empty( $opt['pro_only'] ) ) {
					$label .= ' (Pro)';
				}
			} else {
				$label = Helper::text( (string) $opt );
			}
			$out[ (string) $value ] = $label;
		}
		return $out;
	}

	/**
	 * Fields whose id or title contains a word (children are searched too).
	 *
	 * @param array  $fields Compact fields.
	 * @param string $search Lower-case text.
	 * @return array
	 */
	private static function search_fields( array $fields, $search ) {
		$out = array();
		foreach ( $fields as $f ) {
			$hit = false !== strpos( strtolower( $f['id'] . ' ' . $f['title'] ), $search );
			if ( $hit ) {
				$out[] = $f;
				continue;
			}
			if ( ! empty( $f['children'] ) ) {
				$kids = self::search_fields( $f['children'], $search );
				if ( $kids ) {
					$f['children'] = $kids;
					$out[]         = $f;
				}
			}
		}
		return $out;
	}

	/**
	 * The error when no edition provides views (should not happen).
	 *
	 * @return \WP_Error
	 */
	private static function no_provider() {
		return Helper::error( 'unavailable', 'Views cannot be read: no Eventful edition provides them. Update Eventful.' );
	}
}
