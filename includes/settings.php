<?php
/**
 * Settings storage: defaults, the page index, per-page data and the one-time
 * migration from the v2 single-page options.
 *
 * Storage layout (v3):
 *   lfp_global      Site-wide settings (enable switch, login path, 404 behaviour).
 *   lfp_pages       Ordered page index: [['id', 'path', 'label'], …]. The main
 *                   page always has id "main" and the empty path (= "/").
 *   lfp_page_<id>   One page: ['general', 'appearance', 'items', 'image_grid'].
 *
 * The v2 options (lfp_general, lfp_appearance, lfp_items, lfp_image_grid) are
 * read once to build the main page and then left untouched, so downgrading to
 * v2 still finds its own data.
 */

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH')) {
    die();
}

/* ---------------------------------------------------------------------------
 * Defaults
 * ------------------------------------------------------------------------ */

function lfp_default_global(): array
{
    return [
        'enabled'    => true,
        'login_path' => 'login',

        // 404 / non-existent shortlink behaviour. Modes:
        //   default  - let YOURLS do its standard 302 to YOURLS_SITE
        //   root     - redirect to YOURLS_SITE (the main link page)
        //   redirect - 302 to a custom URL or YOURLS shortlink
        //   page     - render a themed 404 page with optional CTA button
        'not_found_mode'           => 'default',
        'not_found_target_type'    => 'url',
        'not_found_target_url'     => '',
        'not_found_target_keyword' => '',
        'not_found_title'          => '',
        'not_found_message'        => '',
        'not_found_button_label'   => '',
    ];
}

/** Per-page content settings (header, About me, footer). */
function lfp_default_general(): array
{
    return [
        'site_title'        => '',
        'site_description'  => '',
        'site_logo'         => '',
        'site_favicon'      => '',
        'open_in_new_tab'   => true,
        'tab_title'         => '',
        'meta_title'        => '',
        'meta_description'  => '',
        'noindex'           => false, // true = ask search engines not to index this page
        'password_hash'     => '', // password_hash() of the page password; '' = public

        'show_login_link'    => true,
        'show_powered_by'    => true,
        'powered_by_text'    => '',
        'powered_by_url'     => '',
        'footer_custom_html' => '',

        'about_enabled'     => false,
        'about_image'       => '',
        'about_text'        => '',
        'about_socials'     => [],
        'about_personal'    => lfp_default_contact(),
        'about_business'    => lfp_default_contact(),
    ];
}

function lfp_default_contact(): array
{
    return [
        'enabled'     => false,
        'show_inline' => false,
        'name'        => '',
        'phone'       => '',
        'email'       => '',
        'website'     => '',
        'address'     => '',
    ];
}

function lfp_default_appearance(): array
{
    return [
        // Colors
        'background_color'      => '#0f172a',
        'background_image'      => '',
        'background_size'       => 'cover',     // cover | contain | auto | 100% 100%
        'background_repeat'     => 'no-repeat', // no-repeat | repeat | repeat-x | repeat-y | space | round
        'background_position'   => 'center',
        'background_attachment' => 'fixed',     // fixed | scroll | local
        'background_blur'            => '0px',
        'background_brightness'      => 100,
        'background_saturation'      => 100,
        'background_overlay_color'   => '#000000',
        'background_overlay_opacity' => 0,
        'text_color'            => '#f1f5f9',
        'muted_color'           => '#94a3b8',
        'card_background'       => '#1e293b',
        'card_hover'            => '#334155',
        'accent_color'          => '#3b82f6',

        // Layout: how many columns the top-level list (groups + loose links)
        // uses per screen size. 1 = the classic single column.
        'list_columns_mobile'   => 1,
        'list_columns_tablet'   => 1,
        'list_columns_desktop'  => 1,

        // Sizing & spacing — strings with CSS units (see lfp_sanitize_size()).
        'border_radius'       => '16px',
        'page_max_width'      => '640px',
        'page_padding_top'    => '56px',
        'page_padding_bottom' => '80px',
        'page_padding_x'      => '20px',
        'card_gap'            => '14px',
        'card_padding_y'      => '14px',
        'card_padding_x'      => '18px',
        'icon_size'           => '44px',
        'about_photo_size'    => '120px',
        'logo_size'           => '96px',
        'logo_round'          => true,
        'about_photo_round'   => true,

        // Typography
        'font_source'         => 'system',  // 'system' | 'google' | 'custom'
        'font_family'         => "system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif",
        'font_google'         => '',
        'font_google_weights' => '400;600;700',
        'font_custom_url'     => '',
        'font_custom_format'  => '',
        // Titles (page title, group and link titles, About headings): 'same' = body font.
        'heading_font_source'         => 'same', // 'same' | 'system' | 'google' | 'custom'
        'heading_font_family'         => '',
        'heading_font_google'         => '',
        'heading_font_google_weights' => '600;700',
        'heading_font_custom_url'     => '',
        'heading_font_custom_format'  => '',
        'title_size'          => '1.75rem',
        'subtitle_size'       => '1rem',
        'category_title_size' => '1.15rem',
        'link_title_size'     => '1rem',
        'body_size'           => '0.95rem',

        'custom_css'          => '',
    ];
}

