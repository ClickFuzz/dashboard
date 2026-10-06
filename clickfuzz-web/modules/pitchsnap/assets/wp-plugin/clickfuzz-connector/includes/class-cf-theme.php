<?php
defined('ABSPATH') || exit;

/**
 * Theme deployment and activation for ClickFuzz-generated themes.
 *
 * Uses WordPress core upgrader APIs for install/update and switch_theme()
 * for activation. Never operates on themes that fail ClickFuzz identity
 * validation.
 */
class CF_Theme
{
    const OPTION_SLUG    = 'cf_managed_theme_slug';
    const SLUG_PREFIX    = 'clickfuzz-generated-';
    const AUTHOR_MARKER  = 'clickfuzz'; // lowercase for comparison

    // ── Deploy (install or update) ────────────────────────────────────────────

    /**
     * Install or replace a ClickFuzz-generated theme from an uploaded ZIP.
     *
     * Determines install vs. update by checking whether the theme slug already
     * exists in WordPress. Uses Theme_Upgrader with overwrite_package=true so
     * re-uploads replace the previous copy cleanly without leaving duplicates.
     *
     * @return array<string, mixed>|WP_Error
     */
    public static function deploy(string $zip_path)
    {
        // 1. Validate structure + ClickFuzz identity
        $valid = CF_Zip::validate($zip_path);
        if (!$valid['ok']) {
            return new WP_Error('cf_invalid_theme', $valid['error'], ['status' => $valid['status']]);
        }

        $slug   = $valid['theme_slug'];
        $action = wp_get_theme($slug)->exists() ? 'updated' : 'installed';

        // 2. Initialise WP filesystem + load upgrader
        if (!function_exists('WP_Filesystem')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if (!class_exists('WP_Upgrader')) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        }

        global $wp_filesystem;
        if (!$wp_filesystem) {
            WP_Filesystem();
        }

        // 3. Run the upgrader
        $skin     = new Automatic_Upgrader_Skin();
        $upgrader = new Theme_Upgrader($skin);
        $result   = $upgrader->install($zip_path, [
            'overwrite_package' => true,
            'clear_working'     => true,
        ]);

        if (is_wp_error($result)) {
            return new WP_Error(
                'cf_install_failed',
                $result->get_error_message(),
                ['status' => 500]
            );
        }
        if ($result === false || $result === null) {
            return new WP_Error(
                'cf_install_failed',
                'Theme installation failed. Check server filesystem permissions.',
                ['status' => 500]
            );
        }

        // 4. Verify presence
        $theme = wp_get_theme($slug);
        if (!$theme->exists()) {
            return new WP_Error(
                'cf_install_failed',
                'Installation reported success but theme could not be found afterward.',
                ['status' => 500]
            );
        }

        // 5. Record managed slug
        update_option(self::OPTION_SLUG, $slug);

        return [
            'action'     => $action,
            'theme_slug' => $slug,
            'theme_name' => $theme->get('Name'),
            'version'    => $theme->get('Version'),
        ];
    }

    // ── Activate ──────────────────────────────────────────────────────────────

    /**
     * Activate a ClickFuzz-managed theme by slug.
     *
     * Refuses slugs that do not follow the ClickFuzz naming convention and
     * refuses installed themes that fail the author identity check.
     *
     * @return array<string, mixed>|WP_Error
     */
    public static function activate(string $slug)
    {
        if (!self::is_cf_slug($slug)) {
            return new WP_Error(
                'cf_not_cf_theme',
                'Only ClickFuzz-generated themes can be activated through this endpoint.',
                ['status' => 403]
            );
        }

        $theme = wp_get_theme($slug);
        if (!$theme->exists()) {
            return new WP_Error('cf_not_found', "Theme not found: {$slug}.", ['status' => 404]);
        }

        if (!self::is_cf_theme($theme)) {
            return new WP_Error(
                'cf_not_cf_theme',
                'The installed theme with this slug does not pass ClickFuzz identity validation.',
                ['status' => 403]
            );
        }

        switch_theme($slug);
        update_option(self::OPTION_SLUG, $slug);

        return [
            'theme_slug' => $slug,
            'theme_name' => $theme->get('Name'),
            'version'    => $theme->get('Version'),
            'active'     => true,
        ];
    }

    // ── Predicates ────────────────────────────────────────────────────────────

    /** Whether a slug follows the ClickFuzz naming convention. */
    public static function is_cf_slug(string $slug): bool
    {
        return str_starts_with($slug, self::SLUG_PREFIX)
            && strlen($slug) > strlen(self::SLUG_PREFIX);
    }

