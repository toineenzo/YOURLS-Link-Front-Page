<?php
/**
 * Helpers used by the public views: Markdown, link / social / image-grid
 * resolution, vCards and the per-page <head> styles.
 */

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH')) {
    die();
}

/* ---------------------------------------------------------------------------
 * Markdown
 * ------------------------------------------------------------------------ */

/**
 * Parsedown with inline HTML allowed: the admin is the only author of these
 * texts, the same trust level as the Custom CSS and footer HTML fields.
 */
function lfp_parsedown(): \Parsedown
{
    static $instance = null;
    if ($instance === null) {
        require_once LFP_DIR . '/includes/Parsedown.php';
        $instance = new \Parsedown();
        $instance->setMarkupEscaped(false);
        $instance->setBreaksEnabled(true);
        $instance->setSafeMode(false);
    }
    return $instance;
}

/** Multi-line Markdown / HTML (descriptions, About text). */
function lfp_render_text(string $text): string
{
    $text = trim($text);
    return $text === '' ? '' : lfp_parsedown()->text($text);
}

/** Single-line Markdown without a block wrapper (titles). */
function lfp_render_inline(string $text): string
{
    $text = trim($text);
    return $text === '' ? '' : lfp_parsedown()->line($text);
}

/* ---------------------------------------------------------------------------
 * Static data
 * ------------------------------------------------------------------------ */

/**
 * Google Fonts for the admin picker: the bundled popular fonts first, then the
 * full Google catalogue. The catalogue is fetched at most once a week and kept
 * as a JSON file in uploads/ (not as an option, which YOURLS would load on
 * every redirect). Without a connection the bundled list is used.
 */
function lfp_get_google_fonts(): array
{
    static $fonts = null;
    if ($fonts !== null) {
        return $fonts;
    }
    $bundled = require LFP_DIR . '/includes/google-fonts.php';
    $bundled = is_array($bundled) ? $bundled : [];

    $file = lfp_uploads_dir() . '/google-fonts.json';
    if (!is_file($file) || filemtime($file) < time() - 7 * 86400) {
        $res     = yourls_http_get('https://fonts.google.com/metadata/fonts', [], [], ['timeout' => 8]);
        $fetched = is_object($res) && (int) ($res->status_code ?? 0) === 200 ? lfp_parse_google_fonts((string) $res->body) : [];
        if ($fetched !== []) {
            @file_put_contents($file, json_encode($fetched));
        } else {
            // Keep what we have and try again tomorrow.
            is_file($file) || @file_put_contents($file, '[]');
            @touch($file, time() - 6 * 86400);
        }
    }
    $catalogue = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];

    $fonts = [];
    foreach (array_merge($bundled, is_array($catalogue) ? $catalogue : []) as $f) {
        $fonts[$f['family']] ??= $f;
    }
    return $fonts = array_values($fonts);
}

/** Family + category list from Google's font metadata JSON; [] when unreadable. */
function lfp_parse_google_fonts(string $body): array
{
    $start = strpos($body, '{');
    $data  = $start === false ? null : json_decode(substr($body, $start), true);
    $out   = [];
    foreach ((array) ($data['familyMetadataList'] ?? []) as $f) {
        if (is_array($f) && is_string($f['family'] ?? null) && $f['family'] !== '') {
            $out[] = [
                'family'   => $f['family'],
                'category' => strtolower(str_replace(' ', '-', (string) ($f['category'] ?? ''))),
            ];
        }
    }
    return $out;
}

function lfp_get_social_platforms(): array
{
    static $platforms = null;
    if ($platforms === null) {
        $loaded = require LFP_DIR . '/includes/social-platforms.php';
        $platforms = is_array($loaded) ? $loaded : [];
    }
    return $platforms;
}

function lfp_render_social_icon(string $platform_key): string
{
    $platforms = lfp_get_social_platforms();
    if (!isset($platforms[$platform_key])) {
        return '';
    }
    return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">' . $platforms[$platform_key]['svg'] . '</svg>';
}

/* ---------------------------------------------------------------------------
 * YOURLS link data
 * ------------------------------------------------------------------------ */

function lfp_get_link_data(string $keyword): ?array
{
    if (!yourls_keyword_is_taken($keyword)) {
        return null;
    }
    $url   = yourls_get_keyword_longurl($keyword);
    $title = yourls_get_keyword_title($keyword);
    if (!is_string($url) || $url === '') {
        return null;
    }
    return [
        'keyword'   => $keyword,
        'long_url'  => $url,
        'short_url' => yourls_link($keyword),
        'title'     => is_string($title) ? $title : '',
    ];
}

