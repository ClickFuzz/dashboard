<?php
defined('ABSPATH') || exit;

/**
 * CRUD operations for ClickFuzz-managed WordPress pages.
 *
 * Only standard WordPress Pages are used (no custom post type).
 * Every write operation guards against modifying pages that are not
 * ClickFuzz-managed.  PHP in generated content is rejected, not stripped.
 */
class CF_Pages
{
    // Meta keys — must match the ClickFuzz WordPress exporter contract.
    const META_MARKER   = '_clickfuzz_generated_page';
    const META_HTML     = '_clickfuzz_generated_html';
    const META_CSS      = '_clickfuzz_generated_css';
    const META_JS       = '_clickfuzz_generated_js';
    const META_VERSION  = '_clickfuzz_version';
    const META_META_TITLE = '_clickfuzz_meta_title';
    const META_META_DESC  = '_clickfuzz_meta_description';
    const META_NOINDEX    = '_clickfuzz_noindex';

    // ── Predicates ────────────────────────────────────────────────────────────

    public static function is_cf_page(int $post_id): bool
    {
        return (string) get_post_meta($post_id, self::META_MARKER, true) === '1';
    }

    // ── Read ──────────────────────────────────────────────────────────────────

    /** @return array<int, array<string, mixed>> */
    public static function get_list(): array
    {
        $query = new WP_Query([
            'post_type'      => 'page',
            'post_status'    => 'any',
            'posts_per_page' => -1,
            'meta_query'     => [
                ['key' => self::META_MARKER, 'value' => '1'],
            ],
            'no_found_rows'  => true,
        ]);

        $pages = [];
        foreach ($query->posts as $post) {
            $pages[] = self::format_page($post);
        }
        return $pages;
    }

    /**
     * @return array<string, mixed>|WP_Error
     */
    public static function get_one(int $id)
    {
        $post = get_post($id);
        if (!$post || $post->post_type !== 'page') {
            return new WP_Error('cf_not_found', 'Page not found.', ['status' => 404]);
        }
        if (!self::is_cf_page($id)) {
            return new WP_Error('cf_not_cf_page', 'This page is not managed by ClickFuzz.', ['status' => 403]);
        }
        return self::format_page($post);
    }

    // ── Write ─────────────────────────────────────────────────────────────────

    /**
     * @param  array<string, mixed> $params
     * @return array<string, mixed>|WP_Error
     */
    public static function create(array $params)
    {
        $check = self::validate_content_fields($params);
        if (is_wp_error($check)) {
            return $check;
        }

        $post_data = [
            'post_type'    => 'page',
            'post_status'  => isset($params['status']) ? sanitize_key($params['status']) : 'draft',
            'post_title'   => sanitize_text_field($params['title'] ?? ''),
            'post_name'    => sanitize_title($params['slug'] ?? ($params['title'] ?? '')),
            'post_content' => !empty($params['html']) ? '<div class="cf-pg">' . $params['html'] . '</div>' : '',
            'post_parent'  => (int) ($params['parent_wp_id'] ?? 0),
        ];

        $post_id = wp_insert_post($post_data, true);
        if (is_wp_error($post_id)) {
            return $post_id;
        }

        update_post_meta($post_id, self::META_MARKER, '1');
        update_post_meta($post_id, self::META_HTML, $params['html'] ?? '');
        update_post_meta($post_id, self::META_CSS, $params['css'] ?? '');
        update_post_meta($post_id, self::META_JS, $params['js'] ?? '');
        update_post_meta($post_id, self::META_VERSION, 1);
        if (isset($params['meta_title']))       update_post_meta($post_id, self::META_META_TITLE, sanitize_text_field($params['meta_title']));
        if (isset($params['meta_description'])) update_post_meta($post_id, self::META_META_DESC,  sanitize_text_field($params['meta_description']));
        if (isset($params['noindex']))          update_post_meta($post_id, self::META_NOINDEX,     $params['noindex'] ? '1' : '0');

        if (!empty($params['set_as_front'])) {
            update_option('show_on_front', 'page');
            update_option('page_on_front', $post_id);
        }

        // Site-level SEO options — updated on every publish so they stay current.
        if (!empty($params['schema_json'])) {
            update_option('cf_schema_json', $params['schema_json']);
        }
        if (!empty($params['og_image_url'])) {
            update_option('cf_og_image_url', esc_url_raw($params['og_image_url']));
        }

        return self::format_page(get_post($post_id));
    }

