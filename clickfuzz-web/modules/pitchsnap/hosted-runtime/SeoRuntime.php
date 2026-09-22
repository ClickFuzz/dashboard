<?php

/**
 * Pure runtime transformer for ClickFuzz-owned SEO tags.
 * Reads page metadata from DB and injects authoritative <head> tags.
 * HTML-only: this file is only loaded by the hosted-runtime index.php.
 *
 * WordPress note: WP manages its own head via wp_head hooks. When WP support
 * is added, equivalent logic should be wired through the WP connector rather
 * than through this class.
 */
class SeoRuntime
{
    /** Load page-level SEO data before the DB connection is closed. */
    public static function loadPageMetadata($db, $site_id, $request_uri)
    {
        $page   = [];
        $social = [];

        $request_path   = parse_url((string) $request_uri, PHP_URL_PATH);
        $published_path = is_string($request_path) ? trim($request_path, '/') : '';

        if ($published_path === 'index.html' || $published_path === 'index.htm') {
            $published_path = '';
        } elseif (preg_match('#/index\.html?$#i', $published_path)) {
            $published_path = preg_replace('#/index\.html?$#i', '', $published_path);
        }

        $extension = strtolower(pathinfo($published_path, PATHINFO_EXTENSION));
        if ($extension !== '' && !in_array($extension, ['html', 'htm'], true)) {
            return [$page, $social];
        }

        if ($published_path === '') {
            // Homepage: try page_type = 'homepage' first, then any published page
            // with an empty published_path (covers older sites pre-dating page_type).
            foreach ([
                "SELECT title, page_type, meta_title, meta_description, noindex_page, published_path
                 FROM tblpitchsnap_pages
                 WHERE site_id = ? AND status = 'published' AND page_type = 'homepage'
                 ORDER BY id ASC LIMIT 1",
                "SELECT title, page_type, meta_title, meta_description, noindex_page, published_path
                 FROM tblpitchsnap_pages
                 WHERE site_id = ? AND status = 'published' AND (published_path = '' OR published_path IS NULL)
                 ORDER BY id ASC LIMIT 1",
            ] as $sql) {
                $stmt = $db->prepare($sql);
                if (!$stmt) continue;
                $stmt->bind_param('i', $site_id);
                $stmt->execute();
                $stmt->bind_result($title, $page_type, $meta_title, $meta_description, $noindex, $path);
                if ($stmt->fetch()) {
                    $page = [
                        'title'            => $title,
                        'page_type'        => 'homepage',
                        'meta_title'       => $meta_title,
                        'meta_description' => $meta_description,
                        'noindex_page'     => (int) $noindex,
                        'published_path'   => '',
                    ];
                }
                $stmt->close();
                if (!empty($page)) break;
            }
            // No page record at all — synthesize a minimal entry so OG/social
            // and canonical can still be injected for sites without page rows.
            if (empty($page)) {
                $page = [
                    'title'            => '',
                    'page_type'        => 'homepage',
                    'meta_title'       => '',
                    'meta_description' => '',
                    'noindex_page'     => 0,
                    'published_path'   => '',
                ];
            }
        } else {
            $stmt = $db->prepare(
                "SELECT title, page_type, meta_title, meta_description, noindex_page, published_path
                 FROM tblpitchsnap_pages
                 WHERE site_id = ? AND status = 'published' AND published_path = ?
                 ORDER BY id ASC LIMIT 1"
            );
            if ($stmt) {
                $stmt->bind_param('is', $site_id, $published_path);
                $stmt->execute();
                $stmt->bind_result($title, $page_type, $meta_title, $meta_description, $noindex, $path);
                if ($stmt->fetch()) {
                    $page = [
                        'title'            => $title,
                        'page_type'        => $page_type,
                        'meta_title'       => $meta_title,
                        'meta_description' => $meta_description,
                        'noindex_page'     => (int) $noindex,
                        'published_path'   => $path,
                    ];
                }
                $stmt->close();
            }
        }

        if ($page && ($page['page_type'] ?? '') === 'homepage') {
            $key  = 'seo.homepage_social';
            $stmt = $db->prepare(
                'SELECT value FROM tblpitchsnap_site_data WHERE site_id = ? AND data_key = ? LIMIT 1'
            );
            if ($stmt) {
                $stmt->bind_param('is', $site_id, $key);
                $stmt->execute();
                $stmt->bind_result($social_json);
                if ($stmt->fetch()) {
                    $decoded = json_decode((string) $social_json, true);
                    if (is_array($decoded)) {
                        $social = $decoded;
                    }
                }
                $stmt->close();
            }
        }

        return [$page, $social];
    }