function lfp_get_all_yourls_links(): array
{
    global $ydb;
    $table = defined('YOURLS_DB_TABLE_URL') ? YOURLS_DB_TABLE_URL : 'yourls_url';
    try {
        $rows = $ydb->fetchObjects("SELECT keyword, url, title FROM `$table` ORDER BY timestamp DESC LIMIT 5000");
    } catch (\Throwable) {
        return [];
    }
    return is_array($rows) ? $rows : [];
}

/**
 * Google s2/favicons URL for a destination. Mirrors faviconFor() in admin.js
 * so quick-add and the admin's favicon button give the same default image.
 */
function lfp_favicon_for_url(string $url): string
{
    if ($url === '') {
        return '';
    }
    $host = parse_url($url, PHP_URL_HOST);
    if ((!is_string($host) || $host === '') && preg_match('#^(?:https?://)?([^/?\#]+)#i', $url, $m) === 1) {
        $host = $m[1];
    }
    if (!is_string($host) || $host === '') {
        return '';
    }
    return 'https://www.google.com/s2/favicons?sz=128&domain=' . urlencode($host);
}

/** Bare hostname, used as a title fallback so Parsedown never auto-links a URL inside the card. */
function lfp_host_label(string $url): string
{
    $host = parse_url($url, PHP_URL_HOST);
    $host = is_string($host) ? preg_replace('/^www\./i', '', $host) : '';
    return is_string($host) && $host !== '' ? $host : $url;
}

/**
 * Resolve a stored link item to what the card renders. Returns null when the
 * link should not be shown (hidden, or its shortlink no longer exists).
 */
function lfp_resolve_link(array $item): ?array
{
    if (!empty($item['hidden'])) {
        return null;
    }
    $title = trim((string) ($item['title'] ?? ''));

    if (($item['source'] ?? 'keyword') === 'url') {
        $url = trim((string) ($item['url'] ?? ''));
        if ($url === '') {
            return null;
        }
        $href = $url; // direct destination — no YOURLS click tracking
        $title = $title !== '' ? $title : lfp_host_label($url);
    } else {
        $keyword = (string) ($item['keyword'] ?? '');
        $data    = $keyword !== '' ? lfp_get_link_data($keyword) : null;
        if ($data === null) {
            return null;
        }
        $href = $data['short_url'];
        if ($title === '') {
            $title = $data['title'] !== '' ? $data['title'] : lfp_host_label($data['long_url']);
        }
    }

    return [
        'id'          => (string) ($item['id'] ?? ''),
        'title'       => $title,
        'description' => (string) ($item['description'] ?? ''),
        'image'       => (string) ($item['image'] ?? ''),
        'url'         => $href,
    ];
}

function lfp_resolve_target(array $entry): string
{
    if (($entry['source'] ?? 'url') === 'keyword') {
        $keyword = (string) ($entry['keyword'] ?? '');
        return $keyword !== '' && yourls_keyword_is_taken($keyword) ? (string) yourls_link($keyword) : '';
    }
    return trim((string) ($entry['url'] ?? ''));
}

function lfp_resolve_social(array $entry): ?array
{
    $platforms = lfp_get_social_platforms();
    $platform  = (string) ($entry['platform'] ?? '');
    $url       = lfp_resolve_target($entry);
    if (!isset($platforms[$platform]) || $url === '') {
        return null;
    }
    $label = trim((string) ($entry['label'] ?? ''));
    return [
        'platform' => $platform,
        'name'     => $platforms[$platform]['name'],
        'color'    => $platforms[$platform]['color'],
        'url'      => $url,
        'label'    => $label !== '' ? $label : $platforms[$platform]['name'],
    ];
}

function lfp_resolve_image_grid(array $entry): ?array
{
    $url   = lfp_resolve_target($entry);
    $image = trim((string) ($entry['image'] ?? ''));
    if ($url === '' || $image === '') {
        return null;
    }
    return [
        'id'        => (string) ($entry['id'] ?? ''),
        'url'       => $url,
        'image'     => $image,
        'title'     => trim((string) ($entry['title'] ?? '')),
        'show_mode' => lfp_pick($entry['show_mode'] ?? 'always', ['always', 'hover', 'never'], 'always'),
    ];
}

/* ---------------------------------------------------------------------------
 * vCard
 * ------------------------------------------------------------------------ */

/**
 * Build a vCard 3.0 payload from a sanitized contact array. Returns null
 * when the contact is empty.
 */
