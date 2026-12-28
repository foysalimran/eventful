<?php

/**
 * Views (layouts) and settings for Eventful's MCP tools.
 *
 * Eventful Core's MCP module asks the edition for these through the
 * `eventful_mcp_view_provider` filter, because views and settings are the
 * edition's own code. Reads go through ViewStore and the admin's own schema
 * helpers, so an agent sees exactly what the admin screens show.
 *
 * @package eventful
 * @subpackage eventful/src/Admin/Views
 * @author     ThemeAtelier<themeatelierbd@gmail.com>
 */

namespace ThemeAtelier\Eventful\Admin\Views;

use ThemeAtelier\Eventful\Admin\Rest\AbstractRestController;
use ThemeAtelier\Eventful\Frontend\Helpers\EventfulFunctions;
use ThemeAtelier\EventfulCore\Mcp\View_Provider;

if (! defined('ABSPATH')) {
    die;
}

if (! interface_exists(View_Provider::class)) {
    return;
}

final class McpViews implements View_Provider
{
    /**
     * @var self|null
     */
    private static $instance = null;

    /**
     * The admin's schema helpers, without routes.
     *
     * @var AbstractRestController
     */
    private $fields;

    /**
     * Layout preset value => label, per request.
     *
     * @var array<string,string>|null
     */
    private $preset_labels = null;

    /**
     * Hook the provider in.
     *
     * @return void
     */
    public static function register(): void
    {
        \add_filter('eventful_mcp_view_provider', [__CLASS__, 'provide']);
    }