    /**
     * Replace/inject ClickFuzz-owned SEO tags in the <head>.
     * Preserves all unrelated tags including Schema JSON-LD.
     */
    public static function apply($html, array $page, array $social, $host)
    {
        if (!is_string($html) || $html === '') {
            return $html;
        }
        // page can be empty for inner pages with no DB record — still inject
        // OG/social and canonical if we have them; skip only on truly empty HTML.
        if (empty($page)) {
            $page = [];
        }
        if (!preg_match('/<head\b[^>]*>[\s\S]*?<\/head>/i', $html, $head_match, PREG_OFFSET_CAPTURE)) {
            return $html;
        }

        $head        = $head_match[0][0];
        $title       = self::text($page['meta_title'] ?? '') ?: self::text($page['title'] ?? '');
        $description = self::text($page['meta_description'] ?? '');
        $canonical   = self::canonicalUrl($host, $page);
        $og_title    = self::text($social['og_title'] ?? '') ?: $title;
        $og_desc     = self::text($social['og_description'] ?? '') ?: $description;
        $og_image    = self::httpUrl($social['og_image'] ?? '') ?: self::httpUrl($social['twitter_image'] ?? '');
        $og_type     = self::text($social['og_type'] ?? '') ?: 'website';
        $tw_title    = self::text($social['twitter_title'] ?? '') ?: $og_title;
        $tw_desc     = self::text($social['twitter_description'] ?? '') ?: $og_desc;
        $tw_image    = self::httpUrl($social['twitter_image'] ?? '') ?: $og_image;
        $tw_card     = self::text($social['twitter_card'] ?? '') ?: ($tw_image ? 'summary_large_image' : 'summary');

        // Remove prior ClickFuzz SEO block and legacy/AI-generated tags so
        // repeated application stays idempotent.
        $head = preg_replace(
            '/\s*<!-- clickfuzz-seo:start -->[\s\S]*?<!-- clickfuzz-seo:end -->\s*/i',
            "\n",
            $head
        );
        $head = preg_replace('/<title\b[^>]*>[\s\S]*?<\/title\s*>/i', '', $head);
        foreach (['description', 'robots', 'twitter:card', 'twitter:title', 'twitter:description', 'twitter:image'] as $name) {
            $head = self::removeMeta($head, 'name', $name);
        }
        foreach (['og:title', 'og:description', 'og:image', 'og:url', 'og:type'] as $prop) {
            $head = self::removeMeta($head, 'property', $prop);
        }
        $head = preg_replace(
            '/<link\b(?=[^>]*\brel\s*=\s*(?:"canonical"|\'canonical\'|canonical)(?=\s|\/?>))[^>]*>/i',
            '',
            $head
        );

        $tags = [];
        if ($title !== '') {
            $tags[] = '<title>' . self::escape($title) . '</title>';
        }
        if ($description !== '') {
            $tags[] = '<meta name="description" content="' . self::escape($description) . '">';
        }
        if ($canonical !== '') {
            $tags[] = '<link rel="canonical" href="' . self::escape($canonical) . '">';
        }
        if (!empty($page['noindex_page'])) {
            $tags[] = '<meta name="robots" content="noindex, nofollow">';
        }
        if ($og_title !== '') {
            $tags[] = '<meta property="og:title" content="' . self::escape($og_title) . '">';
        }
        if ($og_desc !== '') {
            $tags[] = '<meta property="og:description" content="' . self::escape($og_desc) . '">';
        }
        if ($og_image !== '') {
            $tags[] = '<meta property="og:image" content="' . self::escape($og_image) . '">';
        }
        if ($canonical !== '') {
            $tags[] = '<meta property="og:url" content="' . self::escape($canonical) . '">';
        }
        if ($og_type !== '') {
            $tags[] = '<meta property="og:type" content="' . self::escape($og_type) . '">';
        }
        if ($tw_card !== '') {
            $tags[] = '<meta name="twitter:card" content="' . self::escape($tw_card) . '">';
        }
        if ($tw_title !== '') {
            $tags[] = '<meta name="twitter:title" content="' . self::escape($tw_title) . '">';
        }
        if ($tw_desc !== '') {
            $tags[] = '<meta name="twitter:description" content="' . self::escape($tw_desc) . '">';
        }
        if ($tw_image !== '') {
            $tags[] = '<meta name="twitter:image" content="' . self::escape($tw_image) . '">';
        }

        $block = '<!-- clickfuzz-seo:start -->' . "\n"
            . implode("\n", $tags) . "\n"
            . '<!-- clickfuzz-seo:end -->';
        $head = preg_replace('/\s*<\/head\s*>/i', "\n" . $block . "\n</head>", $head, 1);

        return substr_replace($html, $head, $head_match[0][1], strlen($head_match[0][0]));
    }

    private static function canonicalUrl($host, array $page)
    {
        $host = strtolower(trim((string) $host));
        if (!preg_match('/^(?:[a-z0-9](?:[a-z0-9\-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $host)) {
            return '';
        }
        if (($page['page_type'] ?? '') === 'homepage') {
            return 'https://' . $host . '/';
        }
        $path = trim((string) ($page['published_path'] ?? ''), '/');
        return $path === '' ? '' : 'https://' . $host . '/' . $path . '/';
    }

    private static function removeMeta($head, $attribute, $value)
    {
        $quoted = preg_quote($value, '/');
        return preg_replace(
            '/<meta\b(?=[^>]*\b' . preg_quote($attribute, '/') . '\s*=\s*(?:"'
                . $quoted . '"|\'' . $quoted . '\'|' . $quoted . ')(?=\s|\/?>))[^>]*>/i',
            '',
            $head
        );
    }

    private static function httpUrl($value)
    {
        $value = trim((string) $value);
        $parts = parse_url($value);
        return $parts && in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            && !empty($parts['host']) ? $value : '';
    }

    private static function text($value)
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', '', (string) $value);
        return trim(is_string($clean) ? $clean : '');
    }

    private static function escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
