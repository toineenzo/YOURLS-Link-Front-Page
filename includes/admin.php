<?php
/**
 * Admin: the settings page (save / reset / create / delete page) and the
 * quick-add row action in the YOURLS link table.
 */

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH')) {
    die();
}

const LFP_TABS = ['links', 'image_grid', 'profile', 'design', 'page', 'global'];

/* ---------------------------------------------------------------------------
 * Settings page
 * ------------------------------------------------------------------------ */

function lfp_admin_url(string $page_id = LFP_MAIN_PAGE, array $args = []): string
{
    $query = ['page' => 'lfp'];
    if ($page_id !== LFP_MAIN_PAGE) {
        $query['lfp_page'] = $page_id;
    }
    return yourls_admin_url('plugins.php?' . http_build_query($query + $args));
}

/** The page being edited, from ?lfp_page= (falls back to the main page). */
function lfp_admin_current_page(): array
{
    $id = lfp_sanitize_id((string) ($_REQUEST['lfp_page'] ?? LFP_MAIN_PAGE));
    return lfp_find_page($id) ?? lfp_get_pages()[0];
}

/** One-shot admin notice that survives the post/redirect/get round trip. */
function lfp_flash(string $message, string $type = 'error'): void
{
    yourls_update_option(LFP_OPT_FLASH, ['message' => $message, 'type' => $type]);
}

function lfp_take_flash(): ?array
{
    $flash = yourls_get_option(LFP_OPT_FLASH, null);
    if (!is_array($flash) || ($flash['message'] ?? '') === '') {
        return null;
    }
    yourls_update_option(LFP_OPT_FLASH, []);
    return $flash;
}

function lfp_admin_page_callback(): void
{
    $notice = null;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $notice = ['message' => lfp_handle_admin_post(), 'type' => 'error'];
    } else {
        $notice = lfp_take_flash();
        if ($notice === null && isset($_GET['saved'])) {
            $notice = ['message' => 'Settings saved.', 'type' => 'success'];
        }
    }
    $current_page = lfp_admin_current_page();
    require LFP_DIR . '/views/admin.php';
}

/** Handles a POST; redirects on success, returns an error message otherwise. */
function lfp_handle_admin_post(): string
{
    if (!yourls_verify_nonce(LFP_NONCE_ACTION, (string) ($_POST['nonce'] ?? ''))) {
        return 'Invalid security token. Please reload the page and try again.';
    }
    $page = lfp_admin_current_page();

    return match ((string) ($_POST['lfp_action'] ?? 'save')) {
        'save'        => lfp_save_settings($page),
        'reset'       => lfp_reset_settings($page),
        'create_page' => lfp_create_page(),
        'delete_page' => lfp_delete_page($page),
        default       => 'Unknown action.',
    };
}

function lfp_redirect_to_admin(string $page_id, array $args = []): never
{
    $tab = (string) ($_POST['active_tab'] ?? '');
    if (in_array($tab, LFP_TABS, true)) {
        $args['tab'] = $tab;
    }
    yourls_redirect(lfp_admin_url($page_id, $args), 302);
    exit;
}

function lfp_post_json(string $key): array
{
    $decoded = json_decode((string) ($_POST[$key] ?? '[]'), true);
    return is_array($decoded) ? $decoded : [];
}

function lfp_post_str(string $key, string $default = ''): string
{
    return trim((string) ($_POST[$key] ?? $default));
}

function lfp_post_size(string $key, string $default): string
{
    return lfp_sanitize_size((string) ($_POST[$key] ?? $default), $default);
}

function lfp_post_color(string $key, string $default): string
{
    return lfp_sanitize_color((string) ($_POST[$key] ?? $default)) ?: $default;
}