function lfp_build_vcard(array $contact, ?string $org_label = null): ?string
{
    $name    = trim((string) ($contact['name']    ?? ''));
    $phone   = trim((string) ($contact['phone']   ?? ''));
    $email   = trim((string) ($contact['email']   ?? ''));
    $website = trim((string) ($contact['website'] ?? ''));
    // The address may hold Markdown/HTML for the page; the vCard gets plain text.
    $address = trim(html_entity_decode(strip_tags(lfp_render_text((string) ($contact['address'] ?? ''))), ENT_QUOTES | ENT_HTML5, 'UTF-8'));

    if ($name === '' && $phone === '' && $email === '' && $website === '' && $address === '') {
        return null;
    }

    $escape = static fn(string $v): string => str_replace(
        ["\\", ',', ';', "\r\n", "\n"],
        ['\\\\', '\\,', '\\;', '\\n', '\\n'],
        $v,
    );
    $work = $org_label !== null && $org_label !== '';

    $lines = ['BEGIN:VCARD', 'VERSION:3.0'];
    if ($name !== '') {
        $lines[] = 'FN:' . $escape($name);
        // Best-effort split: last word is family name, the rest given name.
        $parts  = preg_split('/\s+/', $name) ?: [$name];
        $family = count($parts) > 1 ? array_pop($parts) : '';
        $lines[] = 'N:' . $escape($family) . ';' . $escape(implode(' ', $parts)) . ';;;';
    }
    if ($work) {
        $lines[] = 'ORG:' . $escape($org_label);
    }
    if ($phone !== '')   $lines[] = 'TEL;TYPE=' . ($work ? 'WORK' : 'CELL') . ',VOICE:' . $escape($phone);
    if ($email !== '')   $lines[] = 'EMAIL;TYPE=' . ($work ? 'WORK' : 'HOME') . ',INTERNET:' . $escape($email);
    if ($website !== '') $lines[] = 'URL:' . $escape($website);
    if ($address !== '') $lines[] = 'ADR;TYPE=' . ($work ? 'WORK' : 'HOME') . ':;;' . $escape($address) . ';;;;';
    $lines[] = 'END:VCARD';

    return implode("\r\n", $lines) . "\r\n";
}

/* ---------------------------------------------------------------------------
 * Page <head> styles (shared by the link page and the 404 page)
 * ------------------------------------------------------------------------ */

/**
 * [<link>/<style> tags, font-family stack] for one font setting group
 * ("font_" for body text, "heading_font_" for titles). $stack is the
 * system stack used as the fallback.
 */
function lfp_font_css(array $a, string $p, string $face, string $stack): array
{
    $source = (string) $a[$p . 'source'];
    if ($source === 'google' && trim((string) $a[$p . 'google']) !== '') {
        $family  = lfp_sanitize_css_text((string) $a[$p . 'google']);
        $weights = preg_replace('/[^0-9;]/', '', (string) $a[$p . 'google_weights']) ?: '400';
        $href    = 'https://fonts.googleapis.com/css2?family=' . str_replace('%20', '+', rawurlencode($family)) . ':wght@' . $weights . '&display=swap';
        return [
            '<link rel="preconnect" href="https://fonts.googleapis.com">'
            . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
            . '<link href="' . yourls_esc_attr($href) . '" rel="stylesheet">',
            '"' . str_replace('"', '', $family) . '", ' . $stack,
        ];
    }
    if ($source === 'custom' && trim((string) $a[$p . 'custom_url']) !== '') {
        $format = preg_replace('/[^a-z0-9]/i', '', (string) $a[$p . 'custom_format']) ?: 'woff2';
        return [
            '<style>@font-face{font-family:"' . $face . '";src:url("' . yourls_esc_url((string) $a[$p . 'custom_url']) . '") format("' . $format . '");font-display:swap;}</style>',
            '"' . $face . '", ' . $stack,
        ];
    }
    return ['', $stack];
}

/**
 * Font <link>/<style> tags plus the inline <style> with all CSS variables,
 * the background image and the page's custom CSS.
 */