    /**
     * The provider (filter callback).
     *
     * @param mixed $provider An earlier provider.
     * @return View_Provider
     */
    public static function provide($provider)
    {
        unset($provider);
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct()
    {
        $this->fields = new class extends AbstractRestController {
            public function __construct()
            {
            }

            public function register_routes(): void
            {
            }
        };
    }

    public function edition()
    {
        return 'free';
    }

    public function can_manage()
    {
        return \current_user_can(EventfulFunctions::eventful_dashboard_capability());
    }

    public function list_views(array $args)
    {
        $store    = ViewStore::instance();
        $cfg      = $store->config();
        $statuses = ['publish', 'draft', 'pending', 'private', 'future'];
        $status   = isset($args['status']) ? (string) $args['status'] : 'any';
        if ('any' !== $status && \in_array($status, $statuses, true)) {
            $statuses = [$status];
        }

        $query = new \WP_Query([
            'post_type'      => $cfg['post_type'],
            'post_status'    => $statuses,
            'posts_per_page' => max(1, (int) ($args['per_page'] ?? 20)),
            'paged'          => max(1, (int) ($args['page'] ?? 1)),
            's'              => (string) ($args['search'] ?? ''),
            'orderby'        => ['date' => 'DESC', 'ID' => 'DESC'],
        ]);

        $items = [];
        foreach ($query->posts as $post) {
            $values = $store->read((int) $post->ID);
            $preset = (string) ($values['layouts']['eventful_layout_preset'] ?? '');
            $style  = '';
            if ('carousel_layout' === $preset && ! empty($values['layouts']['carousel_style'])) {
                $style = (string) $values['layouts']['carousel_style'];
            } elseif ('timeline' === $preset && ! empty($values['layouts']['timeline_style'])) {
                $style = (string) $values['layouts']['timeline_style'];
            }
            $items[] = [
                'id'           => (int) $post->ID,
                'title'        => \html_entity_decode(\get_the_title($post), ENT_QUOTES, 'UTF-8'),
                'status'       => $post->post_status,
                'layout'       => $preset,
                'layout_label' => $this->preset_label($preset),
                'style'        => $style,
                'shortcode'    => $store->shortcode((int) $post->ID),
                'modified'     => \mysql_to_rfc3339($post->post_modified),
            ];
        }

        return ['items' => $items, 'total' => (int) $query->found_posts];
    }

    public function get_view($id)
    {
        $store  = ViewStore::instance();
        $values = $store->read((int) $id);
        if (null === $values) {
            return null;
        }
        $post = \get_post((int) $id);
        if ('trash' === $post->post_status) {
            return null;
        }
        $cfg = $store->config();

        return [
            'post'             => [
                'id'           => (int) $post->ID,
                'title'        => \html_entity_decode(\get_the_title($post), ENT_QUOTES, 'UTF-8'),
                'status'       => $post->post_status,
                'layout'       => (string) ($values['layouts']['eventful_layout_preset'] ?? ''),
                'layout_label' => $this->preset_label((string) ($values['layouts']['eventful_layout_preset'] ?? '')),
                'modified'     => \mysql_to_rfc3339($post->post_modified),
            ],
            'layouts'          => $values['layouts'],
            'options'          => $values['options'],
            'layouts_defaults' => $this->fields->collect_defaults($this->fields->get_registered_sections($cfg['layouts'])),
            'options_defaults' => $this->fields->collect_defaults($this->fields->get_registered_sections($cfg['options'])),
            'shortcode'        => $store->shortcode((int) $post->ID),
        ];
    }

    public function view_fields($part)
    {
        $cfg = ViewStore::instance()->config();
        if (! isset($cfg[$part])) {
            return [];
        }
        return $this->fields->normalize_sections($this->fields->get_registered_sections($cfg[$part]));
    }

    public function settings()
    {
        $key      = AbstractRestController::SETTINGS_KEY;
        $defaults = $this->fields->collect_defaults($this->fields->get_registered_sections($key));
        $saved    = \get_option($key, []);

        return \array_merge($defaults, \is_array($saved) ? $saved : []);
    }

    // ─── Writes (the MCP write tools check the values first) ───────────────

    /**
     * Create a view. Values not sent get their defaults, as a view saved
     * from the editor has every value.
     *
     * @param array $args title, status, layouts, options.
     * @return int|\WP_Error New id.
     */
    public function create_view(array $args)
    {
        $cfg = ViewStore::instance()->config();
        foreach (['layouts', 'options'] as $part) {
            $defaults      = $this->fields->collect_defaults($this->fields->get_registered_sections($cfg[$part]));
            $args[$part] = \array_replace($defaults, isset($args[$part]) && \is_array($args[$part]) ? $args[$part] : []);
        }
        return ViewStore::instance()->create($args);
    }

    /**
     * Change a view. Only the keys sent change: the sent values are laid
     * over the stored ones (one level deep), because ViewStore stores each
     * part whole.
     *
     * @param int   $id   View id.
     * @param array $args title, status, layouts, options.
     * @return true|\WP_Error
     */
    public function update_view($id, array $args)
    {
        $store   = ViewStore::instance();
        $current = $store->read((int) $id);
        if (null === $current) {
            return new \WP_Error('not_found', 'No view has this id.');
        }
        foreach (['layouts', 'options'] as $part) {
            if (isset($args[$part]) && \is_array($args[$part])) {
                $args[$part] = \array_replace((array) $current[$part], $args[$part]);
            }
        }
        return $store->update((int) $id, $args);
    }

    /**
     * Copy a view as a draft.
     *
     * @param int $id View id.
     * @return int|\WP_Error New id.
     */
    public function duplicate_view($id)
    {
        return ViewStore::instance()->duplicate((int) $id);
    }

    /**
     * Move a view to the trash (never deletes it).
     *
     * @param int $id View id.
     * @return bool
     */
    public function trash_view($id)
    {
        if (! ViewStore::instance()->is_view((int) $id)) {
            return false;
        }
        return (bool) \wp_trash_post((int) $id);
    }

    /**
     * The label the editor shows for a layout preset.
     *
     * @param string $preset Preset value.
     * @return string
     */
    private function preset_label(string $preset): string
    {
        if (null === $this->preset_labels) {
            $this->preset_labels = [];
            foreach ($this->view_fields('layouts') as $tab) {
                foreach ((array) ($tab['fields'] ?? []) as $field) {
                    if ('eventful_layout_preset' !== ($field['id'] ?? '') || ! \is_array($field['options'] ?? null)) {
                        continue;
                    }
                    foreach ($field['options'] as $value => $option) {
                        $this->preset_labels[(string) $value] = \is_array($option) ? (string) ($option['text'] ?? $value) : (string) $option;
                    }
                }
            }
        }
        return $this->preset_labels[$preset] ?? $preset;
    }
}