function lfp_default_image_grid(): array
{
    return [
        'enabled'       => false,
        'visible_count' => 3,
        'items'         => [],
    ];
}

function lfp_default_page_data(): array
{
    return [
        'general'    => lfp_default_general(),
        'appearance' => lfp_default_appearance(),
        'items'      => [],
        'image_grid' => lfp_default_image_grid(),
    ];
}

/* ---------------------------------------------------------------------------
 * Global settings
 * ------------------------------------------------------------------------ */

function lfp_get_global(): array
{
    $stored = yourls_get_option(LFP_OPT_GLOBAL, false);
    if (!is_array($stored)) {
        lfp_get_pages(); // runs the v2 migration, which writes lfp_global
        $stored = yourls_get_option(LFP_OPT_GLOBAL, []);
    }
    return array_merge(lfp_default_global(), is_array($stored) ? $stored : []);
}

function lfp_save_global(array $global): void
{
    yourls_update_option(LFP_OPT_GLOBAL, array_merge(lfp_default_global(), $global));
}

/* ---------------------------------------------------------------------------
 * Page index
 * ------------------------------------------------------------------------ */

/**
 * Ordered page index. The main page is always present and always first.
 *
 * @return list<array{id: string, path: string, label: string}>
 */
function lfp_get_pages(): array
{
    $stored = yourls_get_option(LFP_OPT_PAGES, false);
    if (!is_array($stored)) {
        $stored = lfp_migrate_v2();
    }

    $pages = [['id' => LFP_MAIN_PAGE, 'path' => '', 'label' => 'Main page']];
    foreach ($stored as $row) {
        if (!is_array($row)) {
            continue;
        }
        $id = lfp_sanitize_id((string) ($row['id'] ?? ''));
        if ($id === LFP_MAIN_PAGE) {
            $pages[0]['label'] = trim((string) ($row['label'] ?? '')) ?: 'Main page';
            continue;
        }
        $path = lfp_sanitize_path((string) ($row['path'] ?? ''));
        if ($id === '' || $path === '') {
            continue;
        }
        $pages[] = ['id' => $id, 'path' => $path, 'label' => trim((string) ($row['label'] ?? '')) ?: $path];
    }
    return $pages;
}

function lfp_save_pages(array $pages): void
{
    yourls_update_option(LFP_OPT_PAGES, array_values($pages));
}

function lfp_find_page(string $id): ?array
{
    foreach (lfp_get_pages() as $page) {
        if ($page['id'] === $id) {
            return $page;
        }
    }
    return null;
}

function lfp_find_page_by_path(string $path): ?array
{
    foreach (lfp_get_pages() as $page) {
        if ($page['path'] === $path) {
            return $page;
        }
    }
    return null;
}

/** Public URL of a page: the site root for the main page, /<path> otherwise. */
function lfp_page_url(array $page): string
{
    $site = rtrim(YOURLS_SITE, '/');
    return $page['path'] === '' ? $site . '/' : $site . '/' . $page['path'];
}

/* ---------------------------------------------------------------------------
 * Page data
 * ------------------------------------------------------------------------ */

/**
 * Full page data merged over the defaults. Unknown page ids get defaults so
 * callers never have to null-check nested keys.
 */
function lfp_get_page_data(string $id): array
{
    $stored = yourls_get_option(LFP_OPT_PAGE_PREFIX . $id, []);
    if (!is_array($stored)) {
        $stored = [];
    }
    $defaults = lfp_default_page_data();

    $general = array_merge($defaults['general'], is_array($stored['general'] ?? null) ? $stored['general'] : []);
    foreach (['about_personal', 'about_business'] as $scope) {
        $general[$scope] = array_merge(lfp_default_contact(), is_array($general[$scope]) ? $general[$scope] : []);
    }
    if (!is_array($general['about_socials'])) {
        $general['about_socials'] = [];
    }

    $grid = array_merge($defaults['image_grid'], is_array($stored['image_grid'] ?? null) ? $stored['image_grid'] : []);
    if (!is_array($grid['items'])) {
        $grid['items'] = [];
    }

    return [
        'general'    => $general,
        'appearance' => array_merge($defaults['appearance'], is_array($stored['appearance'] ?? null) ? $stored['appearance'] : []),
        'items'      => is_array($stored['items'] ?? null) ? $stored['items'] : [],
        'image_grid' => $grid,
    ];
}

function lfp_save_page_data(string $id, array $data): void
{
    yourls_update_option(LFP_OPT_PAGE_PREFIX . $id, $data);
}

function lfp_delete_page_data(string $id): void
{
    if (function_exists('yourls_delete_option')) {
        yourls_delete_option(LFP_OPT_PAGE_PREFIX . $id);
    }
}

/* ---------------------------------------------------------------------------
 * Paths
 * ------------------------------------------------------------------------ */

