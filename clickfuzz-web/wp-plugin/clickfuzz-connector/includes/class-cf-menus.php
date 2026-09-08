<?php
defined('ABSPATH') || exit;

/**
 * CF_Menus — handles /clickfuzz/v1/menus/sync
 *
 * Receives the ClickFuzz logical menu tree and idempotently syncs it to
 * WordPress nav menus (Primary Menu, Footer Menu).
 *
 * Identity strategy:
 *   1. If cf_item_id exists as meta on a WP menu item → update that item.
 *   2. If wp_menu_item_id is provided → update that WP item id directly.
 *   3. Otherwise search by object_id (page type) or url (custom type).
 *   4. If not found → create new.
 *
 * Removal: only removes WP items that carry the _cf_item_id meta managed here.
 */
class CF_Menus
{
    const META_CF_ID = '_cf_item_id';

    /**
     * Sync ClickFuzz menus to WP.
     *
     * @param  WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public static function sync( WP_REST_Request $request ): WP_REST_Response|WP_Error
    {
        $primary_items = $request->get_param('primary') ?? [];
        $footer_items  = $request->get_param('footer')  ?? [];
        $page_wp_ids   = $request->get_param('page_wp_ids') ?? [];

        $result = ['items' => []];

        $primary_menu_id = self::ensure_menu('Primary Menu', 'primary-menu');
        $footer_menu_id  = self::ensure_menu('Footer Menu', 'footer-menu');

        if ($primary_menu_id) {
            self::sync_location($primary_items, $primary_menu_id, $page_wp_ids, [], $result);
        }
        if ($footer_menu_id) {
            self::sync_location($footer_items, $footer_menu_id, $page_wp_ids, [], $result);
        }

        return new WP_REST_Response(['success' => true, 'items' => $result['items']], 200);
    }

    /**
     * Ensure a nav menu exists for the given location theme slot.
     * Returns menu term_id or null on failure.
     */
    private static function ensure_menu( string $name, string $location ): ?int
    {
        $locations = get_nav_menus();

        // Check if location already has an assigned menu
        $assigned = get_nav_menu_locations();
        if (!empty($assigned[$location])) {
            $menu = wp_get_nav_menu_object($assigned[$location]);
            if ($menu) { return (int) $menu->term_id; }
        }

        // Find or create a menu with this name
        $existing = wp_get_nav_menu_object($name);
        if ($existing) {
            $menu_id = (int) $existing->term_id;
        } else {
            $menu_id = (int) wp_create_nav_menu($name);
            if (is_wp_error($menu_id)) { return null; }
        }

        // Assign to location if registered
        $all_locations = get_registered_nav_menus();
        if (array_key_exists($location, $all_locations)) {
            $assigned[$location] = $menu_id;
            set_theme_mod('nav_menu_locations', $assigned);
        }

        return $menu_id;
    }