function lfp_save_settings(array $page): never
{
    $uploaded = lfp_process_uploaded_files();
    $existing = lfp_get_page_data($page['id']);
    $image    = static fn(string $key): string => $uploaded[$key] ?? lfp_sanitize_image($_POST[$key] ?? '');
    $warnings = [];

    $general = [
        'site_title'         => lfp_post_str('site_title'),
        'site_description'   => lfp_post_str('site_description'),
        'site_logo'          => $image('site_logo'),
        'site_favicon'       => $image('site_favicon'),
        'open_in_new_tab'    => isset($_POST['open_in_new_tab']),
        'tab_title'          => lfp_post_str('tab_title'),
        'meta_title'         => lfp_post_str('meta_title'),
        'meta_description'   => lfp_post_str('meta_description'),
        'noindex'            => isset($_POST['noindex']),
        'password_hash'      => lfp_password_from_post((string) $existing['general']['password_hash']),
        'show_login_link'    => isset($_POST['show_login_link']),
        'show_powered_by'    => isset($_POST['show_powered_by']),
        'powered_by_text'    => lfp_post_str('powered_by_text'),
        'powered_by_url'     => lfp_post_str('powered_by_url'),
        'footer_custom_html' => (string) ($_POST['footer_custom_html'] ?? ''),
        'about_enabled'      => isset($_POST['about_enabled']),
        'about_image'        => $image('about_image'),
        'about_text'         => (string) ($_POST['about_text'] ?? ''),
        'about_socials'      => lfp_sanitize_socials(lfp_post_json('about_socials_json')),
        'about_personal'     => lfp_sanitize_contact('personal'),
        'about_business'     => lfp_sanitize_contact('business'),
    ];

    $d = lfp_default_appearance();
    $font         = lfp_process_uploaded_font();
    $heading_font = lfp_process_uploaded_font('heading_font_custom_file');
    $appearance = [
        'background_color'           => lfp_post_color('background_color', $d['background_color']),
        'background_image'           => $image('background_image'),
        'background_size'            => lfp_pick($_POST['background_size'] ?? '', ['cover', 'contain', 'auto', '100% 100%'], 'cover'),
        'background_repeat'          => lfp_pick($_POST['background_repeat'] ?? '', ['no-repeat', 'repeat', 'repeat-x', 'repeat-y', 'space', 'round'], 'no-repeat'),
        'background_position'        => lfp_pick($_POST['background_position'] ?? '', ['center', 'top', 'bottom', 'left', 'right', 'top left', 'top right', 'bottom left', 'bottom right'], 'center'),
        'background_attachment'      => lfp_pick($_POST['background_attachment'] ?? '', ['fixed', 'scroll', 'local'], 'fixed'),
        'background_blur'            => lfp_post_size('background_blur', '0px'),
        'background_brightness'      => lfp_clamp_int($_POST['background_brightness'] ?? 100, 0, 300, 100),
        'background_saturation'      => lfp_clamp_int($_POST['background_saturation'] ?? 100, 0, 300, 100),
        'background_overlay_color'   => lfp_post_color('background_overlay_color', '#000000'),
        'background_overlay_opacity' => lfp_clamp_int($_POST['background_overlay_opacity'] ?? 0, 0, 100, 0),
        'text_color'                 => lfp_post_color('text_color', $d['text_color']),
        'muted_color'                => lfp_post_color('muted_color', $d['muted_color']),
        'card_background'            => lfp_post_color('card_background', $d['card_background']),
        'card_hover'                 => lfp_post_color('card_hover', $d['card_hover']),
        'accent_color'               => lfp_post_color('accent_color', $d['accent_color']),
        'list_columns_mobile'        => lfp_clamp_int($_POST['list_columns_mobile'] ?? 1, 1, 4, 1),
        'list_columns_tablet'        => lfp_clamp_int($_POST['list_columns_tablet'] ?? 1, 1, 4, 1),
        'list_columns_desktop'       => lfp_clamp_int($_POST['list_columns_desktop'] ?? 1, 1, 4, 1),
        'logo_round'                 => isset($_POST['logo_round']),
        'about_photo_round'          => isset($_POST['about_photo_round']),
        'font_source'                => lfp_pick($_POST['font_source'] ?? '', ['system', 'google', 'custom'], 'system'),
        'font_family'                => lfp_sanitize_css_text(lfp_post_str('font_family')) ?: $d['font_family'],
        'font_google'                => lfp_sanitize_css_text(lfp_post_str('font_google')),
        'font_google_weights'        => preg_replace('/[^0-9;]/', '', lfp_post_str('font_google_weights', '400;600;700')) ?: '400',
        'font_custom_url'            => $font['url'] ?? lfp_post_str('font_custom_url', $existing['appearance']['font_custom_url']),
        'font_custom_format'         => $font['format'] ?? lfp_post_str('font_custom_format', $existing['appearance']['font_custom_format']),
        'heading_font_source'         => lfp_pick($_POST['heading_font_source'] ?? '', ['same', 'system', 'google', 'custom'], 'same'),
        'heading_font_family'         => lfp_sanitize_css_text(lfp_post_str('heading_font_family')),
        'heading_font_google'         => lfp_sanitize_css_text(lfp_post_str('heading_font_google')),
        'heading_font_google_weights' => preg_replace('/[^0-9;]/', '', lfp_post_str('heading_font_google_weights', '600;700')) ?: '700',
        'heading_font_custom_url'     => $heading_font['url'] ?? lfp_post_str('heading_font_custom_url', $existing['appearance']['heading_font_custom_url']),
        'heading_font_custom_format'  => $heading_font['format'] ?? lfp_post_str('heading_font_custom_format', $existing['appearance']['heading_font_custom_format']),
        'custom_css'                 => (string) ($_POST['custom_css'] ?? ''),
    ];
    foreach (['border_radius', 'page_max_width', 'page_padding_top', 'page_padding_bottom', 'page_padding_x',
              'card_gap', 'card_padding_y', 'card_padding_x', 'icon_size', 'about_photo_size', 'logo_size',
              'title_size', 'subtitle_size', 'category_title_size', 'link_title_size', 'body_size'] as $key) {
        $appearance[$key] = lfp_post_size($key, $d[$key]);
    }

    lfp_save_page_data($page['id'], [
        'general'    => $general,
        'appearance' => $appearance,
        'items'      => lfp_sanitize_items(lfp_post_json('items_json')),
        'image_grid' => [
            'enabled'       => isset($_POST['image_grid_enabled']),
            'visible_count' => lfp_clamp_int($_POST['image_grid_visible_count'] ?? 3, 1, 60, 3),
            'items'         => lfp_sanitize_image_grid(lfp_post_json('image_grid_json')),
        ],
    ]);

    // Items the user moved to another page in the editor.
    foreach (lfp_post_json('moves_json') as $move) {
        $target = is_array($move) ? lfp_find_page(lfp_sanitize_id((string) ($move['page'] ?? ''))) : null;
        if ($target === null || $target['id'] === $page['id'] || !is_array($move['item'] ?? null)) {
            continue;
        }
        $data = lfp_get_page_data($target['id']);
        $data['items'] = array_merge($data['items'], lfp_sanitize_items([$move['item']]));
        lfp_save_page_data($target['id'], $data);
    }

    // Page name + path (the main page's path is always "/").
    $pages = lfp_get_pages();
    foreach ($pages as &$row) {
        if ($row['id'] !== $page['id']) {
            continue;
        }
        $row['label'] = lfp_post_str('page_label') ?: ($row['path'] === '' ? 'Main page' : $row['path']);
        if ($row['path'] !== '' && isset($_POST['page_path'])) {
            $raw = lfp_post_str('page_path');
            if (lfp_sanitize_path($raw) !== $row['path']) {
                $error = lfp_validate_page_path($raw, $page['id']);
                if ($error === '') {
                    $row['path'] = lfp_sanitize_path($raw);
                } else {
                    $warnings[] = 'The page path was not changed: ' . $error;
                }
            }
        }
    }
    unset($row);
    lfp_save_pages($pages);

    // Site-wide settings.
    $global = lfp_get_global();
    $login  = lfp_sanitize_path(lfp_post_str('login_path', 'login'));
    if ($login !== $global['login_path']) {
        // An empty login path turns the shortcut off.
        if ($login !== '' && lfp_find_page_by_path($login) !== null) {
            $warnings[] = 'The login path was not changed: "/' . $login . '" is used by a link page.';
        } else {
            $global['login_path'] = $login;
        }
    }
    $global['enabled']                  = isset($_POST['enabled']);
    $global['not_found_mode']           = lfp_pick($_POST['not_found_mode'] ?? '', ['default', 'root', 'redirect', 'page'], 'default');
    $global['not_found_target_type']    = lfp_pick($_POST['not_found_target_type'] ?? '', ['url', 'keyword'], 'url');
    $global['not_found_target_url']     = lfp_post_str('not_found_target_url');
    $global['not_found_target_keyword'] = lfp_sanitize_keyword((string) ($_POST['not_found_target_keyword'] ?? ''));
    $global['not_found_title']          = lfp_post_str('not_found_title');
    $global['not_found_message']        = (string) ($_POST['not_found_message'] ?? '');
    $global['not_found_button_label']   = lfp_post_str('not_found_button_label');
    lfp_save_global($global);

    if ($warnings !== []) {
        lfp_flash('Settings saved. ' . implode(' ', $warnings), 'warning');
    }
    lfp_redirect_to_admin($page['id'], ['saved' => 1]);
}

