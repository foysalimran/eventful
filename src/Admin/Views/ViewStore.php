<?php

/**
 * Saving and reading Eventful views (the `eventful` post type).
 *
 * The one place that creates, updates, sanitizes, copies and reads a view's
 * stored values. The React admin's REST routes (Admin\Rest\LayoutsRest) call
 * it, and so can any other caller that needs to save a view the way the
 * admin does (for example an MCP tool), so the two can never store a view
 * differently.
 *
 * Values live in the meta keys the framework metaboxes used:
 * `eventful_layouts` and `eventful_view_options`. Values are cleaned with the
 * same field schema and sanitizer the admin uses (AbstractRestController).
 *
 * Permission checks are the caller's job: this class does not check who is
 * asking.
 *
 * @package eventful
 * @subpackage eventful/src/Admin/Views
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\Eventful\Admin\Views;

use ThemeAtelier\Eventful\Admin\Rest\AbstractRestController;

if (! defined('ABSPATH')) {
    die;
}

final class ViewStore
{
    /**
     * The view type in AbstractRestController::TYPE_MAP.
     */
    const TYPE = 'layout';

    /**
     * Statuses a new view may be created with. Anything else becomes `publish`.
     */
    const CREATE_STATUSES = ['publish', 'draft'];

    /**
     * Statuses an existing view may be moved to. Anything else is ignored.
     */
    const UPDATE_STATUSES = ['publish', 'draft', 'pending', 'private'];

    /**
     * @var self|null
     */
    private static $instance = null;

    /**
     * Reads the field schema and sanitizes values (the admin's own helpers).
     *
     * @var AbstractRestController
     */
    private $fields;

    /**
     * The view type config: post type and meta keys.
     *
     * @var array
     */
    private $cfg;

    /**
     * The shared instance.
     *
     * @return self
     */
    public static function instance(): self
    {
        if (null === self::$instance) {
            // The schema and sanitizer helpers of the admin's REST controllers,
            // without registering any route.
            $fields = new class extends AbstractRestController {
                public function __construct()
                {
                }

                public function register_routes(): void
                {
                }
            };

            self::$instance = new self($fields);
        }

        return self::$instance;
    }

    /**
     * @param AbstractRestController $fields Schema and sanitizer helpers.
     */
    private function __construct(AbstractRestController $fields)
    {
        $this->fields = $fields;
        $this->cfg    = AbstractRestController::TYPE_MAP[self::TYPE];
    }

    /**
     * The view type config: `post_type`, `layouts` and `options` meta keys.
     *
     * @return array
     */
    public function config(): array
    {
        return $this->cfg;
    }

    /**
     * Whether an id is a view.
     *
     * @param int $id Post id.
     * @return bool
     */
    public function is_view($id): bool
    {
        $post = $id ? \get_post((int) $id) : null;

        return $post instanceof \WP_Post && $post->post_type === $this->cfg['post_type'];
    }

    // ─── Writes ─────────────────────────────────────────────────────────────

    /**
     * Create a view.
     *
     * @param array $args {
     *     @type string $title   Optional. Default "Untitled view".
     *     @type string $status  Optional. `publish` or `draft`; anything else is `publish`.
     *     @type array  $layouts Optional. Layout values; not stored unless an array.
     *     @type array  $options Optional. View options; not stored unless an array.
     * }
     * @return int|\WP_Error The new id, or the insert's error.
     */
    public function create(array $args)
    {
        $title = \sanitize_text_field((string) ($args['title'] ?? ''));
        if ('' === $title) {
            $title = \__('Untitled view', 'eventful');
        }

        $status = \sanitize_key((string) ($args['status'] ?? ''));
        $status = \in_array($status, self::CREATE_STATUSES, true) ? $status : 'publish';

        $id = \wp_insert_post([
            'post_type'   => $this->cfg['post_type'],
            'post_title'  => $title,
            'post_status' => $status,
        ], true);

        if (\is_wp_error($id)) {
            return $id;
        }

        $this->write_meta((int) $id, $args);

        return (int) $id;
    }

    /**
     * Update a view's title, status and values.
     *
     * A key that is missing or null is left alone, so a partial save cannot
     * wipe the rest of a view. A status outside UPDATE_STATUSES is ignored.
     *
     * @param int   $id   Post id.
     * @param array $args Same keys as create().
     * @return true|\WP_Error An error only when the id is not a view.
     */
    public function update(int $id, array $args)
    {
        if (! $this->is_view($id)) {
            return new \WP_Error('not_found', \__('Not found.', 'eventful'));
        }

        $update = ['ID' => $id];

        $title = $args['title'] ?? null;
        if (null !== $title) {
            $update['post_title'] = \sanitize_text_field((string) $title);
        }

        $status = $args['status'] ?? null;
        if (null !== $status) {
            $status = \sanitize_key((string) $status);
            if (\in_array($status, self::UPDATE_STATUSES, true)) {
                $update['post_status'] = $status;
            }
        }

        if (\count($update) > 1) {
            \wp_update_post($update);
        }

        $this->write_meta($id, $args);

        return true;
    }

    /**
     * Sanitize and store whichever value blobs `$blobs` carries.
     *
     * A blob that is missing or not an array is left completely alone, so a
     * partial save (the editor sending only the tab it changed) cannot wipe
     * the other half of a view's configuration.
     *
     * @param int   $id    Post id.
     * @param array $blobs May hold `layouts` and `options` arrays.
     * @return void
     */
    public function write_meta(int $id, array $blobs): void
    {
        foreach (['layouts', 'options'] as $slot) {
            $incoming = $blobs[$slot] ?? null;
            if (! \is_array($incoming)) {
                continue;
            }

            $meta_key = $this->cfg[$slot];
            $types    = $this->field_types($slot);
            $clean    = $this->fields->sanitize_values($incoming, $types);
            $clean    = $this->preserve_retired_keys($id, $meta_key, $clean, $types);

            \update_post_meta($id, $meta_key, $clean);
        }
    }

    /**
     * Sanitize values without storing them (previews).
     *
     * @param string $slot   `layouts` or `options`.
     * @param array  $values The values.
     * @return array
     */
    public function sanitize(string $slot, array $values): array
    {
        return $this->fields->sanitize_values($values, $this->field_types($slot));
    }

    /**
     * Copy a view, meta and all, as a draft owned by the current user.
     *
     * @param int $id The view to copy.
     * @return int|\WP_Error The new id, or an error.
     */
    public function duplicate(int $id)
    {
        if (! $this->is_view($id)) {
            return new \WP_Error('not_found', \__('Not found.', 'eventful'));
        }

        return $this->copy(\get_post($id));
    }

    /**
     * Copy one post, meta and all, and return the new id.
     *
     * Shared by the duplicate route and the bulk action so the two cannot
     * produce different copies of the same layout. The caller has already
     * checked that the post is a view.
     *
     * @param \WP_Post $post The view to copy.
     * @return int|\WP_Error The new id, or the insert's error.
     */
    public function copy(\WP_Post $post)
    {
        $new_id = \wp_insert_post([
            'post_type'   => $post->post_type,
            /* translators: %s: the title of the view being copied. */
            'post_title'  => \sprintf(\__('%s (copy)', 'eventful'), $post->post_title),
            'post_status' => 'draft',
            'post_author' => \get_current_user_id(),
        ], true);

        if (\is_wp_error($new_id)) {
            return $new_id;
        }

        // Every meta key, not just the two the editor knows about: a view may
        // carry keys written by an add-on, and a copy that silently lost them
        // would not be a copy.
        foreach (\get_post_meta((int) $post->ID) as $key => $values) {
            if ('_' === \substr($key, 0, 1)) {
                continue;
            }
            foreach ($values as $value) {
                \update_post_meta((int) $new_id, $key, \maybe_unserialize($value));
            }
        }

        return (int) $new_id;
    }

    // ─── Reads ──────────────────────────────────────────────────────────────

    /**
     * A view's stored values, normalized for the current schema, without
     * defaults merged in.
     *
     * @param int $id Post id.
     * @return array|null `layouts` and `options`, or null when not a view.
     */
    public function read(int $id): ?array
    {
        if (! $this->is_view($id)) {
            return null;
        }

        $layouts = \get_post_meta($id, $this->cfg['layouts'], true);
        $options = \get_post_meta($id, $this->cfg['options'], true);

        return [
            'layouts' => $this->normalize_layouts(\is_array($layouts) ? $layouts : []),
            'options' => \is_array($options) ? $options : [],
        ];
    }

    /**
     * The shortcode that embeds a view.
     *
     * Unchanged from what the framework's side metabox displayed, because it is
     * what is already pasted into thousands of posts and pages.
     *
     * @param int $id Post id.
     * @return string
     */
    public function shortcode(int $id): string
    {
        return \sprintf('[eventful id="%d"]', $id);
    }

    /**
     * Collapse the legacy single-value carousel presets into the
     * (carousel_layout, carousel_style) pair the current schema expects.
     *
     * The same normalization the admin already performed through a
     * `get_post_metadata` filter. Read-side only: the stored meta is left
     * exactly as it is until the view is next saved, and `carousel_style` is
     * only filled when the view does not already state one.
     *
     * @param array $layouts The stored layouts blob.
     * @return array
     */
    public function normalize_layouts(array $layouts): array
    {
        $legacy_map = [
            'ticker'     => 'ticker',
            'center'     => 'center',
            'multi-rows' => 'multi_row',
        ];

        $preset = isset($layouts['eventful_layout_preset']) ? $layouts['eventful_layout_preset'] : '';

        if (! \is_string($preset) || ! isset($legacy_map[$preset])) {
            return $layouts;
        }

        $layouts['eventful_layout_preset'] = 'carousel_layout';
        if (empty($layouts['carousel_style'])) {
            $layouts['carousel_style'] = $legacy_map[$preset];
        }

        return $layouts;
    }

    // ─── Internals ──────────────────────────────────────────────────────────

    /**
     * id => field type for every field of one blob's schema.
     *
     * @param string $slot `layouts` or `options`.
     * @return array
     */
    private function field_types(string $slot): array
    {
        return $this->fields->collect_field_types($this->fields->get_registered_sections($this->cfg[$slot]));
    }

    /**
     * Re-attach stored keys the current schema no longer declares.
     *
     * Retiring a field from a schema should stop it being *edited*, not delete
     * what it already holds. Without this, the first save of a view created
     * under an older release would quietly drop every setting whose field has
     * since been removed or renamed.
     *
     * Only keys absent from both the schema and the incoming payload are
     * carried over, so a field the caller did send — including one
     * deliberately cleared — still wins.
     *
     * @param int    $id       Post id.
     * @param string $meta_key The meta key being written.
     * @param array  $clean    The sanitized incoming blob.
     * @param array  $types    id => field type for every field in the schema.
     * @return array
     */
    private function preserve_retired_keys(int $id, string $meta_key, array $clean, array $types): array
    {
        $stored = \get_post_meta($id, $meta_key, true);
        if (! \is_array($stored)) {
            return $clean;
        }

        foreach ($stored as $key => $value) {
            if (! \array_key_exists($key, $types) && ! \array_key_exists($key, $clean)) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
