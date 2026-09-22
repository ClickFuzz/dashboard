<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Backend SEO service: source metadata extraction, homepage seeding,
 * sitemap/robots.txt generation for HTML-published sites.
 *
 * WordPress note: rebuildSiteFiles() skips non-HTML sites via the
 * publish_type guard. When WP support is added, a parallel
 * rebuildSiteFilesWp() method should be wired here.
 */
class SeoService
{
    const HOMEPAGE_SOCIAL_KEY = 'seo.homepage_social';

    // -------------------------------------------------------------------------
    // Source metadata extraction
    // -------------------------------------------------------------------------

    public static function extractSourceMetadata($html, $base_url = '')
    {
        $result = [
            'title'               => '',
            'meta_description'    => '',
            'og_title'            => '',
            'og_description'      => '',
            'og_image'            => '',
            'og_type'             => '',
            'twitter_card'        => '',
            'twitter_title'       => '',
            'twitter_description' => '',
            'twitter_image'       => '',
            'source_canonical'    => '',
            'source_robots'       => '',
        ];

        if (!is_string($html) || trim($html) === '') {
            return $result;
        }

        $head = $html;
        if (preg_match('/<head\b[^>]*>([\s\S]*?)<\/head>/i', $html, $head_match)) {
            $head = $head_match[1];
        }

        if (preg_match('/<title\b[^>]*>([\s\S]*?)<\/title>/i', $head, $title_match)) {
            $result['title'] = self::cleanText(strip_tags($title_match[1]), 255);
        }

        if (preg_match_all('/<meta\b[^>]*>/i', $head, $meta_tags)) {
            $map = [
                'description'         => 'meta_description',
                'og:title'            => 'og_title',
                'og:description'      => 'og_description',
                'og:image'            => 'og_image',
                'og:type'             => 'og_type',
                'twitter:card'        => 'twitter_card',
                'twitter:title'       => 'twitter_title',
                'twitter:description' => 'twitter_description',
                'twitter:image'       => 'twitter_image',
                'robots'              => 'source_robots',
            ];
            foreach ($meta_tags[0] as $tag) {
                $attrs = self::parseAttributes($tag);
                $key = strtolower(trim((string) ($attrs['property'] ?? $attrs['name'] ?? '')));
                if (!isset($map[$key]) || !isset($attrs['content'])) {
                    continue;
                }
                $field = $map[$key];
                if ($result[$field] !== '') {
                    continue;
                }
                $value = self::cleanText($attrs['content'], 2000);
                if (in_array($field, ['og_image', 'twitter_image'], true)) {
                    $value = self::resolveHttpUrl($value, $base_url);
                }
                $result[$field] = $value;
            }
        }

        if (preg_match_all('/<link\b[^>]*>/i', $head, $link_tags)) {
            foreach ($link_tags[0] as $tag) {
                $attrs = self::parseAttributes($tag);
                if (strtolower(trim((string) ($attrs['rel'] ?? ''))) !== 'canonical') {
                    continue;
                }
                $result['source_canonical'] = self::resolveHttpUrl((string) ($attrs['href'] ?? ''), $base_url);
                break;
            }
        }

        return $result;
    }

    // -------------------------------------------------------------------------
    // Homepage seeding (one-time, on first crawl)
    // -------------------------------------------------------------------------