/** Lower-case, single segment, [a-z0-9_-]. */
function lfp_sanitize_path(string $path): string
{
    $clean = preg_replace('/[^a-z0-9_-]/', '', strtolower(trim($path, " /\t\n\r")));
    return is_string($clean) ? substr($clean, 0, 100) : '';
}

/**
 * Validate a sub-page path. Returns an error message, or '' when the path is
 * free for $page_id to use.
 */
function lfp_validate_page_path(string $raw, string $page_id): string
{
    $raw  = trim($raw, " /\t\n\r");
    $path = lfp_sanitize_path($raw);
    if ($path === '') {
        return 'Enter a path for the page, e.g. "links".';
    }
    if ($path !== strtolower($raw)) {
        return 'A page path can only contain letters, digits, "-" and "_" (one segment, no slashes).';
    }
    if ($path === strtolower(trim((string) lfp_get_global()['login_path'], '/'))) {
        return '"' . $path . '" is the login path.';
    }
    if (in_array($path, ['contact.vcf', 'index', 'admin', 'user', 'includes', 'images', 'css', 'js'], true)) {
        return '"' . $path . '" is reserved.';
    }
    foreach (lfp_get_pages() as $page) {
        if ($page['id'] !== $page_id && $page['path'] === $path) {
            return 'Another link page already uses "/' . $path . '".';
        }
    }
    if (yourls_keyword_is_taken($path)) {
        return '"' . $path . '" is already used as a shortlink keyword.';
    }
    if (lfp_core_keyword_is_reserved($path)) {
        return '"' . $path . '" is reserved by YOURLS.';
    }
    return '';
}

/**
 * YOURLS' own reserved check without our keyword_is_reserved filter, which
 * would otherwise report every existing page path as reserved.
 */
function lfp_core_keyword_is_reserved(string $keyword): bool
{
    $GLOBALS['lfp_bypass_reserved'] = true;
    try {
        return (bool) yourls_keyword_is_reserved($keyword);
    } finally {
        $GLOBALS['lfp_bypass_reserved'] = false;
    }
}

/**
 * Filter: keyword_is_reserved. Stops YOURLS from creating (or generating) a
 * shortlink whose keyword is a link page path or the login path, since those
 * URLs are served by this plugin first.
 */
function lfp_filter_keyword_is_reserved(mixed $reserved, mixed $keyword = ''): mixed
{
    if ($reserved || !empty($GLOBALS['lfp_bypass_reserved'])) {
        return $reserved;
    }
    $keyword = strtolower((string) $keyword);
    if ($keyword === '') {
        return $reserved;
    }
    $global = lfp_get_global();
    if (empty($global['enabled'])) {
        return $reserved;
    }
    if ($keyword === strtolower(trim((string) $global['login_path'], '/'))) {
        return true;
    }
    return lfp_find_page_by_path($keyword) !== null ? true : $reserved;
}

/* ---------------------------------------------------------------------------
 * v2 → v3 migration
 * ------------------------------------------------------------------------ */

/**
 * Build lfp_global + the main page from the v2 options. Runs once, the first
 * time the page index is read. Returns the stored page index.
 */
function lfp_migrate_v2(): array
{
    $legacy_general = yourls_get_option('lfp_general', []);
    $legacy_general = is_array($legacy_general) ? $legacy_general : [];

    // v1.0 had one show_footer toggle; v1.1 split it.
    if (array_key_exists('show_footer', $legacy_general)) {
        $legacy = (bool) $legacy_general['show_footer'];
        $legacy_general += ['show_login_link' => $legacy, 'show_powered_by' => $legacy];
        unset($legacy_general['show_footer']);
    }

    $global  = array_intersect_key($legacy_general, lfp_default_global());
    $general = array_intersect_key($legacy_general, lfp_default_general());

    $appearance = yourls_get_option('lfp_appearance', []);
    $appearance = is_array($appearance) ? $appearance : [];
    // Pre-2.1 spacing values were bare integers.
    foreach (['border_radius', 'page_max_width', 'page_padding_top', 'page_padding_bottom', 'page_padding_x',
              'card_gap', 'card_padding_y', 'card_padding_x', 'icon_size', 'about_photo_size'] as $key) {
        if (isset($appearance[$key]) && preg_match('/^-?\d+(\.\d+)?$/', (string) $appearance[$key]) === 1) {
            $appearance[$key] .= 'px';
        }
    }

    $items = yourls_get_option('lfp_items', []);
    $grid  = yourls_get_option('lfp_image_grid', false);
    if (!is_array($grid)) {
        $grid = yourls_get_option('lfp_instagram', []); // v2.x name of the image grid
    }

    lfp_save_global(array_merge(lfp_default_global(), $global));
    lfp_save_page_data(LFP_MAIN_PAGE, [
        'general'    => $general,
        'appearance' => $appearance,
        'items'      => is_array($items) ? $items : [],
        'image_grid' => is_array($grid) ? $grid : [],
    ]);

    $index = [['id' => LFP_MAIN_PAGE, 'path' => '', 'label' => 'Main page']];
    lfp_save_pages($index);
    return $index;
}