    /** Whether an installed WP_Theme object passes ClickFuzz identity checks. */
    public static function is_cf_theme(WP_Theme $theme): bool
    {
        return self::is_cf_slug($theme->get_stylesheet())
            && strtolower($theme->get('Author')) === self::AUTHOR_MARKER;
    }

    // ── front-page.php patch ─────────────────────────────────────────────────

    /**
     * Overwrite front-page.php in the managed CF theme with the dynamic template.
     *
     * WordPress uses front-page.php in preference to page.php for the static front
     * page. The dynamic template reads _clickfuzz_generated_html post meta at render
     * time, so per-page publishes via the connector API take effect immediately.
     *
     * @return array<string, mixed>|WP_Error
     */
    public static function patch_front_page()
    {
        $managed_slug = (string) get_option(self::OPTION_SLUG, '');
        if (!$managed_slug || !self::is_cf_slug($managed_slug)) {
            return new WP_Error('cf_no_theme', 'No ClickFuzz-managed theme is recorded.', ['status' => 404]);
        }

        $theme = wp_get_theme($managed_slug);
        if (!$theme->exists()) {
            return new WP_Error('cf_not_found', "Managed theme not found: {$managed_slug}.", ['status' => 404]);
        }

        $front_page_path = get_theme_root() . '/' . $managed_slug . '/front-page.php';

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        if (file_put_contents($front_page_path, self::dynamic_front_page_tpl()) === false) {
            return new WP_Error('cf_write_failed', 'Could not write front-page.php.', ['status' => 500]);
        }

        return ['theme_slug' => $managed_slug, 'updated' => 'front-page.php'];
    }

    /**
     * The dynamic front-page.php template — identical rendering logic to page.php.
     * Reads _clickfuzz_generated_html meta at render time so any page publish
     * is reflected immediately without redeploying the theme.
     */
    private static function dynamic_front_page_tpl(): string
    {
        // phpcs:disable
        return <<<'TMPL'
<?php
defined('ABSPATH') or exit;
get_header();

if (get_post_meta(get_the_ID(), '_clickfuzz_generated_page', true)) {
    $cfw_id        = get_the_ID();
    $cfw_safe_css  = str_replace(['<?php', '<?=', '<?', '?>'], '', (string) get_post_meta($cfw_id, '_clickfuzz_generated_css',  true));
    $cfw_safe_html = str_replace(['<?php', '<?=', '<?', '?>'], '', (string) get_post_meta($cfw_id, '_clickfuzz_generated_html', true));
    $cfw_safe_js   = str_replace(['<?php', '<?=', '<?', '?>'], '', (string) get_post_meta($cfw_id, '_clickfuzz_generated_js',   true));
    $cfw_safe_html = preg_replace('/<header\b[^>]*>[\s\S]*?<\/header>\s*/i', '', $cfw_safe_html, 1);
    $cfw_safe_html = preg_replace('/\s*<footer\b[^>]*>[\s\S]*?<\/footer>/i', '', $cfw_safe_html);
    $cfw_safe_html = trim($cfw_safe_html);
    if ($cfw_safe_css) {
        echo '<style id="cfw-page-css-' . (int) $cfw_id . '">' . $cfw_safe_css . '</style>' . "\n";
    }
    echo '<main id="cfw-page-' . (int) $cfw_id . '" class="cfw-generated-page" data-cfw-page="1">' . "\n";
    echo $cfw_safe_html;
    echo '</main>' . "\n";
    if ($cfw_safe_js) {
        echo '<script id="cfw-page-js-' . (int) $cfw_id . '">' . $cfw_safe_js . '</script>' . "\n";
    }
} else {
    ?>
    <main style="max-width:760px;margin:4rem auto;padding:0 1.5rem;">
        <?php if (have_posts()) : while (have_posts()) : the_post(); ?>
        <article>
            <h1 style="margin-bottom:1.5rem;"><?php the_title(); ?></h1>
            <?php the_content(); ?>
        </article>
        <?php endwhile; endif; ?>
    </main>
    <?php
}

get_footer();
TMPL;
        // phpcs:enable
    }

    // ── Status summary ────────────────────────────────────────────────────────

    /**
     * Active and managed theme state — used by the /status endpoint.
     *
     * @return array<string, mixed>
     */
    public static function status_info(): array
    {
        $active = wp_get_theme();
        $is_cf  = self::is_cf_theme($active);
        return [
            'active_theme_slug'       => $active->get_stylesheet(),
            'active_theme_name'       => $active->get('Name'),
            'connector_managed_theme' => $is_cf,
        ];
    }
}