    /** Seeds metadata only when creating the site's first homepage row. No-op if row already exists. */
    public static function seedHomepage($CI, $site_id, array $metadata)
    {
        $site_id = (int) $site_id;
        if ($site_id < 1) {
            return false;
        }

        $existing = $CI->pitchsnap_model->get_homepage_page_for_site($site_id);
        if ($existing) {
            return false;
        }

        $page_id = $CI->pitchsnap_model->create_page($site_id, [
            'title'             => 'Home',
            'slug'              => 'home',
            'page_type'         => 'homepage',
            'status'            => 'draft',
            'generation_status' => 'generated',
            'meta_title'        => self::nullable($metadata['title'] ?? ''),
            'meta_description'  => self::nullable($metadata['meta_description'] ?? ''),
            'menu_primary'      => 0,
            'menu_footer'       => 0,
            'menu_order'        => 0,
            'noindex_page'      => 0,
            'is_home_page'      => 1,
        ]);
        if (!$page_id) {
            return false;
        }

        $social = [];
        foreach ([
            'og_title', 'og_description', 'og_image', 'og_type',
            'twitter_card', 'twitter_title', 'twitter_description', 'twitter_image',
        ] as $key) {
            $value = trim((string) ($metadata[$key] ?? ''));
            if ($value !== '') {
                $social[$key] = $value;
            }
        }
        if ($social) {
            $CI->pitchsnap_model->upsert_site_data(
                $site_id,
                self::HOMEPAGE_SOCIAL_KEY,
                json_encode($social, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            );
        }

        return (int) $page_id;
    }

    // -------------------------------------------------------------------------
    // Sitemap + robots.txt
    // -------------------------------------------------------------------------

    public static function buildSitemapXml($base_url, array $pages)
    {
        $base = rtrim((string) $base_url, '/');
        $urls = [];

        foreach ($pages as $page) {
            if ((string) self::pageValue($page, 'status') !== 'published'
                || (bool) self::pageValue($page, 'noindex_page')) {
                continue;
            }

            if ((string) self::pageValue($page, 'page_type') === 'homepage') {
                $url = $base . '/';
            } else {
                $path = trim((string) self::pageValue($page, 'published_path'), '/');
                if ($path === '') {
                    continue;
                }
                $url = $base . '/' . $path . '/';
            }
            $urls[$url] = true;
        }

        $rows = [];
        foreach (array_keys($urls) as $url) {
            $rows[] = '  <url><loc>' . htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></url>';
        }

        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
            . implode("\n", $rows) . "\n"
            . '</urlset>';
    }

    public static function buildRobotsTxt($base_url)
    {
        return "User-agent: *\nAllow: /\nSitemap: " . rtrim((string) $base_url, '/') . "/sitemap.xml\n";
    }

    /**
     * Rebuilds sitemap.xml and robots.txt for an HTML-published site.
     * Silently skips non-HTML or unpublished sites.
     *
     * WordPress note: when WP support is added, a parallel path should read
     * $site->publish_type === 'wordpress' and push via the WP connector instead.
     */
    public static function rebuildSiteFiles($CI, $site_id)
    {
        $site = $CI->pitchsnap_model->get_site_by_id((int) $site_id);
        if (!$site
            || ($site->status ?? '') !== 'published'
            || ($site->publish_type ?? 'html') !== 'html') {
            return false;
        }

        $after = strstr((string) ($site->domain ?? ''), '/sites/');
        $slug  = $after !== false ? substr($after, strlen('/sites/')) : '';
        if (!preg_match('/^[a-z0-9][a-z0-9\-]*$/', $slug)) {
            return false;
        }

        $custom   = $CI->pitchsnap_model->get_custom_domain_for_site($site->id);
        $platform = $CI->pitchsnap_model->get_platform_domain_for_site($site->id);
        $hostname = $custom ? ($custom->hostname ?? '') : ($platform->hostname ?? '');
        if ($hostname === '') {
            return false;
        }
        $base_url = 'https://' . $hostname;
        $pages    = $CI->pitchsnap_model->get_published_pages_for_site($site->id);

        if (!function_exists('clickfuzz_web_site_put')) {
            require_once FCPATH . 'modules/pitchsnap/helpers/pitchsnap_generation_helper.php';
        }
        $sitemap = clickfuzz_web_site_put($slug, 'sitemap.xml', self::buildSitemapXml($base_url, $pages));
        $robots  = clickfuzz_web_site_put($slug, 'robots.txt', self::buildRobotsTxt($base_url));

        return !empty($sitemap['success']) && !empty($robots['success']);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    private static function parseAttributes($tag)
    {
        $attrs = [];
        if (!preg_match_all(
            '/([a-zA-Z_:][a-zA-Z0-9_:.\-]*)\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'=<>`]+))/',
            $tag,
            $matches,
            PREG_SET_ORDER
        )) {
            return $attrs;
        }
        foreach ($matches as $match) {
            $value = $match[2] !== '' ? $match[2] : ($match[3] !== '' ? $match[3] : ($match[4] ?? ''));
            $attrs[strtolower($match[1])] = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return $attrs;
    }

    private static function resolveHttpUrl($value, $base_url)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        if (strncmp($value, '//', 2) === 0) {
            $scheme = parse_url($base_url, PHP_URL_SCHEME) ?: 'https';
            $value  = $scheme . ':' . $value;
        } elseif (!preg_match('#^https?://#i', $value)) {
            $base = parse_url($base_url);
            if (!$base || empty($base['host'])) {
                return '';
            }
            $origin = ($base['scheme'] ?? 'https') . '://' . $base['host'] . (!empty($base['port']) ? ':' . $base['port'] : '');
            if (strpos($value, '/') === 0) {
                $value = $origin . $value;
            } else {
                $dir   = preg_replace('#/[^/]*$#', '/', $base['path'] ?? '/');
                $value = $origin . $dir . $value;
            }
        }
        $parts = parse_url($value);
        return $parts && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && !empty($parts['host']) ? $value : '';
    }

    private static function cleanText($value, $max_length)
    {
        $collapsed = preg_replace('/\s+/u', ' ', (string) $value);
        $value = html_entity_decode(trim(is_string($collapsed) ? $collapsed : ''), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (function_exists('mb_substr')) {
            return mb_substr($value, 0, $max_length, 'UTF-8');
        }
        return substr($value, 0, $max_length);
    }

    private static function nullable($value)
    {
        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }

    private static function pageValue($page, $key)
    {
        return is_array($page) ? ($page[$key] ?? null) : ($page->{$key} ?? null);
    }
}

function clickfuzz_web_rebuild_seo_files($site_id)
{
    $CI =& get_instance();
    return SeoService::rebuildSiteFiles($CI, (int) $site_id);
}