/** New password hash from the Page tab: keep, replace or remove the current one. */
function lfp_password_from_post(string $current): string
{
    if (isset($_POST['page_password_remove'])) {
        return '';
    }
    $new = (string) ($_POST['page_password'] ?? '');
    return $new === '' ? $current : password_hash($new, PASSWORD_DEFAULT);
}

function lfp_reset_settings(array $page): never
{
    $data     = lfp_get_page_data($page['id']);
    $defaults = lfp_default_page_data();

    switch ((string) ($_POST['reset_scope'] ?? '')) {
        case 'links':
            $data['items'] = [];
            break;
        case 'image_grid':
            $data['image_grid']['items'] = [];
            break;
        case 'profile':
            // The browser tab / search settings live on the Page tab and survive a profile reset.
            $keep = ['site_favicon', 'open_in_new_tab', 'tab_title', 'meta_title', 'meta_description', 'noindex', 'password_hash'];
            $data['general'] = array_intersect_key($data['general'], array_flip($keep)) + $defaults['general'];
            break;
        case 'design':
            $data['appearance'] = $defaults['appearance'];
            break;
    }
    lfp_save_page_data($page['id'], $data);
    lfp_redirect_to_admin($page['id'], ['saved' => 1]);
}

function lfp_create_page(): string
{
    $label = lfp_post_str('new_page_label');
    $raw   = lfp_post_str('new_page_path');
    $error = lfp_validate_page_path($raw, '');
    if ($error !== '') {
        return 'The page was not created: ' . $error;
    }
    $path = lfp_sanitize_path($raw);

    $copy = lfp_find_page(lfp_sanitize_id(lfp_post_str('new_page_copy')));
    if ($copy !== null) {
        $data = lfp_get_page_data($copy['id']);
    } else {
        $data = lfp_default_page_data();
        $data['general']['site_title'] = $label;
    }

    $id = lfp_new_id('page');
    lfp_save_page_data($id, $data);
    $pages   = lfp_get_pages();
    $pages[] = ['id' => $id, 'path' => $path, 'label' => $label !== '' ? $label : $path];
    lfp_save_pages($pages);

    lfp_flash('Created the link page /' . $path . '.', 'success');
    yourls_redirect(lfp_admin_url($id), 302);
    exit;
}