    /**
     * Sync one location's items into a WP menu.
     */
    private static function sync_location(
        array $items,
        int $menu_id,
        array $page_wp_ids,
        array $cf_id_to_wp_item_id, // built during this pass
        array &$result
    ): void {
        // Build map of existing WP menu items: wp_item_id → data
        $existing_wp_items = wp_get_nav_menu_items($menu_id, ['update_post_term_cache' => false]) ?: [];
        $wp_item_map = []; // wp_item_id → item object
        $cf_id_map   = []; // cf_item_id → wp_item_id (from meta)
        $obj_id_map  = []; // object_id → wp_item_id (for page matching)
        $url_map     = []; // normalized url → wp_item_id (for custom matching)

        foreach ($existing_wp_items as $wi) {
            $wp_item_map[(int)$wi->ID] = $wi;
            $cf_meta = get_post_meta($wi->ID, self::META_CF_ID, true);
            if ($cf_meta) { $cf_id_map[$cf_meta] = (int)$wi->ID; }
            if ($wi->type === 'post_type' && $wi->object_id) {
                $obj_id_map[(int)$wi->object_id] = (int)$wi->ID;
            }
            if ($wi->type === 'custom' && $wi->url) {
                $url_map[self::normalize_url($wi->url)] = (int)$wi->ID;
            }
        }

        // Track which WP item IDs we touched (to know what is CF-managed after sync)
        $touched_wp_ids = [];

        // First pass: resolve parent relationships (parent_cf_id → wp_item_id)
        // We need a two-pass approach: create/update all items, then fix parents.
        $pending_parents = []; // cf_item_id → parent_cf_id

        foreach ($items as $it) {
            $cf_id       = $it['cf_item_id'] ?? '';
            $type        = $it['type'] ?? 'custom';
            $page_id     = !empty($it['page_id']) ? (int)$it['page_id'] : 0;
            $label       = sanitize_text_field($it['label'] ?? '');
            $url         = esc_url_raw($it['url'] ?? '');
            $target      = !empty($it['target_blank']) ? '_blank' : '';
            $order       = (int)($it['sort_order'] ?? 0);
            $wp_item_stored = !empty($it['wp_menu_item_id']) ? (int)$it['wp_menu_item_id'] : 0;
            $parent_cf   = $it['parent_cf_id'] ?? null;

            // Resolve WP page id for page-type items
            $wp_obj_id = 0;
            $item_type = 'custom';
            $item_obj  = 'custom';
            $item_url  = $url;

            if ($type === 'page' && $page_id && isset($page_wp_ids[$page_id])) {
                $wp_obj_id = (int)$page_wp_ids[$page_id];
                $item_type = 'post_type';
                $item_obj  = 'page';
                $item_url  = get_permalink($wp_obj_id) ?: '';
            }

            // Find existing WP menu item
            $existing_wp_id = 0;

            if ($cf_id && isset($cf_id_map[$cf_id])) {
                $existing_wp_id = $cf_id_map[$cf_id];
            } elseif ($wp_item_stored && isset($wp_item_map[$wp_item_stored])) {
                $existing_wp_id = $wp_item_stored;
            } elseif ($item_type === 'post_type' && $wp_obj_id && isset($obj_id_map[$wp_obj_id])) {
                $existing_wp_id = $obj_id_map[$wp_obj_id];
            } elseif ($item_type === 'custom' && $item_url && isset($url_map[self::normalize_url($item_url)])) {
                $existing_wp_id = $url_map[self::normalize_url($item_url)];
            }

            $item_data = [
                'menu-item-title'     => $label,
                'menu-item-url'       => $item_url,
                'menu-item-status'    => 'publish',
                'menu-item-type'      => $item_type,
                'menu-item-object'    => $item_obj,
                'menu-item-object-id' => $wp_obj_id,
                'menu-item-position'  => $order + 1,
                'menu-item-target'    => $target,
                'menu-item-parent-id' => 0, // resolved in second pass
            ];

            if ($existing_wp_id) {
                $item_data['menu-item-db-id'] = $existing_wp_id;
                $new_wp_id = wp_update_nav_menu_item($menu_id, $existing_wp_id, $item_data);
            } else {
                $new_wp_id = wp_update_nav_menu_item($menu_id, 0, $item_data);
            }

            if (is_wp_error($new_wp_id)) { continue; }
            $new_wp_id = (int)$new_wp_id;

            // Store cf_item_id as meta for future idempotent matching
            if ($cf_id) {
                update_post_meta($new_wp_id, self::META_CF_ID, $cf_id);
                $cf_id_map[$cf_id] = $new_wp_id; // for parent resolution below
            }

            $touched_wp_ids[$new_wp_id] = true;

            if ($parent_cf) {
                $pending_parents[$new_wp_id] = $parent_cf;
            }

            if ($cf_id) {
                $result['items'][$cf_id] = ['wp_item_id' => $new_wp_id];
            }
        }

        // Second pass: fix parent IDs
        foreach ($pending_parents as $wp_item_id => $parent_cf_id) {
            $parent_wp_id = $cf_id_map[$parent_cf_id] ?? 0;
            if ($parent_wp_id) {
                wp_update_nav_menu_item($menu_id, $wp_item_id, [
                    'menu-item-parent-id' => $parent_wp_id,
                ]);
            }
        }

        // Remove CF-managed items that are no longer in the ClickFuzz menu
        $cf_ids_in_payload = array_column($items, 'cf_item_id');
        foreach ($existing_wp_items as $wi) {
            $cf_meta = get_post_meta($wi->ID, self::META_CF_ID, true);
            if ($cf_meta && !in_array($cf_meta, $cf_ids_in_payload, true)) {
                wp_delete_post((int)$wi->ID, true);
            }
        }
    }

    /**
     * Normalize a URL for comparison (lowercase, trailing-slash).
     */
    private static function normalize_url(string $url): string
    {
        $url = strtolower(trim($url));
        return rtrim($url, '/') . '/';
    }
}
