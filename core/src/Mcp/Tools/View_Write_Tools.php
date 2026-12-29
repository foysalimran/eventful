<?php
/**
 * MCP write tools for views (layouts): upsert-view and duplicate-view.
 *
 * Values are checked against the edition's own view schema (the fields the
 * view editor shows): unknown keys, unknown choices and, on Eventful Free,
 * Pro-only fields and choices are refused with the reason. The edition then
 * saves through ViewStore, the save path of the view editor, so values are
 * sanitized exactly as there.
 *
 * The edition's view provider saves views with these optional methods
 * (checked with method_exists(), so an edition without them only reads):
 * create_view( array $args ), update_view( $id, array $args ),
 * duplicate_view( $id ), trash_view( $id ).
 *
 * @package ThemeAtelier\EventfulCore
 */

namespace ThemeAtelier\EventfulCore\Mcp\Tools;

use ThemeAtelier\EventfulCore\Mcp\Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class View_Write_Tools {

	/**
	 * Statuses a view may get.
	 */
	const STATUSES = array( 'publish', 'draft', 'pending', 'private' );

	/**
	 * Field types whose value must be one of the field's choices.
	 */
	const CHOICE_TYPES = array( 'select', 'radio', 'button_set', 'layout_preset', 'image_select' );

	/**
	 * upsert-view.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function upsert_view( $input ) {
		$views = self::writer();
		if ( is_wp_error( $views ) ) {
			return $views;
		}
		$in  = Helper::input( $input );
		$id  = isset( $in['view_id'] ) ? (int) $in['view_id'] : 0;
		$dry = ! empty( $in['dry_run'] );

		if ( $id && ! $views->get_view( $id ) ) {
			return Helper::error( 'not_found', 'No view has this id. Use list-views; leave view_id out to create a view.', array( 'view_id' => $id ), array( 'view_id' ) );
		}

		$args = array();
		if ( array_key_exists( 'title', $in ) ) {
			$title = trim( sanitize_text_field( (string) $in['title'] ) );
			if ( '' === $title ) {
				return Helper::error( 'invalid_param', 'title cannot be empty.', array(), array( 'title' ) );
			}
			$args['title'] = $title;
		} elseif ( ! $id ) {
			return Helper::error( 'invalid_param', 'A new view needs a title (only the admin sees it).', array(), array( 'title' ) );
		}
		if ( array_key_exists( 'status', $in ) ) {
			$status = sanitize_key( (string) $in['status'] );
			$allow  = $id ? self::STATUSES : array( 'publish', 'draft' );
			if ( ! in_array( $status, $allow, true ) ) {
				return Helper::error( 'invalid_param', 'Unknown status.', array( 'allowed' => $allow ), array( 'status' ) );
			}
			$args['status'] = $status;
		} elseif ( ! $id ) {
			$args['status'] = 'publish';
		}

		$layouts = isset( $in['layouts'] ) && is_array( $in['layouts'] ) ? $in['layouts'] : array();
		if ( isset( $in['layout'] ) ) {
			$layouts['eventful_layout_preset'] = (string) $in['layout'];
		}
		$options = isset( $in['options'] ) && is_array( $in['options'] ) ? $in['options'] : array();
		foreach ( array( 'layouts' => $layouts, 'options' => $options ) as $part => $values ) {
			if ( ! $values ) {
				continue;
			}
			$checked = self::check( $views, $part, $values );
			if ( is_wp_error( $checked ) ) {
				return $checked;
			}
			$args[ $part ] = self::fill_units( $views, $part, $values );
		}
		if ( $id && ! $args ) {
			return Helper::error( 'invalid_param', 'Nothing to change: send title, status, layout, layouts or options.' );
		}

		if ( $dry ) {
			return array(
				'dry_run' => true,
				'action'  => $id ? 'update' : 'create',
				'view_id' => $id ? $id : null,
				'changes' => $args,
				'note'    => 'The values passed the checks. Nothing was saved. Call again without dry_run to save.',
			);
		}

		$result = $id ? $views->update_view( $id, $args ) : $views->create_view( $args );
		if ( is_wp_error( $result ) ) {
			return Helper::error( 'write_failed', wp_strip_all_tags( $result->get_error_message() ) );
		}
		$saved = $id ? $id : (int) $result;
		$view  = View_Tools::get_view( array( 'view_id' => $saved ) );
		return array(
			'action'    => $id ? 'updated' : 'created',
			'view'      => is_wp_error( $view ) ? array( 'id' => $saved ) : $view,
			'shortcode' => sprintf( '[eventful id="%d"]', $saved ),
			'next_step' => 'Put the shortcode in a Shortcode block, or choose the view in the Eventful block, on any page.',
		);
	}

	/**
	 * duplicate-view.
	 *
	 * @param mixed $input Input.
	 * @return array|\WP_Error
	 */
	public static function duplicate_view( $input ) {
		$views = self::writer();
		if ( is_wp_error( $views ) ) {
			return $views;
		}
		$in = Helper::input( $input );
		$id = isset( $in['view_id'] ) ? (int) $in['view_id'] : 0;
		if ( ! $id || ! $views->get_view( $id ) ) {
			return Helper::error( 'not_found', 'No view has this id. Use list-views to find one.', array( 'view_id' => $id ), array( 'view_id' ) );
		}
		$title = isset( $in['title'] ) ? trim( sanitize_text_field( (string) $in['title'] ) ) : '';
		if ( ! empty( $in['dry_run'] ) ) {
			return array(
				'dry_run' => true,
				'action'  => 'duplicate',
				'view_id' => $id,
				'note'    => 'A draft copy with every value would be made' . ( '' !== $title ? " and named \"{$title}\"" : '' ) . '. Nothing was saved.',
			);
		}
		$new = $views->duplicate_view( $id );
		if ( is_wp_error( $new ) ) {
			return Helper::error( 'write_failed', wp_strip_all_tags( $new->get_error_message() ) );
		}
		if ( '' !== $title ) {
			$views->update_view( (int) $new, array( 'title' => $title ) );
		}
		$view = View_Tools::get_view( array( 'view_id' => (int) $new ) );
		return array(
			'action'    => 'duplicated',
			'from'      => $id,
			'view'      => is_wp_error( $view ) ? array( 'id' => (int) $new ) : $view,
			'shortcode' => sprintf( '[eventful id="%d"]', (int) $new ),
			'note'      => 'The copy is a draft. Publish it with upsert-view (status publish) when it is ready.',
		);
	}

	/**
	 * The view provider, if it can save views.
	 *
	 * @return object|\WP_Error
	 */
	public static function writer() {
		$views = Helper::views();
		if ( ! $views || ! method_exists( $views, 'create_view' ) || ! method_exists( $views, 'update_view' ) ) {
			return Helper::error( 'unavailable', 'This Eventful edition cannot save views through MCP. Update Eventful (and Eventful Pro).' );
		}
		return $views;
	}

	// ─── Checks ────────────────────────────────────────────────────────────

	/**
	 * Check values against the schema: known keys, valid choices, no Pro-only
	 * values on Eventful Free.
	 *
	 * @param object $views  View provider.
	 * @param string $part   layouts|options.
	 * @param array  $values Values.
	 * @return true|\WP_Error
	 */
	private static function check( $views, $part, array $values ) {
		$fields  = self::top_fields( $views->view_fields( $part ) );
		$unknown = array_values( array_diff( array_map( 'strval', array_keys( $values ) ), array_keys( $fields ) ) );
		if ( $unknown ) {
			return Helper::error(
				'invalid_param',
				"{$part} has keys the view editor does not have.",
				array(
					'unknown'   => $unknown,
					'next_step' => 'part' === $part ? '' : "Call get-view-schema with part {$part} (and a tab or search) for the field ids.",
				),
				array( $part )
			);
		}
		$free = 'free' === $views->edition();
		foreach ( $values as $key => $value ) {
			$field = $fields[ $key ];
			if ( $free && ! empty( $field['pro_only'] ) ) {
				return Helper::error( 'pro_required', "{$key} needs Eventful Pro; Eventful Free does not save it.", array( 'field' => $key ), array( $part ) );
			}
			$units = View_Tools::units( $field );
			$unit  = is_array( $value ) && isset( $value['unit'] ) ? $value['unit'] : '';
			if ( $units && '' !== $unit && ! in_array( $unit, $units, true ) ) {
				return Helper::error( 'invalid_param', ( is_scalar( $unit ) ? "\"{$unit}\"" : 'This' ) . " is not a unit of {$key}.", array( 'field' => $key, 'allowed' => $units ), array( $part ) );
			}
			$type    = isset( $field['type'] ) ? (string) $field['type'] : '';
			$choices = isset( $field['options'] ) ? self::choices( $field['options'] ) : array();
			if ( ! $choices || ! in_array( $type, self::CHOICE_TYPES, true ) ) {
				continue;
			}
			foreach ( is_array( $value ) ? $value : array( $value ) as $one ) {
				if ( ! is_scalar( $one ) ) {
					continue;
				}
				$one = (string) $one;
				if ( ! array_key_exists( $one, $choices ) ) {
					if ( isset( $field['default'] ) && is_scalar( $field['default'] ) && (string) $field['default'] === $one ) {
						continue; // The value of an untouched field, such as the start date in event_filter.
					}
					return Helper::error( 'invalid_param', "\"{$one}\" is not a choice of {$key}.", array( 'field' => $key, 'allowed' => array_keys( $choices ) ), array( $part ) );
				}
				if ( $free && $choices[ $one ] ) {
					return Helper::error( 'pro_required', "{$key} \"{$one}\" needs Eventful Pro; Eventful Free does not save it.", array( 'field' => $key, 'free_choices' => array_keys( array_filter( $choices, static function ( $pro ) {
						return ! $pro;
					} ) ) ), array( $part ) );
				}
			}
		}
		return true;
	}

	/**
	 * Give a size without a unit the unit it would have in the view editor: a
	 * radius of {"all":"16"} is saved as 16px, not as a bare 16 that the
	 * browser ignores. The unit of the field's default comes first, then px if
	 * the field offers it (a popup height is in px, although vh is the first
	 * unit in the list), then the first unit.
	 *
	 * @param object $views  View provider.
	 * @param string $part   layouts|options.
	 * @param array  $values Checked values.
	 * @return array
	 */
	private static function fill_units( $views, $part, array $values ) {
		$fields = self::top_fields( $views->view_fields( $part ) );
		foreach ( $values as $key => $value ) {
			if ( ! isset( $fields[ $key ] ) || ! is_array( $value ) || ( isset( $value['unit'] ) && '' !== $value['unit'] ) ) {
				continue;
			}
			$field   = $fields[ $key ];
			$units   = View_Tools::units( $field );
			$default = isset( $field['default']['unit'] ) && is_string( $field['default']['unit'] ) ? $field['default']['unit'] : '';
			if ( '' !== $default && ( $units ? in_array( $default, $units, true ) : empty( $field['units'] ) ) ) {
				$values[ $key ]['unit'] = $default;
			} elseif ( $units ) {
				$values[ $key ]['unit'] = in_array( 'px', $units, true ) ? 'px' : $units[0];
			}
		}
		return $values;
	}

	/**
	 * The fields stored at the top level of a part, by id. A wrapper (a layout
	 * group, or the tab strip of Display Options in Pro) has no value of its
	 * own: its fields count as top level, as in get-view-schema.
	 *
	 * @param array $tabs Normalized tabs.
	 * @return array<string,array>
	 */
	private static function top_fields( array $tabs ) {
		$out  = array();
		$walk = static function ( array $fields ) use ( &$walk, &$out ) {
			foreach ( $fields as $f ) {
				if ( ! is_array( $f ) ) {
					continue;
				}
				if ( ! View_Tools::is_wrapper( $f ) ) {
					$out[ (string) $f['id'] ] = $f;
					continue;
				}
				if ( ! empty( $f['fields'] ) && is_array( $f['fields'] ) ) {
					$walk( $f['fields'] );
				}
				foreach ( array( 'tabs', 'accordions' ) as $k ) {
					foreach ( ( isset( $f[ $k ] ) && is_array( $f[ $k ] ) ? $f[ $k ] : array() ) as $panel ) {
						if ( is_array( $panel ) && ! empty( $panel['fields'] ) && is_array( $panel['fields'] ) ) {
							$walk( $panel['fields'] );
						}
					}
				}
			}
		};
		foreach ( $tabs as $tab ) {
			if ( ! empty( $tab['fields'] ) && is_array( $tab['fields'] ) ) {
				$walk( $tab['fields'] );
			}
		}
		return $out;
	}

	/**
	 * A field's choices as value => whether only Pro saves it.
	 *
	 * @param mixed $options Normalized options.
	 * @return array<string,bool>
	 */
	private static function choices( $options ) {
		$out = array();
		foreach ( is_array( $options ) ? $options : array() as $value => $opt ) {
			if ( is_array( $opt ) && ! isset( $opt['text'] ) && ! isset( $opt['label'] ) && ! isset( $opt['image'] ) ) {
				$out += self::choices( $opt ); // An option group.
				continue;
			}
			$out[ (string) $value ] = is_array( $opt ) && ! empty( $opt['pro_only'] );
		}
		return $out;
	}
}