function lfp_delete_page(array $page): string
{
    if ($page['id'] === LFP_MAIN_PAGE) {
        return 'The main page cannot be deleted.';
    }
    lfp_save_pages(array_filter(lfp_get_pages(), static fn(array $p): bool => $p['id'] !== $page['id']));
    lfp_delete_page_data($page['id']);

    lfp_flash('Deleted the link page /' . $page['path'] . '.', 'success');
    yourls_redirect(lfp_admin_url(), 302);
    exit;
}

/* ---------------------------------------------------------------------------
 * Quick-add row action in /admin/index.php: adds a shortlink to the bottom
 * of the main page's link list with a single click.
 * ------------------------------------------------------------------------ */

/**
 * Sign a keyword for the quick-add row action. yourls_*nonce() can't be used
 * here because YOURLS_USER is only set after our plugins_loaded handler runs,
 * so we sign with the site-wide cookie key instead.
 */
function lfp_quickadd_sign(string $keyword): string
{
    $secret = defined('YOURLS_COOKIEKEY') ? YOURLS_COOKIEKEY : 'lfp-fallback';
    return substr(hash_hmac('sha256', 'lfp_quickadd|' . $keyword, (string) $secret), 0, 16);
}

/** [keyword => true] for every link on the main page (top level and in groups). */
function lfp_listed_keywords(): array
{
    $set = [];
    foreach (lfp_get_page_data(LFP_MAIN_PAGE)['items'] as $item) {
        $links = ($item['type'] ?? '') === 'category' ? (array) ($item['children'] ?? []) : [$item];
        foreach ($links as $link) {
            if (is_array($link) && ($link['source'] ?? 'keyword') !== 'url' && ($link['keyword'] ?? '') !== '') {
                $set[(string) $link['keyword']] = true;
            }
        }
    }
    return $set;
}

function lfp_table_row_action(array $actions, string $keyword): array
{
    static $listed = null;
    $listed ??= lfp_listed_keywords();

    if (isset($listed[$keyword])) {
        $actions['lfp_add'] = [
            'href'   => '#',
            'id'     => 'lfp_add_' . $keyword,
            'title'  => 'Already on the Link Front Page main page',
            'anchor' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>',
        ];
        return $actions;
    }

    $actions['lfp_add'] = [
        'href'   => yourls_admin_url('index.php') . '?lfp_quickadd=' . urlencode($keyword) . '&lfp_nonce=' . urlencode(lfp_quickadd_sign($keyword)),
        'id'     => 'lfp_add_' . $keyword,
        'title'  => 'Add to the Link Front Page main page',
        'anchor' => '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>',
    ];
    return $actions;
}

