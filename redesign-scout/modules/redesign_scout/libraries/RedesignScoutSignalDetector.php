<?php

defined('BASEPATH') or exit('No direct script access allowed');

class RedesignScoutSignalDetector
{
    private $http;
    private $config;

    public function __construct($httpClient, array $config)
    {
        $this->http = $httpClient;
        $this->config = $config;
    }

    public function analyze(array $crawl)
    {
        $html = isset($crawl['body']) ? (string) $crawl['body'] : '';
        $finalUrl = isset($crawl['final_url']) ? $crawl['final_url'] : '';
        $lower = strtolower($html);
        $dom = $this->loadDom($html);
        $xpath = $dom ? new DOMXPath($dom) : null;
        $text = $this->visibleText($dom, $html);
        $signals = [];

        $add = function ($category, $key, $detected, $value, $evidence) use (&$signals) {
            $signals[] = [
                'category' => $category,
                'key' => $key,
                'detected' => (bool) $detected,
                'value' => $value,
                'evidence' => $this->cleanEvidence($evidence),
            ];
        };

        $title = $this->firstNodeText($xpath, '//title');
        $h1 = $this->firstNodeText($xpath, '//h1');
        $metaDescription = $this->metaContent($xpath, 'description');
        $generator = $this->metaContent($xpath, 'generator');

        preg_match_all('/(?:©|&copy;|copyright(?:\s*©)?)\s*((?:19|20)\d{2})(?:\s*(?:-|–|—|to)\s*((?:19|20)\d{2}))?/i', $html, $copyrightMatches, PREG_SET_ORDER);
        $years = [];
        foreach ($copyrightMatches as $match) {
            // A range describes continuing coverage; its effective year is the
            // range end, not the original publication year.
            $years[] = !empty($match[2]) ? (int) $match[2] : (int) $match[1];
        }
        $latestYear = $years ? max($years) : null;
        $stale = $latestYear !== null && $latestYear <= ((int) date('Y') - 4);
        $add('legacy', 'copyright_year', $latestYear !== null, $latestYear, $latestYear ? 'Latest copyright year: ' . $latestYear : 'No copyright year found');
        $add('legacy', 'copyright_stale', $stale, $latestYear, $stale ? 'Copyright © ' . $latestYear : 'Copyright is current or unavailable');
        $add('legacy', 'copyright_missing', $latestYear === null, null, $latestYear === null ? 'No copyright year detected' : 'Copyright year detected');

        $frontPage = preg_match('/frontpage|microsoftofficewebserver|_vti_[a-z]+/i', $html) === 1;
        $dreamweaver = preg_match('/dreamweaver|macromedia|mm_swapimage|mm_preloadimages/i', $html) === 1;
        $add('legacy', 'frontpage_artifact', $frontPage, $frontPage, $frontPage ? 'Microsoft FrontPage artifact detected' : 'No FrontPage artifact');
        $add('legacy', 'dreamweaver_artifact', $dreamweaver, $dreamweaver, $dreamweaver ? 'Dreamweaver/Macromedia artifact detected' : 'No Dreamweaver artifact');

        $platforms = $this->detectPlatforms($html, $generator);
        $add('legacy', 'platform_fingerprints', !empty($platforms), $platforms, $platforms ? implode(', ', $platforms) : 'No platform fingerprint detected');
        $legacyCms = $this->legacyCmsEvidence($generator);
        $add('legacy', 'legacy_cms_version', $legacyCms !== '', $generator, $legacyCms ?: 'No reliably old CMS version detected');

        $bootstrapVersion = $this->assetVersion($html, 'bootstrap');
        $oldBootstrap = $bootstrapVersion !== null && version_compare($bootstrapVersion, '4.0.0', '<');
        $add('legacy', 'bootstrap_version', $bootstrapVersion !== null, $bootstrapVersion, $bootstrapVersion ? 'Bootstrap ' . $bootstrapVersion . ' detected' : 'Bootstrap version not detected');
        $add('legacy', 'old_bootstrap', $oldBootstrap, $bootstrapVersion, $oldBootstrap ? 'Bootstrap ' . $bootstrapVersion . ' detected' : 'No old Bootstrap version detected');

        $jqueryVersion = $this->assetVersion($html, 'jquery');
        $oldJquery = $jqueryVersion !== null && version_compare($jqueryVersion, '3.0.0', '<');
        $add('legacy', 'jquery_version', $jqueryVersion !== null, $jqueryVersion, $jqueryVersion ? 'jQuery ' . $jqueryVersion . ' detected' : 'jQuery version not detected');
        $add('legacy', 'old_jquery', $oldJquery, $jqueryVersion, $oldJquery ? 'jQuery ' . $jqueryVersion . ' detected' : 'No old jQuery version detected');

        $flash = preg_match('/\.swf(?:[?"\']|$)|shockwave-flash|<object[^>]+flash/i', $html) === 1;
        $frames = $xpath ? $xpath->query('//frame|//frameset')->length : (preg_match('/<frameset|<frame\b/i', $html) ? 1 : 0);
        $tables = $xpath ? $xpath->query('//table')->length : substr_count($lower, '<table');
        $structuralTables = $this->structuralTableCount($xpath);
        $deprecatedCount = preg_match_all('/<(?:font|center|marquee|blink|basefont|big|strike|tt)\b/i', $html, $unused);
        $obsoleteBrowser = preg_match('/<!--[\s]*\[if\s+(?:lt|lte|gt|gte)?\s*IE|document\.all|navigator\.appName|attachEvent\s*\(/i', $html) === 1;
        $add('legacy', 'flash_reference', $flash, $flash, $flash ? 'Flash/SWF reference detected' : 'No Flash reference');
        $add('legacy', 'frames', $frames > 0, $frames, $frames ? $frames . ' frame/frameset elements' : 'No frames');
        $add('legacy', 'table_layout', $structuralTables > 0, $structuralTables, $structuralTables ? $structuralTables . ' likely structural tables' : 'No structural table evidence');
        $add('legacy', 'deprecated_html', $deprecatedCount > 0, $deprecatedCount, $deprecatedCount ? $deprecatedCount . ' deprecated HTML elements' : 'No deprecated HTML elements');
        $add('legacy', 'obsolete_browser_code', $obsoleteBrowser, $obsoleteBrowser, $obsoleteBrowser ? 'Legacy browser compatibility code detected' : 'No obsolete browser compatibility code');

        $viewport = $xpath && $xpath->query('//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="viewport"]')->length > 0;
        $mediaQueries = preg_match('/@media\s*(?:screen|\(|all)/i', $html) === 1;
        $containerQueries = preg_match('/@container\b|container-type\s*:/i', $html) === 1;
        $flexbox = preg_match('/display\s*:\s*(?:inline-)?flex\b/i', $html) === 1;
        $grid = preg_match('/display\s*:\s*(?:inline-)?grid\b/i', $html) === 1;
        $fixedWidth = preg_match('/<(?:html|body|main|div)\b[^>]*(?:id|class)=["\'][^"\']*(?:wrapper|page|site|container)[^"\']*["\'][^>]*style=["\'][^"\']*(?<!max-)(?:width|min-width)\s*:\s*(?:9\d{2}|[1-9]\d{3,})px/i', $html) === 1
            || preg_match('/<body\b[^>]*style=["\'][^"\']*(?<!max-)(?:width|min-width)\s*:\s*(?:9\d{2}|[1-9]\d{3,})px/i', $html) === 1
            || preg_match('/(?:^|[},])\s*(?:html|body|#(?:wrapper|page|site)|\.(?:wrapper|page-wrapper|site-wrapper))[^\{]*\{[^}]*?(?<!max-)(?:width|min-width)\s*:\s*(?:9\d{2}|[1-9]\d{3,})px/is', $html) === 1;
        $rigidImageCandidate = preg_match('/<img\b[^>]*(?:width=["\']?(?:8\d{2}|[1-9]\d{3,})|style=["\'][^"\']*(?<!max-)width\s*:\s*(?:8\d{2}|[1-9]\d{3,})px)/i', $html) === 1;
        $responsiveImageCss = preg_match('/(?:img[^\{]*\{[^}]*max-width\s*:\s*100%|\.img-fluid\b|<img\b[^>]*style=["\'][^"\']*max-width\s*:\s*100%)/is', $html) === 1;
        $rigidImages = $rigidImageCandidate && !$responsiveImageCss;
        $legacyNav = preg_match('/mm_showhidemenu|chromemenu|anylinkmenu|<table[^>]*(?:nav|menu)/i', $html) === 1;
        $modernResponsive = $mediaQueries || $containerQueries || $flexbox || $grid;
        $weakResponsive = (!$viewport && ($fixedWidth || $structuralTables > 0 || !$modernResponsive));
        $add('mobile', 'viewport_present', $viewport, $viewport, $viewport ? 'Viewport meta tag present' : 'Viewport meta tag missing');
        $add('mobile', 'viewport_missing', !$viewport, !$viewport, !$viewport ? 'Viewport meta tag missing' : 'Viewport meta tag present');
        $add('mobile', 'responsive_css_evidence', $modernResponsive, ['media_queries' => $mediaQueries, 'container_queries' => $containerQueries, 'flexbox' => $flexbox, 'grid' => $grid], $modernResponsive ? 'Responsive CSS evidence detected' : 'No strong responsive CSS evidence detected');
        $add('mobile', 'fixed_width_layout', $fixedWidth, $fixedWidth, $fixedWidth ? 'Large fixed/minimum pixel width detected' : 'No large fixed-width rule detected');
        $add('mobile', 'rigid_images', $rigidImages, $rigidImages, $rigidImages ? 'Large rigid image dimensions detected' : 'No large rigid image dimensions detected');
        $add('mobile', 'structural_tables', $structuralTables > 0, $structuralTables, $structuralTables ? 'Structural table layout evidence detected' : 'No structural tables');
        $add('mobile', 'legacy_navigation', $legacyNav, $legacyNav, $legacyNav ? 'Legacy navigation pattern detected' : 'No legacy navigation pattern');
        $add('mobile', 'weak_responsive_evidence', $weakResponsive, $weakResponsive, $weakResponsive ? 'Combined responsive evidence is weak' : 'Responsive evidence is not weak');

        $phone = preg_match('/(?:\+?1[\s.\-]?)?\(?\d{3}\)?[\s.\-]\d{3}[\s.\-]\d{4}/', $text, $phoneMatch) === 1;
        $tel = stripos($html, 'href="tel:') !== false || stripos($html, "href='tel:") !== false;
        $mailto = stripos($html, 'mailto:') !== false;
        $contactLink = $this->hasActionText($xpath, '/contact|get in touch/i') || preg_match('/href=["\'][^"\']*contact/i', $html) === 1;
        $forms = $xpath ? $xpath->query('//form')->length : substr_count($lower, '<form');
        $formText = $this->formText($xpath, $html);
        $contactForm = $forms > 0 && preg_match('/contact|message|email|phone/i', $formText) === 1;
        $quoteForm = $forms > 0 && preg_match('/quote|estimate|consultation|service request|get started/i', $formText) === 1;
        $primaryCta = $this->hasActionText($xpath, '/get (?:a )?(?:quote|estimate|started)|request (?:a )?(?:quote|estimate|service)|book (?:now|online|service)|schedule|call (?:now|today)|contact us/i');
        $reviews = preg_match('/\btestimonials?\b|\bcustomer reviews?\b|\bwhat (?:our )?customers say\b/i', $text) === 1;
        $serviceArea = preg_match('/\bservice areas?\b|\bareas we serve\b|\bserving (?:the )?[A-Z]/i', $text) === 1;
        $trust = preg_match('/\blicensed\b|\binsured\b|\bbonded\b|\baccredited\b|\byears? of experience\b|\bsatisfaction guarantee/i', $text) === 1;
        $chat = preg_match('/intercom|livechat|tawk\.to|crisp\.chat|hubspot-messages|chat-widget|drift\.com/i', $html) === 1;
        $booking = preg_match('/calendly|acuityscheduling|book(?:ing)?[-_ ]?(?:online|appointment)|schedule (?:online|now|service)/i', $html) === 1;
        $schema = preg_match('/application\/ld\+json/i', $html) === 1;
        $localBusiness = preg_match('/["\']@type["\']\s*:\s*["\'](?:LocalBusiness|HVACBusiness|HomeAndConstructionBusiness|ProfessionalService|Store|Restaurant)/i', $html) === 1;

        $add('conversion', 'visible_phone', $phone, $phone ? $phoneMatch[0] : null, $phone ? 'Visible phone number detected' : 'No visible phone number detected');
        $add('conversion', 'phone_missing', !$phone, !$phone, !$phone ? 'No visible phone number' : 'Visible phone number present');
        $add('conversion', 'click_to_call', $tel, $tel, $tel ? 'tel: link detected' : 'No tel: link detected');
        $add('conversion', 'click_to_call_missing', !$tel, !$tel, !$tel ? 'No click-to-call link' : 'Click-to-call link present');
        $add('conversion', 'email_link', $mailto, $mailto, $mailto ? 'mailto: link detected' : 'No mailto: link');
        $add('conversion', 'email_missing', !$mailto, !$mailto, !$mailto ? 'No email link' : 'Email link present');
        $add('conversion', 'contact_link', $contactLink, $contactLink, $contactLink ? 'Contact link/button detected' : 'No contact link/button');
        $add('conversion', 'contact_link_missing', !$contactLink, !$contactLink, !$contactLink ? 'No contact link/button' : 'Contact link present');
        $add('conversion', 'contact_form', $contactForm, $forms, $contactForm ? 'Contact form indicators detected' : 'No contact form indicators');
        $add('conversion', 'contact_form_missing', !$contactForm, !$contactForm, !$contactForm ? 'No contact form detected' : 'Contact form detected');
        $add('conversion', 'quote_form', $quoteForm, $quoteForm, $quoteForm ? 'Quote/estimate form indicators detected' : 'No quote/estimate form');
        $add('conversion', 'quote_form_missing', !$quoteForm, !$quoteForm, !$quoteForm ? 'No quote/estimate form' : 'Quote form detected');
        $add('conversion', 'primary_cta', $primaryCta, $primaryCta, $primaryCta ? 'Primary CTA language detected' : 'No clear primary CTA');
        $add('conversion', 'primary_cta_missing', !$primaryCta, !$primaryCta, !$primaryCta ? 'No clear primary CTA' : 'Primary CTA detected');
        $add('conversion', 'reviews_testimonials', $reviews, $reviews, $reviews ? 'Reviews/testimonials language detected' : 'No reviews/testimonials language');
        $add('conversion', 'reviews_missing', !$reviews, !$reviews, !$reviews ? 'No reviews/testimonials evidence' : 'Reviews evidence detected');
        $add('conversion', 'service_area_content', $serviceArea, $serviceArea, $serviceArea ? 'Service-area language detected' : 'No service-area language');
        $add('conversion', 'service_area_missing', !$serviceArea, !$serviceArea, !$serviceArea ? 'No service-area content detected' : 'Service-area content detected');
        $add('conversion', 'trust_indicators', $trust, $trust, $trust ? 'Trust indicators detected' : 'No trust indicators detected');
        $add('conversion', 'trust_indicators_missing', !$trust, !$trust, !$trust ? 'No trust indicators detected' : 'Trust indicators present');
        $add('conversion', 'chat_widget', $chat, $chat, $chat ? 'Chat widget fingerprint detected' : 'No chat widget fingerprint');
        $add('conversion', 'booking_link', $booking, $booking, $booking ? 'Booking/scheduling evidence detected' : 'No booking link detected');
        $add('conversion', 'booking_missing', !$booking, !$booking, !$booking ? 'No booking link detected' : 'Booking link detected');
        $add('conversion', 'schema_markup', $schema, $schema, $schema ? 'JSON-LD schema markup detected' : 'No JSON-LD schema markup');

        $isHttps = strtolower((string) parse_url($finalUrl, PHP_URL_SCHEME)) === 'https';
        $mixedCount = $isHttps ? preg_match_all('/(?:src|href)=["\']http:\/\//i', $html, $mixedMatches) : 0;
        $brokenImages = $this->countBrokenImages($xpath, $finalUrl);
        $status = isset($crawl['status']) ? (int) $crawl['status'] : 0;
        $responseTime = isset($crawl['total_time_ms']) ? (int) $crawl['total_time_ms'] : (int) $crawl['response_time_ms'];
        $responseSize = isset($crawl['response_size']) ? (int) $crawl['response_size'] : strlen($html);
        $add('technical', 'http_status', true, $status, 'HTTP status ' . $status);
        $add('technical', 'http_error', $status >= 400 || $status === 0, $status, ($status >= 400 || $status === 0) ? 'Homepage returned an error status' : 'Homepage returned a non-error status');
        $add('technical', 'https', $isHttps, $isHttps, $isHttps ? 'Final URL uses HTTPS' : 'Final URL does not use HTTPS');
        $add('technical', 'https_missing', !$isHttps, !$isHttps, !$isHttps ? 'HTTPS missing' : 'HTTPS present');
        $add('technical', 'redirect_count', true, (int) $crawl['redirect_count'], (int) $crawl['redirect_count'] . ' redirects followed');
        $add('technical', 'mixed_content', $mixedCount > 0, $mixedCount, $mixedCount ? $mixedCount . ' HTTP resources referenced by HTTPS page' : 'No obvious mixed-content resources');
        $add('technical', 'broken_images', $brokenImages > 0, $brokenImages, $brokenImages ? $brokenImages . ' sampled images failed' : 'No sampled broken images');
        $add('technical', 'title', $title !== '', $title, $title !== '' ? 'Title: ' . $title : 'Title missing');
        $add('technical', 'title_missing', $title === '', $title === '', $title === '' ? 'Title missing' : 'Title present');
        $add('technical', 'meta_description', $metaDescription !== '', $metaDescription, $metaDescription !== '' ? 'Meta description present' : 'Meta description missing');
        $add('technical', 'meta_description_missing', $metaDescription === '', $metaDescription === '', $metaDescription === '' ? 'Meta description missing' : 'Meta description present');
        $add('technical', 'h1', $h1 !== '', $h1, $h1 !== '' ? 'H1: ' . $h1 : 'H1 missing');
        $add('technical', 'h1_missing', $h1 === '', $h1 === '', $h1 === '' ? 'H1 missing' : 'H1 present');
        $add('technical', 'localbusiness_schema', $localBusiness, $localBusiness, $localBusiness ? 'LocalBusiness-family schema detected' : 'No LocalBusiness schema');
        $add('technical', 'localbusiness_schema_missing', !$localBusiness, !$localBusiness, !$localBusiness ? 'No LocalBusiness schema' : 'LocalBusiness schema present');
        $add('technical', 'response_time_ms', true, $responseTime, 'Homepage response time: ' . $responseTime . ' ms');
        $add('technical', 'slow_response', $responseTime > 3000, $responseTime, $responseTime > 3000 ? 'Homepage response exceeded 3 seconds' : 'Homepage response was within 3 seconds');
        $add('technical', 'response_size_bytes', true, $responseSize, 'Homepage response size: ' . $responseSize . ' bytes');
        $add('technical', 'large_homepage', $responseSize > 1572864, $responseSize, $responseSize > 1572864 ? 'Homepage exceeded 1.5 MB' : 'Homepage was within 1.5 MB');

        return ['site_name' => $title !== '' ? $title : ($h1 !== '' ? $h1 : null), 'signals' => $signals];
    }