    /**
     * @param  array<string, mixed> $params
     * @return array<string, mixed>|WP_Error
     */
    public static function update(int $id, array $params)
    {
        $post = get_post($id);
        if (!$post || $post->post_type !== 'page') {
            return new WP_Error('cf_not_found', 'Page not found.', ['status' => 404]);
        }
        if (!self::is_cf_page($id)) {
            return new WP_Error('cf_not_cf_page', 'This page is not managed by ClickFuzz. Refusing to modify.', ['status' => 403]);
        }

        // ── Staleness checks (either version or modified_gmt, or both) ────────
        if (isset($params['version'])) {
            $stored_version = (int) get_post_meta($id, self::META_VERSION, true);
            if ((int) $params['version'] !== $stored_version) {
                return new WP_Error(
                    'cf_stale',
                    sprintf('Stale update: client has version %d, server is at version %d.', (int) $params['version'], $stored_version),
                    ['status' => 409]
                );
            }
        }
        if (isset($params['modified_gmt'])) {
            $server_ts = strtotime($post->post_modified_gmt);
            $client_ts = strtotime($params['modified_gmt']);
            if ($server_ts !== false && $client_ts !== false && $server_ts > $client_ts) {
                return new WP_Error(
                    'cf_stale',
                    'Stale update: page was modified on the server after the client last read it.',
                    ['status' => 409]
                );
            }
        }

        // ── Validate generated content ─────────────────────────────────────────
        $check = self::validate_content_fields($params);
        if (is_wp_error($check)) {
            return $check;
        }

        // ── Update WP post fields ─────────────────────────────────────────────
        $post_data = ['ID' => $id];
        if (isset($params['title']))         $post_data['post_title']   = sanitize_text_field($params['title']);
        if (isset($params['slug']))          $post_data['post_name']    = sanitize_title($params['slug']);
        if (isset($params['status']))        $post_data['post_status']  = sanitize_key($params['status']);
        if (isset($params['parent_wp_id']))  $post_data['post_parent']  = (int) $params['parent_wp_id'];
        if (array_key_exists('html', $params)) $post_data['post_content'] = !empty($params['html']) ? '<div class="cf-pg">' . $params['html'] . '</div>' : '';

        if (count($post_data) > 1) {
            $result = wp_update_post($post_data, true);
            if (is_wp_error($result)) {
                return $result;
            }
        }

        // ── Update generated content meta ─────────────────────────────────────
        if (array_key_exists('html', $params)) update_post_meta($id, self::META_HTML, $params['html']);
        if (array_key_exists('css', $params))  update_post_meta($id, self::META_CSS,  $params['css']);
        if (array_key_exists('js', $params))   update_post_meta($id, self::META_JS,   $params['js']);
        if (array_key_exists('meta_title', $params))       update_post_meta($id, self::META_META_TITLE, sanitize_text_field($params['meta_title']));
        if (array_key_exists('meta_description', $params)) update_post_meta($id, self::META_META_DESC,  sanitize_text_field($params['meta_description']));
        if (array_key_exists('noindex', $params))          update_post_meta($id, self::META_NOINDEX,    $params['noindex'] ? '1' : '0');

        $new_version = (int) get_post_meta($id, self::META_VERSION, true) + 1;
        update_post_meta($id, self::META_VERSION, $new_version);

        if (!empty($params['set_as_front'])) {
            update_option('show_on_front', 'page');
            update_option('page_on_front', $id);
        }

        // Site-level SEO options — updated on every publish so they stay current.
        if (!empty($params['schema_json'])) {
            update_option('cf_schema_json', $params['schema_json']);
        }
        if (!empty($params['og_image_url'])) {
            update_option('cf_og_image_url', esc_url_raw($params['og_image_url']));
        }

        return self::format_page(get_post($id));
    }

    /**
     * Permanently delete a ClickFuzz-managed page (bypasses trash).
     *
     * @return true|WP_Error
     */
    public static function delete(int $id)
    {
        $post = get_post($id);
        if (!$post || $post->post_type !== 'page') {
            return new WP_Error('cf_not_found', 'Page not found.', ['status' => 404]);
        }
        if (!self::is_cf_page($id)) {
            return new WP_Error('cf_not_cf_page', 'This page is not managed by ClickFuzz. Refusing to delete.', ['status' => 403]);
        }

        $result = wp_delete_post($id, true);
        if (!$result) {
            return new WP_Error('cf_delete_failed', 'Failed to delete page.', ['status' => 500]);
        }
        return true;
    }

    // ── Internal helpers ──────────────────────────────────────────────────────

    /**
     * Check html/css/js fields for PHP where they are present in $params.
     *
     * @return true|WP_Error
     */
    private static function validate_content_fields(array $params)
    {
        foreach (['html', 'css', 'js'] as $field) {
            if (isset($params[$field]) && $params[$field] !== '') {
                $check = CF_Sanitize::validate_no_php((string) $params[$field]);
                if (is_wp_error($check)) {
                    return $check;
                }
            }
        }
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private static function format_page(WP_Post $post): array
    {
        return [
            'id'               => $post->ID,
            'title'            => $post->post_title,
            'slug'             => $post->post_name,
            'status'           => $post->post_status,
            'link'             => get_permalink($post->ID),
            'modified_gmt'     => $post->post_modified_gmt,
            'version'          => (int) get_post_meta($post->ID, self::META_VERSION, true),
            'html'             => (string) get_post_meta($post->ID, self::META_HTML, true),
            'css'              => (string) get_post_meta($post->ID, self::META_CSS, true),
            'js'               => (string) get_post_meta($post->ID, self::META_JS, true),
            'meta_title'       => (string) get_post_meta($post->ID, self::META_META_TITLE, true),
            'meta_description' => (string) get_post_meta($post->ID, self::META_META_DESC,  true),
            'noindex'          => (string) get_post_meta($post->ID, self::META_NOINDEX,    true) === '1',
        ];
    }
}