/**
 * Quick-add handler. Runs on plugins_loaded so it can redirect before the
 * admin page starts emitting HTML.
 */
function lfp_handle_admin_quickadd(): void
{
    if (!yourls_is_admin() || !isset($_GET['lfp_quickadd'])) {
        return;
    }
    // Only authenticated admins may change the link list.
    if (function_exists('yourls_is_valid_user') && yourls_is_valid_user() !== true) {
        yourls_redirect(yourls_admin_url('index.php'), 302);
        exit;
    }

    $keyword = lfp_sanitize_keyword((string) $_GET['lfp_quickadd']);
    if ($keyword === ''
        || !hash_equals(lfp_quickadd_sign($keyword), (string) ($_GET['lfp_nonce'] ?? ''))
        || !yourls_keyword_is_taken($keyword)
    ) {
        yourls_redirect(yourls_admin_url('index.php'), 302);
        exit;
    }

    $already = isset(lfp_listed_keywords()[$keyword]);
    if (!$already) {
        $data = lfp_get_page_data(LFP_MAIN_PAGE);
        $data['items'][] = [
            'id'          => lfp_new_id('link'),
            'type'        => 'link',
            'source'      => 'keyword',
            'keyword'     => $keyword,
            'url'         => '',
            'title'       => '',
            'description' => '',
            'image'       => lfp_favicon_for_url((string) yourls_get_keyword_longurl($keyword)),
            'hidden'      => false,
        ];
        lfp_save_page_data(LFP_MAIN_PAGE, $data);
    }

    yourls_redirect(yourls_admin_url('index.php?' . ($already ? 'lfp_dup' : 'lfp_added') . '=' . urlencode($keyword)), 302);
    exit;
}

/**
 * Styles for the quick-add button (matches the Stats / Share / Edit / Delete
 * buttons in both vanilla YOURLS and Sleeky) and the flash after a quick-add.
 */
function lfp_admin_quickadd_styles(): void
{
    if (!yourls_is_admin()) {
        return;
    }
    $added = lfp_sanitize_keyword((string) ($_GET['lfp_added'] ?? ''));
    $dup   = lfp_sanitize_keyword((string) ($_GET['lfp_dup'] ?? ''));

    echo '<style>
        a.button_lfp_add{display:inline-flex!important;align-items:center!important;justify-content:center!important;width:28px!important;height:28px!important;margin:0 2px!important;padding:0!important;border:0!important;border-radius:4px!important;background:#2a85b3!important;color:#fff!important;text-decoration:none!important;vertical-align:middle!important;box-shadow:none!important;box-sizing:border-box!important;line-height:1!important;transition:background 120ms ease}
        html.lfp-sleeky a.button_lfp_add{background:#007bff!important}
        a.button_lfp_add:hover{background:#1f6a90!important}
        html.lfp-sleeky a.button_lfp_add:hover{background:#0056b3!important}
        a.button_lfp_add svg{width:14px!important;height:14px!important;display:block!important;stroke:#fff!important;fill:none!important}
        a.button_lfp_add[title^="Already"],a.button_lfp_add[title^="Already"]:hover{background:#16a34a!important;cursor:default!important}
        .lfp-quickadd-flash{position:fixed;top:12px;left:50%;transform:translateX(-50%);background:#1f2937;color:#f9fafb;padding:10px 18px;border-radius:6px;font-size:13px;z-index:99999;box-shadow:0 8px 24px rgba(0,0,0,.3);animation:lfp-flash 4.5s ease forwards}
        @keyframes lfp-flash{0%{opacity:0}8%{opacity:1}85%{opacity:1}100%{opacity:0;visibility:hidden}}
        @media (prefers-reduced-motion:reduce){.lfp-quickadd-flash{animation:none}}
    </style>';
    echo '<script>document.addEventListener("DOMContentLoaded",()=>{if(document.querySelector(\'meta[name="sleeky_theme"]\'))document.documentElement.classList.add("lfp-sleeky");});</script>';

    $message = $added !== ''
        ? 'Added "' . $added . '" to the Link Front Page main page.'
        : ($dup !== '' ? '"' . $dup . '" is already on the Link Front Page main page.' : '');
    if ($message !== '') {
        echo '<script>document.addEventListener("DOMContentLoaded",()=>{const f=document.createElement("div");'
           . 'f.className="lfp-quickadd-flash";f.setAttribute("role","status");f.textContent=' . json_encode($message) . ';'
           . 'document.body.appendChild(f);setTimeout(()=>f.remove(),4600);});</script>';
    }
}