function lfp_page_head_styles(array $a): string
{
    $body_stack = lfp_sanitize_css_text((string) $a['font_family']);
    [$font_assets, $font_stack] = lfp_font_css($a, 'font_', 'LFPCustom', $body_stack);

    $heading_stack = '';
    if ($a['heading_font_source'] !== 'same') {
        $heading_base = lfp_sanitize_css_text((string) $a['heading_font_family']) ?: $body_stack;
        [$heading_assets, $heading_stack] = lfp_font_css($a, 'heading_font_', 'LFPCustomHeading', $heading_base);
        $font_assets .= $heading_assets;
    }

    $round = static fn(bool $on): string => $on ? '999px' : (string) $a['border_radius'];
    $vars = [
        '--lfp-bg'              => $a['background_color'],
        '--lfp-fg'              => $a['text_color'],
        '--lfp-muted'           => $a['muted_color'],
        '--lfp-card'            => $a['card_background'],
        '--lfp-card-hover'      => $a['card_hover'],
        '--lfp-accent'          => $a['accent_color'],
        '--lfp-radius'          => $a['border_radius'],
        '--lfp-page-max'        => $a['page_max_width'],
        '--lfp-pad-top'         => $a['page_padding_top'],
        '--lfp-pad-bot'         => $a['page_padding_bottom'],
        '--lfp-pad-x'           => $a['page_padding_x'],
        '--lfp-card-gap'        => $a['card_gap'],
        '--lfp-card-py'         => $a['card_padding_y'],
        '--lfp-card-px'         => $a['card_padding_x'],
        '--lfp-icon'            => $a['icon_size'],
        '--lfp-photo'           => $a['about_photo_size'],
        '--lfp-photo-radius'    => $round(!empty($a['about_photo_round'])),
        '--lfp-photo-fit'       => !empty($a['about_photo_round']) ? 'cover' : 'contain',
        '--lfp-logo'            => $a['logo_size'],
        // Not round: the logo keeps its own shape (size = width), no corners or shadow.
        '--lfp-logo-radius'     => !empty($a['logo_round']) ? '999px' : '0',
        '--lfp-logo-fit'        => !empty($a['logo_round']) ? 'cover' : 'contain',
        '--lfp-logo-height'     => !empty($a['logo_round']) ? $a['logo_size'] : 'auto',
        '--lfp-logo-shadow'     => !empty($a['logo_round']) ? '0 10px 30px rgba(0, 0, 0, 0.22)' : 'none',
        '--lfp-font'            => $font_stack,
        '--lfp-heading-font'    => $heading_stack, // '' = not output, CSS falls back to --lfp-font
        '--lfp-title-size'      => $a['title_size'],
        '--lfp-subtitle-size'   => $a['subtitle_size'],
        '--lfp-cat-title-size'  => $a['category_title_size'],
        '--lfp-link-title-size' => $a['link_title_size'],
        '--lfp-body-size'       => $a['body_size'],
        '--lfp-list-cols-m'     => (string) lfp_clamp_int($a['list_columns_mobile'], 1, 4, 1),
        '--lfp-list-cols-t'     => (string) lfp_clamp_int($a['list_columns_tablet'], 1, 4, 1),
        '--lfp-list-cols-d'     => (string) lfp_clamp_int($a['list_columns_desktop'], 1, 4, 1),
    ];

    $css = '';
    foreach ($vars as $name => $value) {
        $value = str_replace(['<', '{', '}', ';'], '', (string) $value);
        if ($value !== '') {
            $css .= $name . ':' . $value . ';';
        }
    }
    $css = ':root{' . $css . '}';

    if (trim((string) $a['background_image']) !== '') {
        $css .= sprintf(
            ":root{--lfp-bg-image:url('%s');--lfp-bg-size:%s;--lfp-bg-repeat:%s;--lfp-bg-position:%s;--lfp-bg-attachment:%s;--lfp-bg-filter:%s;--lfp-bg-overlay:%s;--lfp-bg-overlay-alpha:%s;}",
            yourls_esc_url((string) $a['background_image']),
            yourls_esc_attr((string) $a['background_size']),
            yourls_esc_attr((string) $a['background_repeat']),
            yourls_esc_attr((string) $a['background_position']),
            yourls_esc_attr((string) $a['background_attachment']),
            yourls_esc_attr(lfp_background_filter($a)),
            yourls_esc_attr((string) $a['background_overlay_color']),
            number_format(((int) $a['background_overlay_opacity']) / 100, 2, '.', ''),
        );
    }

    // Custom CSS is admin-authored and output as-is (same trust as v2); only
    // a literal </style> is defused so it cannot end the block early.
    $custom = str_ireplace('</style', '<\/style', (string) $a['custom_css']);

    return $font_assets
        . '<link rel="stylesheet" href="' . yourls_esc_attr(lfp_asset_url('assets/frontend.css')) . '">'
        . "<style>\n" . $css . "\n" . $custom . "\n</style>";
}

/**
 * CSS filter for the background image, or "none" when every effect is neutral.
 * A filter on a full-screen fixed layer is costly (Chrome may skip painting a
 * large animated GIF under it), so it is only set when it changes something.
 */
function lfp_background_filter(array $a): string
{
    $parts = [];
    $blur  = trim((string) $a['background_blur']);
    if ($blur !== '' && !preg_match('/^0*\.?0*[a-z%]*$/i', $blur)) {
        $parts[] = 'blur(' . $blur . ')';
    }
    foreach (['brightness' => 'background_brightness', 'saturate' => 'background_saturation'] as $fn => $key) {
        if ((int) $a[$key] !== 100) {
            $parts[] = $fn . '(' . (int) $a[$key] . '%)';
        }
    }
    return $parts === [] ? 'none' : implode(' ', $parts);
}

function lfp_body_class(array $appearance): string
{
    return trim((string) $appearance['background_image']) !== '' ? 'has-lfp-bg' : '';
}