    private function loadDom($html)
    {
        if (!class_exists('DOMDocument') || trim($html) === '') {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $loaded = $dom->loadHTML((string) $html, LIBXML_NONET | LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        return $loaded ? $dom : null;
    }

    private function visibleText($dom, $html)
    {
        if (!$dom) {
            return trim(preg_replace('/\s+/', ' ', strip_tags($html)));
        }
        $clone = clone $dom;
        $xpath = new DOMXPath($clone);
        foreach ($xpath->query('//script|//style|//noscript|//template') as $node) {
            $node->parentNode->removeChild($node);
        }
        return trim(preg_replace('/\s+/', ' ', $clone->textContent));
    }

    private function firstNodeText($xpath, $query)
    {
        if (!$xpath) {
            return '';
        }
        $nodes = $xpath->query($query);
        return $nodes && $nodes->length ? trim(preg_replace('/\s+/', ' ', $nodes->item(0)->textContent)) : '';
    }

    private function metaContent($xpath, $name)
    {
        if (!$xpath) {
            return '';
        }
        $query = '//meta[translate(@name,"ABCDEFGHIJKLMNOPQRSTUVWXYZ","abcdefghijklmnopqrstuvwxyz")="' . strtolower($name) . '"]/@content';
        $nodes = $xpath->query($query);
        return $nodes && $nodes->length ? trim($nodes->item(0)->nodeValue) : '';
    }

    private function detectPlatforms($html, $generator)
    {
        $haystack = strtolower($html . ' ' . $generator);
        $patterns = [
            'WordPress' => '/wp-content|wordpress/', 'Joomla' => '/joomla/',
            'Drupal' => '/drupal|sites\/default\/files/', 'Wix' => '/wixstatic|wix\.com/',
            'Squarespace' => '/squarespace/', 'Weebly' => '/weebly/',
            'GoDaddy Website Builder' => '/godaddysites|websitebuilder\.godaddy/',
        ];
        $found = [];
        foreach ($patterns as $name => $pattern) {
            if (preg_match($pattern, $haystack)) {
                $found[] = $name;
            }
        }
        return $found;
    }

    private function legacyCmsEvidence($generator)
    {
        if (preg_match('/WordPress\s+([0-9.]+)/i', $generator, $m) && version_compare($m[1], '5.0', '<')) {
            return 'Legacy WordPress generator version ' . $m[1];
        }
        if (preg_match('/Joomla!?\s*[- ]?\s*([0-9.]+)/i', $generator, $m) && version_compare($m[1], '4.0', '<')) {
            return 'Legacy Joomla generator version ' . $m[1];
        }
        if (preg_match('/Drupal\s+([0-9.]+)/i', $generator, $m) && version_compare($m[1], '9.0', '<')) {
            return 'Legacy Drupal generator version ' . $m[1];
        }
        return '';
    }

    private function assetVersion($html, $asset)
    {
        $pattern = $asset === 'jquery'
            ? '/jquery(?:[-.]|\.min\.)?([0-9]+\.[0-9]+(?:\.[0-9]+)?)/i'
            : '/bootstrap(?:[-.]|\.min\.)?([0-9]+\.[0-9]+(?:\.[0-9]+)?)/i';
        return preg_match($pattern, $html, $match) ? $match[1] : null;
    }

    private function structuralTableCount($xpath)
    {
        if (!$xpath) {
            return 0;
        }
        $count = 0;
        foreach ($xpath->query('//table') as $table) {
            $role = strtolower($table->getAttribute('role'));
            $class = strtolower($table->getAttribute('class'));
            if ($role === 'presentation' || strpos($class, 'layout') !== false || !$table->getElementsByTagName('th')->length) {
                $count++;
            }
        }
        return $count;
    }

    private function formText($xpath, $html)
    {
        if (!$xpath) {
            return $html;
        }
        $parts = [];
        foreach ($xpath->query('//form') as $form) {
            $parts[] = $form->textContent . ' ' . $form->getAttribute('action');
            foreach ($form->getElementsByTagName('input') as $input) {
                $parts[] = $input->getAttribute('name') . ' ' . $input->getAttribute('placeholder') . ' ' . $input->getAttribute('value');
            }
        }
        return implode(' ', $parts);
    }

    private function hasActionText($xpath, $pattern)
    {
        if (!$xpath) {
            return false;
        }
        foreach ($xpath->query('//a|//button') as $node) {
            $text = trim(preg_replace('/\s+/', ' ', $node->textContent));
            if ($text !== '' && preg_match($pattern, $text)) {
                return true;
            }
        }
        return false;
    }

    private function countBrokenImages($xpath, $baseUrl)
    {
        if (!$xpath || !$baseUrl) {
            return 0;
        }
        $baseHost = strtolower((string) parse_url($baseUrl, PHP_URL_HOST));
        $urls = [];
        foreach ($xpath->query('//img') as $image) {
            $src = trim($image->getAttribute('src'));
            if ($src === '' || strpos($src, 'data:') === 0) {
                continue;
            }
            $resolved = $this->resolveUrl($baseUrl, $src);
            if (strtolower((string) parse_url($resolved, PHP_URL_HOST)) !== $baseHost) {
                continue;
            }
            $urls[$resolved] = true;
            if (count($urls) >= (int) $this->config['max_image_probes']) {
                break;
            }
        }
        $broken = 0;
        foreach (array_keys($urls) as $url) {
            if (!empty($this->config['request_delay_ms'])) {
                usleep((int) $this->config['request_delay_ms'] * 1000);
            }
            $result = $this->http->probe($url);
            if (empty($result['ok']) || (int) $result['status'] >= 400) {
                $broken++;
            }
        }
        return $broken;
    }

    private function resolveUrl($base, $relative)
    {
        if (preg_match('#^https?://#i', $relative)) {
            return $relative;
        }
        $parts = parse_url($base);
        if (strpos($relative, '//') === 0) {
            return $parts['scheme'] . ':' . $relative;
        }
        $origin = $parts['scheme'] . '://' . $parts['host'];
        if (strpos($relative, '/') === 0) {
            return $origin . $relative;
        }
        $path = isset($parts['path']) ? $parts['path'] : '/';
        return $origin . rtrim(str_replace('\\', '/', dirname($path)), '/') . '/' . $relative;
    }

    private function cleanEvidence($evidence)
    {
        $evidence = trim(preg_replace('/\s+/', ' ', (string) $evidence));
        return strlen($evidence) > 500 ? substr($evidence, 0, 497) . '...' : $evidence;
    }
}
