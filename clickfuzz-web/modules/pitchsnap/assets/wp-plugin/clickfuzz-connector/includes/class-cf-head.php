<?php
defined('ABSPATH') || exit;

/**
 * CF_Head — server-side SEO meta for ClickFuzz-managed pages.
 *
 * Hooks into wp_head (priority 1) and pre_get_document_title to inject:
 *   - <title> from stored meta_title (overrides WP's post_title + site_name format)
 *   - <meta name="description">
 *   - <meta name="robots" content="noindex, nofollow"> when noindex is set
 *   - <link rel="canonical">
 *   - Open Graph tags (og:type, og:title, og:description, og:url, og:site_name, og:image)
 *   - LocalBusiness JSON-LD schema (site-level, stored during page publish)
 *
 * All data is read from WP post meta and options set by the ClickFuzz page publish.
 * No network call at render time — data is always current as of the last publish.
 *
 * Only fires on singular CF-managed pages. No-ops everywhere else.
 */
class CF_Head
{
    /**
     * Override the <title> tag with ClickFuzz meta_title, bypassing WP's
     * "{post_title} - {site_name}" format so our full SEO title renders as-is.
     */
    public static function document_title(string $title): string
    {
        if (!is_singular('page')) {
            return $title;
        }
        $post_id    = get_queried_object_id();
        $meta_title = (string) get_post_meta($post_id, CF_Pages::META_META_TITLE, true);
        if ($meta_title !== '' && CF_Pages::is_cf_page($post_id)) {
            return $meta_title;
        }
        return $title;
    }

    /**
     * Emit meta description, robots, canonical, Open Graph, and schema JSON-LD.
     */
    public static function render(): void
    {
        if (!is_singular('page')) {
            return;
        }
        $post_id = get_queried_object_id();
        if (!CF_Pages::is_cf_page($post_id)) {
            return;
        }

        $meta_title  = (string) get_post_meta($post_id, CF_Pages::META_META_TITLE, true);
        $meta_desc   = (string) get_post_meta($post_id, CF_Pages::META_META_DESC, true);
        $noindex     = (string) get_post_meta($post_id, CF_Pages::META_NOINDEX, true) === '1';
        $canonical   = (string) get_permalink($post_id);
        $og_image    = (string) get_option('cf_og_image_url', '');
        $schema_json = (string) get_option('cf_schema_json', '');
        $site_name   = get_bloginfo('name');
        $og_title    = $meta_title !== '' ? $meta_title : get_the_title($post_id);

        if ($meta_desc !== '') {
            echo '<meta name="description" content="' . esc_attr($meta_desc) . '">' . "\n";
        }

        if ($noindex) {
            echo '<meta name="robots" content="noindex, nofollow">' . "\n";
        }

        if ($canonical !== '') {
            echo '<link rel="canonical" href="' . esc_url($canonical) . '">' . "\n";
        }

        echo '<meta property="og:type" content="website">' . "\n";

        if ($og_title !== '') {
            echo '<meta property="og:title" content="' . esc_attr($og_title) . '">' . "\n";
        }
        if ($meta_desc !== '') {
            echo '<meta property="og:description" content="' . esc_attr($meta_desc) . '">' . "\n";
        }
        if ($canonical !== '') {
            echo '<meta property="og:url" content="' . esc_url($canonical) . '">' . "\n";
        }
        if ($site_name !== '') {
            echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '">' . "\n";
        }
        if ($og_image !== '') {
            echo '<meta property="og:image" content="' . esc_url($og_image) . '">' . "\n";
        }

        if ($schema_json !== '') {
            echo $schema_json . "\n";
        }

        $page_css = (string) get_post_meta($post_id, CF_Pages::META_CSS, true);
        if ($page_css !== '') {
            echo '<style id="cf-page-css">' . $page_css . '</style>' . "\n";
        }
    }
}
