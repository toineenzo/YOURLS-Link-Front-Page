<?php
/**
 * Settings screen (Manage Plugins › Link Front Page). Edits one link page at
 * a time plus the site-wide settings.
 *
 * @var array|null $notice        ['message' => string, 'type' => 'success'|'warning'|'error']
 * @var array      $current_page  Page index row being edited
 */

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH')) {
    die();
}

$pages      = lfp_get_pages();
$page_id    = $current_page['id'];
$is_main    = $page_id === LFP_MAIN_PAGE;
$data       = lfp_get_page_data($page_id);
$general    = $data['general'];
$appearance = $data['appearance'];
$image_grid = $data['image_grid'];
$global     = lfp_get_global();
$active_tab = in_array($_GET['tab'] ?? '', LFP_TABS, true) ? (string) $_GET['tab'] : 'links';
$site_root  = rtrim(YOURLS_SITE, '/') . '/';
$action_url = lfp_admin_url($page_id);

$attr = static fn(mixed $v): string => yourls_esc_attr((string) $v);
$html = static fn(mixed $v): string => yourls_esc_html((string) $v);
$on   = static fn(mixed $v): string => !empty($v) ? ' checked' : '';
$sel  = static fn(mixed $a, mixed $b): string => (string) $a === (string) $b ? ' selected' : '';

$platforms = [];
foreach (lfp_get_social_platforms() as $key => $p) {
    $platforms[$key] = ['name' => $p['name'], 'color' => $p['color'], 'svg' => $p['svg']];
}

$bootstrap = [
    'pageId'    => $page_id,
    'pages'     => array_map(static fn(array $p): array => ['id' => $p['id'], 'path' => $p['path'], 'label' => $p['label']], $pages),
    'items'     => $data['items'],
    'socials'   => $general['about_socials'],
    'imageGrid' => $image_grid['items'],
    'platforms' => $platforms,
    'adminUrl'  => yourls_admin_url('plugins.php?page=lfp'),
    'allLinks'  => array_map(static fn(object $row): array => [
        'keyword' => (string) ($row->keyword ?? ''),
        'url'     => (string) ($row->url ?? ''),
        'title'   => (string) ($row->title ?? ''),
    ], lfp_get_all_yourls_links()),
];

/** URL / upload / remove control for one image setting. */
$image_field = static function (string $name, string $label, string $value, string $help = '', string $accept = 'image/*') use ($attr, $html): string {
    $id = 'lfp-' . str_replace('_', '-', $name);
    return '<div class="lfp-field">'
        . '<label for="' . $id . '">' . $html($label) . '</label>'
        . '<div class="lfp-image-field" data-lfp-image>'
        . '<span class="lfp-image-preview" data-lfp-image-preview' . ($value !== '' ? ' style="background-image:url(&quot;' . $attr($value) . '&quot;)"' : '') . ' aria-hidden="true"></span>'
        . '<div class="lfp-image-controls">'
        . '<input type="text" inputmode="url" id="' . $id . '" name="' . $attr($name) . '" value="' . $attr($value) . '" placeholder="https://…" data-lfp-image-url>'
        . '<div class="lfp-image-actions">'
        . '<input type="file" name="' . $attr($name) . '" accept="' . $attr($accept) . '" hidden data-lfp-image-file>'
        . '<button type="button" class="lfp-btn lfp-btn-sm" data-lfp-image-upload>Upload…</button>'
        . '<button type="button" class="lfp-btn lfp-btn-sm lfp-btn-quiet" data-lfp-image-clear>Remove</button>'
        . '<span class="lfp-image-file" data-lfp-image-filename></span>'
        . '</div></div></div>'
        . ($help !== '' ? '<p class="lfp-help">' . $help . '</p>' : '')
        . '</div>';
};

/** Text input with a CSS-size value. */
$size_field = static function (string $name, string $label, array $values, string $placeholder) use ($attr, $html): string {
    $id = 'lfp-' . str_replace('_', '-', $name);
    return '<div class="lfp-field"><label for="' . $id . '">' . $html($label) . '</label>'
        . '<input type="text" id="' . $id . '" name="' . $name . '" value="' . $attr($values[$name]) . '" placeholder="' . $attr($placeholder) . '" spellcheck="false"></div>';
};

/** 1–4 column select. */
$columns_select = static function (string $name, string $label, mixed $value) use ($sel): string {
    $out = '<div class="lfp-field"><label for="lfp-' . $name . '">' . $label . '</label><select id="lfp-' . $name . '" name="' . $name . '">';
    for ($i = 1; $i <= 4; $i++) {
        $out .= '<option value="' . $i . '"' . $sel($value, $i) . '>' . $i . ($i === 1 ? ' column' : ' columns') . '</option>';
    }
    return $out . '</select></div>';
};

$tabs = [
    'links'      => ['Links', '<path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"/><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"/>'],
    'image_grid' => ['Image grid', '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><polyline points="21 15 16 10 5 21"/>'],
    'profile'    => ['Profile', '<circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/>'],
    'design'     => ['Design', '<path d="M12 2a10 10 0 1 0 0 20c.9 0 1.5-.7 1.5-1.5 0-.4-.2-.8-.4-1-.2-.3-.4-.6-.4-1 0-.8.7-1.5 1.5-1.5H16a6 6 0 0 0 6-6c0-5-4.5-9-10-9z"/><circle cx="7.5" cy="11.5" r="1"/><circle cx="10.5" cy="7.5" r="1"/><circle cx="15.5" cy="7.5" r="1"/>'],
    'page'       => ['Page', '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>'],
    'global'     => ['Global', '<circle cx="12" cy="12" r="10"/><line x1="2" y1="12" x2="22" y2="12"/><path d="M12 2a15 15 0 0 1 4 10 15 15 0 0 1-4 10 15 15 0 0 1-4-10 15 15 0 0 1 4-10z"/>'],
];
?>
<link rel="stylesheet" href="<?php echo $attr(lfp_asset_url('assets/admin.css')); ?>">

<div id="lfp-admin" class="lfp-admin">

<header class="lfp-head">
    <div class="lfp-head-title">
        <h2>Link Front Page</h2>
        <p>Link pages for your YOURLS site. The main page lives at <code><?php echo $html($site_root); ?></code>; extra pages get their own path.</p>
    </div>
    <div class="lfp-pagebar">
        <label for="lfp-page-select">Editing</label>
        <select id="lfp-page-select" data-lfp-page-select>
            <?php foreach ($pages as $p): ?>
                <option value="<?php echo $attr($p['id']); ?>"<?php echo $sel($p['id'], $page_id); ?>>
                    /<?php echo $html($p['path']); ?> — <?php echo $html($p['label']); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button type="button" class="lfp-btn" data-lfp-new-page>
            <svg viewBox="0 0 24 24" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            New page
        </button>
        <a class="lfp-btn lfp-btn-quiet" href="<?php echo $attr(lfp_page_url($current_page)); ?>" target="_blank" rel="noopener">
            View page
            <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 17 17 7"/><polyline points="8 7 17 7 17 16"/></svg>
        </a>
    </div>
</header>

<?php if ($notice !== null && $notice['message'] !== ''): ?>
    <div class="lfp-notice lfp-notice--<?php echo $attr($notice['type'] ?? 'success'); ?>" role="status"><?php echo $html($notice['message']); ?></div>
<?php endif; ?>
<?php if (empty($global['enabled'])): ?>
    <div class="lfp-notice lfp-notice--warning">Link Front Page is switched off, so visitors see the standard YOURLS pages. Turn it on under <strong>Global</strong>.</div>
<?php endif; ?>

<form id="lfp-form" method="post" enctype="multipart/form-data" action="<?php echo $attr($action_url); ?>" novalidate>
    <?php yourls_nonce_field(LFP_NONCE_ACTION); ?>
    <input type="hidden" name="lfp_action" value="save">
    <input type="hidden" name="active_tab" value="<?php echo $attr($active_tab); ?>" data-lfp-active-tab>
    <input type="hidden" name="items_json" id="lfp-items-json" value="">
    <input type="hidden" name="moves_json" id="lfp-moves-json" value="">
    <input type="hidden" name="about_socials_json" id="lfp-socials-json" value="">
    <input type="hidden" name="image_grid_json" id="lfp-imgrid-json" value="">

    <div class="lfp-tabs" role="tablist" aria-label="Settings sections">
        <?php foreach ($tabs as $key => [$label, $icon]): ?>
            <button type="button" class="lfp-tab" role="tab" id="lfp-tab-<?php echo $key; ?>" data-tab="<?php echo $key; ?>"
                    aria-controls="lfp-pane-<?php echo $key; ?>" aria-selected="<?php echo $key === $active_tab ? 'true' : 'false'; ?>"
                    tabindex="<?php echo $key === $active_tab ? '0' : '-1'; ?>">
                <svg viewBox="0 0 24 24" aria-hidden="true"><?php echo $icon; ?></svg>
                <span><?php echo $label; ?></span>
            </button>
        <?php endforeach; ?>
    </div>

    <!-- ============================== LINKS ============================== -->
    <section class="lfp-pane" role="tabpanel" id="lfp-pane-links" aria-labelledby="lfp-tab-links" data-pane="links"<?php echo $active_tab === 'links' ? '' : ' hidden'; ?>>
        <div class="lfp-toolbar">
            <div class="lfp-toolbar-buttons">
                <button type="button" class="lfp-btn lfp-btn-primary" data-lfp-add="keyword">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Shortlink
                </button>
                <button type="button" class="lfp-btn" data-lfp-add="url">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Custom URL
                </button>
                <button type="button" class="lfp-btn" data-lfp-add="category">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Group
                </button>
                <button type="button" class="lfp-btn lfp-btn-quiet" data-lfp-collapse-all hidden>
                    <svg viewBox="0 0 24 24" aria-hidden="true"><polyline points="7 4 12 9 17 4"/><polyline points="7 20 12 15 17 20"/></svg>
                    <span>Collapse all</span>
                </button>
            </div>
            <p class="lfp-help">Drag the handle (or use the arrows) to reorder. Drop links into a group to nest them. Collapse groups to sort them more easily. Click an item to edit it.</p>
        </div>

        <ul id="lfp-tree" class="lfp-tree" data-sort-list="root" aria-label="Items on this page"></ul>
        <div class="lfp-empty-state" data-lfp-tree-empty hidden>
            <strong>No links on this page yet.</strong>
            <span>Add a YOURLS shortlink, a custom URL, or a group to collect links under a heading.</span>
        </div>

        <div class="lfp-pane-foot">
            <button type="button" class="lfp-btn lfp-btn-danger-quiet" data-lfp-reset="links">Remove all links…</button>
        </div>
    </section>

    <!-- ============================ IMAGE GRID =========================== -->
    <section class="lfp-pane" role="tabpanel" id="lfp-pane-image_grid" aria-labelledby="lfp-tab-image_grid" data-pane="image_grid"<?php echo $active_tab === 'image_grid' ? '' : ' hidden'; ?>>
        <p class="lfp-intro">A 3-column gallery of clickable images, shown above the links. Handy for "link in bio" posts: each tile points to a URL or a YOURLS shortlink.</p>

        <div class="lfp-card">
            <label class="lfp-switch">
                <input type="checkbox" name="image_grid_enabled" value="1"<?php echo $on($image_grid['enabled']); ?>>
                <span>Show the image grid on this page</span>
            </label>
            <div class="lfp-field lfp-field--narrow">
                <label for="lfp-imgrid-visible">Tiles visible before "Show more"</label>
                <input type="number" id="lfp-imgrid-visible" name="image_grid_visible_count" min="1" max="60" value="<?php echo $attr($image_grid['visible_count']); ?>">
            </div>
        </div>

        <div class="lfp-toolbar">
            <div class="lfp-toolbar-buttons">
                <button type="button" class="lfp-btn" id="lfp-imgrid-bulk">
                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" y1="3" x2="12" y2="15"/></svg>
                    Upload images…
                </button>
                <input type="file" id="lfp-imgrid-bulk-input" accept="image/*" multiple hidden>
            </div>
            <p class="lfp-help">Pick several files at once; each becomes a tile. Click a tile to set where it links to.</p>
        </div>

        <div id="lfp-imgrid-grid" class="lfp-imgrid-grid" data-sort-list="grid"></div>

        <div class="lfp-pane-foot">
            <button type="button" class="lfp-btn lfp-btn-danger-quiet" data-lfp-reset="image_grid">Remove all tiles…</button>
        </div>
    </section>

    <!-- ============================== PROFILE ============================ -->
    <section class="lfp-pane" role="tabpanel" id="lfp-pane-profile" aria-labelledby="lfp-tab-profile" data-pane="profile"<?php echo $active_tab === 'profile' ? '' : ' hidden'; ?>>
        <fieldset class="lfp-card">
            <legend>Header</legend>
            <div class="lfp-grid">
                <div class="lfp-field">
                    <label for="lfp-site-title">Title</label>
                    <input type="text" id="lfp-site-title" name="site_title" value="<?php echo $attr($general['site_title']); ?>" placeholder="<?php echo $attr(parse_url(YOURLS_SITE, PHP_URL_HOST)); ?>">
                    <p class="lfp-help">Shown at the top of the page. Leave empty to hide it. Inline Markdown works (<code>**bold**</code>).</p>
                </div>
                <div class="lfp-field">
                    <label for="lfp-site-description">Tagline</label>
                    <textarea id="lfp-site-description" name="site_description" rows="2" placeholder="A short line below the title."><?php echo $html($general['site_description']); ?></textarea>
                    <p class="lfp-help">Markdown and HTML supported.</p>
                </div>
            </div>
            <div class="lfp-grid">
                <?php echo $image_field('site_logo', 'Logo / avatar', (string) $general['site_logo']); ?>
            </div>
        </fieldset>

        <fieldset class="lfp-card">
            <legend>About me</legend>
            <label class="lfp-switch">
                <input type="checkbox" name="about_enabled" value="1"<?php echo $on($general['about_enabled']); ?> data-lfp-toggles="about">
                <span>Show an About me block above the links</span>
            </label>
            <div class="lfp-subsection" data-lfp-toggled="about">
                <div class="lfp-grid">
                    <?php echo $image_field('about_image', 'Photo', (string) $general['about_image']); ?>
                    <div class="lfp-field">
                        <label for="lfp-about-text">Text</label>
                        <textarea id="lfp-about-text" name="about_text" rows="5" placeholder="A short bio."><?php echo $html($general['about_text']); ?></textarea>
                        <p class="lfp-help">Markdown and HTML supported.</p>
                    </div>
                </div>

                <div class="lfp-field">
                    <span class="lfp-label">Social buttons</span>
                    <ul id="lfp-socials" class="lfp-socials" data-sort-list="socials" aria-label="Social buttons"></ul>
                    <div>
                        <button type="button" class="lfp-btn lfp-btn-sm" id="lfp-add-social">
                            <svg viewBox="0 0 24 24" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                            Social button
                        </button>
                    </div>
                </div>

                <div class="lfp-contact">
                    <div class="lfp-segmented" role="tablist" aria-label="Contact card">
                        <button type="button" role="tab" aria-selected="true" data-contact-tab="personal">Personal card</button>
                        <button type="button" role="tab" aria-selected="false" data-contact-tab="business">Business card</button>
                    </div>
                    <?php foreach (['personal', 'business'] as $scope):
                        $c = $general['about_' . $scope];
                    ?>
                        <div class="lfp-contact-pane" data-contact-pane="<?php echo $scope; ?>"<?php echo $scope === 'personal' ? '' : ' hidden'; ?>>
                            <label class="lfp-switch">
                                <input type="checkbox" name="about_<?php echo $scope; ?>_enabled" value="1"<?php echo $on($c['enabled']); ?>>
                                <span>Show a "Save <?php echo $scope; ?> contact" button (vCard download)</span>
                            </label>
                            <label class="lfp-switch">
                                <input type="checkbox" name="about_<?php echo $scope; ?>_show_inline" value="1"<?php echo $on($c['show_inline']); ?>>
                                <span>Also list these details on the page</span>
                            </label>
                            <div class="lfp-grid">
                                <?php foreach (['name' => ['Name', 'text'], 'phone' => ['Phone', 'tel'], 'email' => ['Email', 'email'], 'website' => ['Website', 'url']] as $field => [$label, $type]): ?>
                                    <div class="lfp-field">
                                        <label for="lfp-<?php echo $scope . '-' . $field; ?>"><?php echo $label; ?></label>
                                        <input type="<?php echo $type; ?>" id="lfp-<?php echo $scope . '-' . $field; ?>" name="about_<?php echo $scope . '_' . $field; ?>" value="<?php echo $attr($c[$field]); ?>">
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <div class="lfp-field">
                                <label for="lfp-<?php echo $scope; ?>-address">Address</label>
                                <textarea id="lfp-<?php echo $scope; ?>-address" name="about_<?php echo $scope; ?>_address" rows="2"><?php echo $html($c['address']); ?></textarea>
                                <p class="lfp-help">Markdown and HTML supported.</p>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </fieldset>

        <fieldset class="lfp-card">
            <legend>Footer</legend>
            <label class="lfp-switch">
                <input type="checkbox" name="show_login_link" value="1"<?php echo $on($general['show_login_link']); ?>>
                <span>Show a Login link</span>
            </label>
            <label class="lfp-switch">
                <input type="checkbox" name="show_powered_by" value="1"<?php echo $on($general['show_powered_by']); ?>>
                <span>Show "Powered by"</span>
            </label>
            <div class="lfp-grid">
                <div class="lfp-field">
                    <label for="lfp-pby-text">"Powered by" text</label>
                    <input type="text" id="lfp-pby-text" name="powered_by_text" value="<?php echo $attr($general['powered_by_text']); ?>" placeholder="YOURLS">
                </div>
                <div class="lfp-field">
                    <label for="lfp-pby-url">"Powered by" link</label>
                    <input type="url" id="lfp-pby-url" name="powered_by_url" value="<?php echo $attr($general['powered_by_url']); ?>" placeholder="https://yourls.org">
                </div>
            </div>
            <div class="lfp-field">
                <label for="lfp-footer-html">Extra footer text</label>
                <textarea id="lfp-footer-html" name="footer_custom_html" rows="3" class="lfp-mono" spellcheck="false" placeholder="&copy; 2026 …"><?php echo $html($general['footer_custom_html']); ?></textarea>
                <p class="lfp-help">Markdown and HTML supported. HTML is output without filtering, so only paste HTML you trust.</p>
            </div>
        </fieldset>

        <div class="lfp-pane-foot">
            <button type="button" class="lfp-btn lfp-btn-danger-quiet" data-lfp-reset="profile">Reset profile…</button>
        </div>
    </section>

    <!-- =============================== DESIGN ============================ -->
    <section class="lfp-pane" role="tabpanel" id="lfp-pane-design" aria-labelledby="lfp-tab-design" data-pane="design"<?php echo $active_tab === 'design' ? '' : ' hidden'; ?>>
        <fieldset class="lfp-card">
            <legend>Layout</legend>
            <p class="lfp-help">How many columns the links and groups use. Mobile is below 640&nbsp;px, tablet up to 1024&nbsp;px, desktop above that. Each group can also split its own links into columns (edit the group).</p>
            <div class="lfp-grid lfp-grid-3">
                <?php echo $columns_select('list_columns_mobile', 'Mobile', $appearance['list_columns_mobile']); ?>
                <?php echo $columns_select('list_columns_tablet', 'Tablet', $appearance['list_columns_tablet']); ?>
                <?php echo $columns_select('list_columns_desktop', 'Desktop', $appearance['list_columns_desktop']); ?>
            </div>
            <div class="lfp-grid lfp-grid-3">
                <?php echo $size_field('page_max_width', 'Page max width', $appearance, '640px'); ?>
                <?php echo $size_field('card_gap', 'Gap between items', $appearance, '14px'); ?>
                <?php echo $size_field('border_radius', 'Corner radius', $appearance, '16px'); ?>
            </div>
            <p class="lfp-help">Using 2+ columns? Raise the page max width too (e.g. <code>960px</code>), otherwise the columns get narrow.</p>
        </fieldset>

        <fieldset class="lfp-card">
            <legend>Colors</legend>
            <div class="lfp-grid lfp-grid-3">
                <?php foreach ([
                    'background_color' => ['lfp-bg', 'Background'],
                    'text_color'       => ['lfp-fg', 'Text'],
                    'muted_color'      => ['lfp-muted', 'Muted text'],
                    'card_background'  => ['lfp-card', 'Cards'],
                    'card_hover'       => ['lfp-cardhover', 'Card hover'],
                    'accent_color'     => ['lfp-accent', 'Accent'],
                ] as $key => [$id, $label]): ?>
                    <div class="lfp-field lfp-color">
                        <label for="<?php echo $id; ?>"><?php echo $label; ?></label>
                        <span class="lfp-color-input">
                            <input type="color" id="<?php echo $id; ?>" name="<?php echo $key; ?>" value="<?php echo $attr($appearance[$key]); ?>">
                            <code data-lfp-color-value><?php echo $html($appearance[$key]); ?></code>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <fieldset class="lfp-card">
            <legend>Background image</legend>
            <?php echo $image_field('background_image', 'Image', (string) $appearance['background_image']); ?>
            <div class="lfp-grid lfp-grid-4">
                <div class="lfp-field">
                    <label for="lfp-bg-size">Size</label>
                    <select name="background_size" id="lfp-bg-size">
                        <?php foreach (['cover' => 'Cover (fill)', 'contain' => 'Contain (fit)', 'auto' => 'Original size', '100% 100%' => 'Stretch'] as $v => $l): ?>
                            <option value="<?php echo $attr($v); ?>"<?php echo $sel($appearance['background_size'], $v); ?>><?php echo $l; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="lfp-field">
                    <label for="lfp-bg-repeat">Repeat</label>
                    <select name="background_repeat" id="lfp-bg-repeat">
                        <?php foreach (['no-repeat' => 'No repeat', 'repeat' => 'Repeat', 'repeat-x' => 'Horizontally', 'repeat-y' => 'Vertically', 'space' => 'Space', 'round' => 'Round'] as $v => $l): ?>
                            <option value="<?php echo $v; ?>"<?php echo $sel($appearance['background_repeat'], $v); ?>><?php echo $l; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="lfp-field">
                    <label for="lfp-bg-pos">Position</label>
                    <select name="background_position" id="lfp-bg-pos">
                        <?php foreach (['center', 'top', 'bottom', 'left', 'right', 'top left', 'top right', 'bottom left', 'bottom right'] as $v): ?>
                            <option value="<?php echo $v; ?>"<?php echo $sel($appearance['background_position'], $v); ?>><?php echo ucfirst($v); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="lfp-field">
                    <label for="lfp-bg-attach">Scrolling</label>
                    <select name="background_attachment" id="lfp-bg-attach">
                        <?php foreach (['fixed' => 'Fixed', 'scroll' => 'Scroll with page', 'local' => 'Local'] as $v => $l): ?>
                            <option value="<?php echo $v; ?>"<?php echo $sel($appearance['background_attachment'], $v); ?>><?php echo $l; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <div class="lfp-grid lfp-grid-4">
                <?php echo $size_field('background_blur', 'Blur', $appearance, '0px'); ?>
                <div class="lfp-field">
                    <label for="lfp-bg-bright">Brightness %</label>
                    <input type="number" id="lfp-bg-bright" name="background_brightness" min="0" max="300" value="<?php echo $attr($appearance['background_brightness']); ?>">
                </div>
                <div class="lfp-field">
                    <label for="lfp-bg-sat">Saturation %</label>
                    <input type="number" id="lfp-bg-sat" name="background_saturation" min="0" max="300" value="<?php echo $attr($appearance['background_saturation']); ?>">
                </div>
                <div class="lfp-field lfp-color">
                    <label for="lfp-bg-overlay-c">Overlay</label>
                    <span class="lfp-color-input">
                        <input type="color" id="lfp-bg-overlay-c" name="background_overlay_color" value="<?php echo $attr($appearance['background_overlay_color']); ?>">
                        <input type="number" name="background_overlay_opacity" min="0" max="100" value="<?php echo $attr($appearance['background_overlay_opacity']); ?>" aria-label="Overlay opacity in percent" title="Opacity %">
                    </span>
                </div>
            </div>
        </fieldset>

        <fieldset class="lfp-card">
            <legend>Sizes &amp; spacing</legend>
            <div class="lfp-grid lfp-grid-4">
                <?php echo $size_field('page_padding_top', 'Page top', $appearance, '56px'); ?>
                <?php echo $size_field('page_padding_bottom', 'Page bottom', $appearance, '80px'); ?>
                <?php echo $size_field('page_padding_x', 'Page sides', $appearance, '20px'); ?>
                <?php echo $size_field('icon_size', 'Link icon', $appearance, '44px'); ?>
                <?php echo $size_field('card_padding_y', 'Card padding (vertical)', $appearance, '14px'); ?>
                <?php echo $size_field('card_padding_x', 'Card padding (horizontal)', $appearance, '18px'); ?>
                <?php echo $size_field('logo_size', 'Logo', $appearance, '96px'); ?>
                <?php echo $size_field('about_photo_size', 'About photo', $appearance, '120px'); ?>
            </div>
            <div class="lfp-inline-switches">
                <label class="lfp-switch">
                    <input type="checkbox" name="logo_round" value="1"<?php echo $on($appearance['logo_round']); ?>>
                    <span>Round logo</span>
                </label>
                <label class="lfp-switch">
                    <input type="checkbox" name="about_photo_round" value="1"<?php echo $on($appearance['about_photo_round']); ?>>
                    <span>Round About photo</span>
                </label>
            </div>
            <p class="lfp-help">Any CSS length works: <code>px</code>, <code>rem</code>, <code>%</code>, <code>vw</code>, <code>clamp()</code>, <code>calc()</code>… A bare number becomes <code>px</code>. With <em>Round logo</em> off, the logo keeps its own shape: the Logo size is its width, without shadow or rounded corners.</p>
        </fieldset>

        <fieldset class="lfp-card">
            <legend>Typography</legend>
            <?php
            // One block per font: body text ("font_") and titles ("heading_font_").
            foreach (['font_' => 'Body text', 'heading_font_' => 'Titles'] as $p => $heading):
                $id      = 'lfp-' . str_replace('_', '-', $p);           // lfp-font- / lfp-heading-font-
                $is_body = $p === 'font_';
                $source  = (string) $appearance[$p . 'source'];
            ?>
            <div class="lfp-font-group" data-lfp-font="<?php echo $attr($p); ?>">
                <div class="lfp-grid">
                    <div class="lfp-field">
                        <label for="<?php echo $id; ?>source"><?php echo $html($heading); ?> font</label>
                        <select name="<?php echo $p; ?>source" id="<?php echo $id; ?>source" data-lfp-font-source>
                            <?php if (!$is_body): ?>
                                <option value="same"<?php echo $sel($source, 'same'); ?>>Same as body text</option>
                            <?php endif; ?>
                            <option value="system"<?php echo $sel($source, 'system'); ?>>System font stack</option>
                            <option value="google"<?php echo $sel($source, 'google'); ?>>Google Fonts</option>
                            <option value="custom"<?php echo $sel($source, 'custom'); ?>>Upload a font</option>
                        </select>
                        <?php if (!$is_body): ?>
                            <p class="lfp-help">Page title, group titles, link titles and headings in the About text.</p>
                        <?php endif; ?>
                    </div>
                    <div class="lfp-field" data-lfp-fontblock="google">
                        <label for="<?php echo $id; ?>weights">Weights</label>
                        <input type="text" id="<?php echo $id; ?>weights" name="<?php echo $p; ?>google_weights" value="<?php echo $attr($appearance[$p . 'google_weights']); ?>" placeholder="<?php echo $is_body ? '400;600;700' : '600;700'; ?>">
                    </div>
                </div>
                <div class="lfp-field" data-lfp-fontblock="system">
                    <label for="<?php echo $id; ?>family">Font stack</label>
                    <input type="text" id="<?php echo $id; ?>family" name="<?php echo $p; ?>family" value="<?php echo $attr($appearance[$p . 'family']); ?>" spellcheck="false" data-lfp-font-stack<?php echo $is_body ? '' : ' placeholder="Same stack as the body text"'; ?>>
                </div>
                <div class="lfp-field" data-lfp-fontblock="google">
                    <label for="<?php echo $id; ?>search">Google font</label>
                    <div class="lfp-font-picker">
                        <input type="search" id="<?php echo $id; ?>search" placeholder="Search fonts…" autocomplete="off" data-lfp-font-search>
                        <select id="<?php echo $id; ?>google" name="<?php echo $p; ?>google" size="6" aria-label="<?php echo $attr($heading); ?> Google font" data-lfp-font-google data-value="<?php echo $attr($appearance[$p . 'google']); ?>">
                            <?php if ($is_body): // the titles list is copied from this one by admin.js ?>
                                <?php foreach (lfp_get_google_fonts() as $f): ?>
                                    <option value="<?php echo $attr($f['family']); ?>" data-category="<?php echo $attr($f['category']); ?>"<?php echo $sel($appearance['font_google'], $f['family']); ?>><?php echo $html($f['family']); ?> (<?php echo $html($f['category']); ?>)</option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>
                </div>
                <div class="lfp-field" data-lfp-fontblock="custom">
                    <label for="<?php echo $id; ?>file">Font file</label>
                    <input type="file" id="<?php echo $id; ?>file" name="<?php echo $p; ?>custom_file" accept=".woff2,.woff,.ttf,.otf" data-lfp-font-file>
                    <input type="hidden" name="<?php echo $p; ?>custom_url" value="<?php echo $attr($appearance[$p . 'custom_url']); ?>">
                    <input type="hidden" name="<?php echo $p; ?>custom_format" value="<?php echo $attr($appearance[$p . 'custom_format']); ?>">
                    <p class="lfp-help">
                        <?php if ($appearance[$p . 'custom_url'] !== ''): ?>
                            In use: <code><?php echo $html(basename((string) parse_url((string) $appearance[$p . 'custom_url'], PHP_URL_PATH))); ?></code>.
                        <?php endif; ?>
                        .woff2, .woff, .ttf or .otf, up to 5&nbsp;MB.
                    </p>
                </div>
            </div>
            <?php endforeach; ?>
            <div class="lfp-font-preview" id="lfp-font-preview" aria-hidden="true">
                <div class="lfp-fp-title" data-lfp-fp="title_size">Page title</div>
                <div class="lfp-fp-tagline" data-lfp-fp="subtitle_size">A short tagline below the title</div>
                <div class="lfp-fp-group" data-lfp-fp="category_title_size">Group title</div>
                <div class="lfp-fp-link" data-lfp-fp="link_title_size">Link title</div>
                <div class="lfp-fp-body" data-lfp-fp="body_size">Body text: the quick brown fox jumps over the lazy dog. 0123456789</div>
            </div>
            <div class="lfp-grid lfp-grid-4">
                <?php echo $size_field('title_size', 'Title', $appearance, '1.75rem'); ?>
                <?php echo $size_field('subtitle_size', 'Tagline', $appearance, '1rem'); ?>
                <?php echo $size_field('category_title_size', 'Group title', $appearance, '1.15rem'); ?>
                <?php echo $size_field('link_title_size', 'Link title', $appearance, '1rem'); ?>
                <?php echo $size_field('body_size', 'Body text', $appearance, '0.95rem'); ?>
            </div>
        </fieldset>

        <fieldset class="lfp-card">
            <legend>Custom CSS</legend>
            <div class="lfp-field">
                <label for="lfp-customcss" class="lfp-visually-hidden">Custom CSS</label>
                <textarea id="lfp-customcss" name="custom_css" rows="7" class="lfp-mono" spellcheck="false" placeholder=".lfp-link { … }"><?php echo $html($appearance['custom_css']); ?></textarea>
                <p class="lfp-help">Added after the built-in styles of this page only. See <a href="https://github.com/toineenzo/YOURLS-Link-Front-Page/blob/main/CSS.md" target="_blank" rel="noopener">CSS.md</a> for the classes and variables you can target.</p>
            </div>
        </fieldset>

        <div class="lfp-pane-foot">
            <button type="button" class="lfp-btn lfp-btn-danger-quiet" data-lfp-reset="design">Reset design…</button>
        </div>
    </section>

    <!-- ================================ PAGE ============================= -->
    <section class="lfp-pane" role="tabpanel" id="lfp-pane-page" aria-labelledby="lfp-tab-page" data-pane="page"<?php echo $active_tab === 'page' ? '' : ' hidden'; ?>>
        <fieldset class="lfp-card">
            <legend>This page</legend>
            <div class="lfp-grid">
                <div class="lfp-field">
                    <label for="lfp-page-label">Name in the admin</label>
                    <input type="text" id="lfp-page-label" name="page_label" value="<?php echo $attr($current_page['label']); ?>">
                </div>
                <div class="lfp-field">
                    <label for="lfp-page-path">Address</label>
                    <div class="lfp-prefix-input">
                        <span><bdi><?php echo $html($site_root); ?></bdi></span>
                        <?php if ($is_main): ?>
                            <input type="text" id="lfp-page-path" value="" disabled placeholder="(site root)">
                        <?php else: ?>
                            <input type="text" id="lfp-page-path" name="page_path" value="<?php echo $attr($current_page['path']); ?>" required pattern="[A-Za-z0-9_\-]+" spellcheck="false">
                        <?php endif; ?>
                    </div>
                    <p class="lfp-help"><?php echo $is_main
                        ? 'The main page is always at the site root.'
                        : 'Letters, digits, "-" and "_". A path that is already a shortlink keyword is refused, and YOURLS won\'t create shortlinks with this path.'; ?></p>
                </div>
            </div>
        </fieldset>

        <fieldset class="lfp-card">
            <legend>Browser tab</legend>
            <div class="lfp-grid">
                <div class="lfp-field">
                    <label for="lfp-tab-title">Tab title</label>
                    <input type="text" id="lfp-tab-title" name="tab_title" value="<?php echo $attr($general['tab_title']); ?>" placeholder="<?php echo $attr(trim(strip_tags(lfp_render_inline((string) $general['site_title']))) ?: parse_url(YOURLS_SITE, PHP_URL_HOST)); ?>">
                    <p class="lfp-help">Empty = the page title from the Profile tab, or the domain when that is empty too.</p>
                </div>
                <?php echo $image_field('site_favicon', 'Tab icon', (string) $general['site_favicon'], 'Empty = use the logo.', 'image/*,.ico'); ?>
            </div>
            <label class="lfp-switch">
                <input type="checkbox" name="open_in_new_tab" value="1"<?php echo $on($general['open_in_new_tab']); ?>>
                <span>Open links in a new tab</span>
            </label>
        </fieldset>

        <fieldset class="lfp-card">
            <legend>Password</legend>
            <?php $has_password = $general['password_hash'] !== ''; ?>
            <div class="lfp-field lfp-field--narrow">
                <label for="lfp-page-password"><?php echo $has_password ? 'New password' : 'Password'; ?></label>
                <input type="password" id="lfp-page-password" name="page_password" autocomplete="new-password" placeholder="<?php echo $has_password ? 'Leave empty to keep the current password' : 'Leave empty for a public page'; ?>">
            </div>
            <p class="lfp-help"><?php echo $has_password
                ? 'This page is protected. Visitors enter the password once per device (remembered for 30 days). A new password signs everyone out.'
                : 'Visitors have to enter this password to see the page. It is remembered for 30 days on their device. Protected pages are hidden from search engines.'; ?></p>
            <?php if ($has_password): ?>
                <label class="lfp-switch">
                    <input type="checkbox" name="page_password_remove" value="1">
                    <span>Remove the password (make the page public)</span>
                </label>
            <?php endif; ?>
        </fieldset>

        <fieldset class="lfp-card">
            <legend>Search engines &amp; sharing</legend>
            <div class="lfp-field">
                <label for="lfp-meta-title">Meta title</label>
                <input type="text" id="lfp-meta-title" name="meta_title" value="<?php echo $attr($general['meta_title']); ?>" placeholder="Same as the tab title">
                <p class="lfp-help">Title for link previews (WhatsApp, LinkedIn, Facebook, …) and a hint for search engines. Google usually shows the tab title in its results, so keep that one meaningful too. Empty = the tab title.</p>
            </div>
            <div class="lfp-field">
                <label for="lfp-meta-description">Meta description</label>
                <textarea id="lfp-meta-description" name="meta_description" rows="2" maxlength="300" placeholder="Same as the tagline"><?php echo $html($general['meta_description']); ?></textarea>
                <p class="lfp-help">The text below the title in Google and in link previews. Aim for about 150 characters. Empty = the tagline from the Profile tab.</p>
            </div>
            <label class="lfp-switch">
                <input type="checkbox" name="noindex" value="1"<?php echo $on($general['noindex']); ?>>
                <span>Hide this page from search engines</span>
            </label>
            <p class="lfp-help">Asks Google and other search engines not to list this page. Visitors with the link can still open it, and link previews keep working.</p>
        </fieldset>

        <?php if (!$is_main): ?>
            <fieldset class="lfp-card lfp-card--danger">
                <legend>Delete page</legend>
                <div class="lfp-danger-row">
                    <span>Delete this page with all its links and settings.</span>
                    <button type="button" class="lfp-btn lfp-btn-danger" data-lfp-delete-page>Delete page…</button>
                </div>
            </fieldset>
        <?php endif; ?>
    </section>

    <!-- =============================== GLOBAL ============================ -->
    <section class="lfp-pane" role="tabpanel" id="lfp-pane-global" aria-labelledby="lfp-tab-global" data-pane="global"<?php echo $active_tab === 'global' ? '' : ' hidden'; ?>>
        <p class="lfp-intro">These settings apply to every link page.</p>
        <fieldset class="lfp-card">
            <legend>General</legend>
            <label class="lfp-switch">
                <input type="checkbox" name="enabled" value="1"<?php echo $on($global['enabled']); ?>>
                <span>Link Front Page is on (replaces the YOURLS homepage and serves the extra pages)</span>
            </label>
            <div class="lfp-field lfp-field--narrow">
                <label for="lfp-login-path">Login path</label>
                <div class="lfp-prefix-input">
                    <span><bdi><?php echo $html($site_root); ?></bdi></span>
                    <input type="text" id="lfp-login-path" name="login_path" value="<?php echo $attr($global['login_path']); ?>" placeholder="login" spellcheck="false">
                </div>
                <p class="lfp-help">Redirects to the YOURLS admin. Leave empty to turn it off.</p>
            </div>
        </fieldset>

        <fieldset class="lfp-card">
            <legend>Shortlink not found</legend>
            <div class="lfp-field lfp-field--narrow">
                <label for="lfp-nf-mode">When someone visits a shortlink that doesn't exist</label>
                <select id="lfp-nf-mode" name="not_found_mode">
                    <option value="default"<?php echo $sel($global['not_found_mode'], 'default'); ?>>Do what YOURLS does (redirect to the homepage)</option>
                    <option value="root"<?php echo $sel($global['not_found_mode'], 'root'); ?>>Redirect to the main link page</option>
                    <option value="redirect"<?php echo $sel($global['not_found_mode'], 'redirect'); ?>>Redirect to a URL or shortlink</option>
                    <option value="page"<?php echo $sel($global['not_found_mode'], 'page'); ?>>Show a 404 page in the main page's design</option>
                </select>
            </div>
            <div class="lfp-subsection" data-lfp-nf-section="target">
                <div class="lfp-grid">
                    <div class="lfp-field">
                        <label for="lfp-nf-target-type">Target</label>
                        <select id="lfp-nf-target-type" name="not_found_target_type">
                            <option value="url"<?php echo $sel($global['not_found_target_type'], 'url'); ?>>Custom URL</option>
                            <option value="keyword"<?php echo $sel($global['not_found_target_type'], 'keyword'); ?>>YOURLS shortlink</option>
                        </select>
                    </div>
                    <div class="lfp-field" data-lfp-nf-target="url">
                        <label for="lfp-nf-url">URL</label>
                        <input type="url" id="lfp-nf-url" name="not_found_target_url" value="<?php echo $attr($global['not_found_target_url']); ?>" placeholder="https://example.com/oops">
                    </div>
                    <div class="lfp-field" data-lfp-nf-target="keyword">
                        <span class="lfp-label">Shortlink</span>
                        <div class="lfp-keyword-pick">
                            <input type="hidden" name="not_found_target_keyword" id="lfp-nf-keyword-input" value="<?php echo $attr($global['not_found_target_keyword']); ?>">
                            <code id="lfp-nf-keyword-display"><?php echo $global['not_found_target_keyword'] !== '' ? $html($global['not_found_target_keyword']) : '—'; ?></code>
                            <button type="button" class="lfp-btn lfp-btn-sm" id="lfp-nf-pick">Choose…</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="lfp-subsection" data-lfp-nf-section="page">
                <div class="lfp-grid">
                    <div class="lfp-field">
                        <label for="lfp-nf-title">Heading</label>
                        <input type="text" id="lfp-nf-title" name="not_found_title" value="<?php echo $attr($global['not_found_title']); ?>" placeholder="Link not found">
                    </div>
                    <div class="lfp-field">
                        <label for="lfp-nf-btn">Button label</label>
                        <input type="text" id="lfp-nf-btn" name="not_found_button_label" value="<?php echo $attr($global['not_found_button_label']); ?>" placeholder="Back to homepage">
                    </div>
                </div>
                <div class="lfp-field">
                    <label for="lfp-nf-msg">Message</label>
                    <textarea id="lfp-nf-msg" name="not_found_message" rows="3" placeholder="The short link you tried to visit does not exist or has been removed."><?php echo $html($global['not_found_message']); ?></textarea>
                    <p class="lfp-help">Markdown and HTML supported.</p>
                </div>
            </div>
        </fieldset>
    </section>

    <div class="lfp-savebar" data-lfp-savebar>
        <span class="lfp-savebar-status" data-lfp-dirty-status aria-live="polite">All changes saved</span>
        <button type="submit" class="lfp-btn lfp-btn-primary">Save changes</button>
    </div>
</form>

<form id="lfp-reset-form" method="post" action="<?php echo $attr($action_url); ?>" hidden>
    <?php yourls_nonce_field(LFP_NONCE_ACTION); ?>
    <input type="hidden" name="lfp_action" value="reset">
    <input type="hidden" name="reset_scope" value="">
    <input type="hidden" name="active_tab" value="">
</form>

<form id="lfp-delete-form" method="post" action="<?php echo $attr($action_url); ?>" hidden>
    <?php yourls_nonce_field(LFP_NONCE_ACTION); ?>
    <input type="hidden" name="lfp_action" value="delete_page">
</form>

<footer class="lfp-pluginfoot">
    <a href="https://github.com/toineenzo/YOURLS-Link-Front-Page" target="_blank" rel="noopener">Link Front Page v<?php echo $html(LFP_VERSION); ?></a>
    <span aria-hidden="true">&middot;</span>
    <span>by <a href="https://toine.click" target="_blank" rel="noopener">Toine Rademacher</a></span>
</footer>

<!-- ============================== DIALOGS =============================== -->

<dialog id="lfp-item-dialog" class="lfp-dialog lfp-dialog--wide" aria-labelledby="lfp-item-dialog-title">
    <form method="dialog" class="lfp-dialog-form" data-lfp-item-form>
        <header class="lfp-dialog-head">
            <h3 id="lfp-item-dialog-title">Edit link</h3>
            <button type="button" class="lfp-icon-btn" data-lfp-dialog-close aria-label="Close">
                <svg viewBox="0 0 24 24" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </header>
        <div class="lfp-dialog-body">
            <div data-for="link">
                <div class="lfp-segmented" role="radiogroup" aria-label="Link type">
                    <button type="button" role="radio" data-lfp-source="keyword">YOURLS shortlink</button>
                    <button type="button" role="radio" data-lfp-source="url">Custom URL</button>
                </div>
                <div class="lfp-field" data-source-block="keyword">
                    <span class="lfp-label">Shortlink</span>
                    <div class="lfp-keyword-pick">
                        <code data-lfp-i="keyword-display">—</code>
                        <span class="lfp-keyword-target" data-lfp-i="keyword-url"></span>
                        <button type="button" class="lfp-btn lfp-btn-sm" data-lfp-i="pick">Choose…</button>
                    </div>
                    <p class="lfp-help">Visitors go through the shortlink, so YOURLS keeps counting clicks.</p>
                </div>
                <div class="lfp-field" data-source-block="url">
                    <label for="lfp-i-url">Destination URL</label>
                    <input type="url" id="lfp-i-url" data-lfp-i="url" placeholder="https://example.com/page">
                    <p class="lfp-help">Opens directly, without YOURLS click stats.</p>
                </div>
            </div>

            <div class="lfp-grid">
                <div class="lfp-field">
                    <label for="lfp-i-title">Title <span class="lfp-optional" data-for="link">(optional)</span></label>
                    <input type="text" id="lfp-i-title" data-lfp-i="title">
                </div>
                <div class="lfp-field">
                    <label for="lfp-i-desc">Description</label>
                    <textarea id="lfp-i-desc" rows="2" data-lfp-i="description"></textarea>
                    <p class="lfp-help">Markdown and HTML supported.</p>
                </div>
            </div>

            <div class="lfp-field">
                <label for="lfp-i-image"><span data-for="link">Icon</span><span data-for="category">Image</span></label>
                <div class="lfp-image-field">
                    <span class="lfp-image-preview" data-lfp-i="image-preview" aria-hidden="true"></span>
                    <div class="lfp-image-controls">
                        <input type="text" inputmode="url" id="lfp-i-image" data-lfp-i="image" placeholder="https://…">
                        <div class="lfp-image-actions">
                            <input type="file" accept="image/*" hidden data-lfp-i="image-file">
                            <button type="button" class="lfp-btn lfp-btn-sm" data-lfp-i="image-upload">Upload…</button>
                            <button type="button" class="lfp-btn lfp-btn-sm" data-lfp-i="favicon" data-for="link">Use site icon</button>
                            <button type="button" class="lfp-btn lfp-btn-sm lfp-btn-quiet" data-lfp-i="image-clear">Remove</button>
                        </div>
                    </div>
                </div>
            </div>

            <div data-for="category" class="lfp-dialog-section">
                <h4>Group layout</h4>
                <div class="lfp-grid lfp-grid-3">
                    <div class="lfp-field">
                        <label for="lfp-i-layout">Image position</label>
                        <select id="lfp-i-layout" data-lfp-i="image_layout">
                            <option value="banner">Banner above the title</option>
                            <option value="inline">Icon next to the title</option>
                        </select>
                    </div>
                    <div class="lfp-field">
                        <label for="lfp-i-fit">Image fit</label>
                        <select id="lfp-i-fit" data-lfp-i="image_fit">
                            <option value="cover">Fill (crop)</option>
                            <option value="contain">Fit (no crop)</option>
                        </select>
                    </div>
                    <div class="lfp-field">
                        <label for="lfp-i-size">Image size</label>
                        <input type="text" id="lfp-i-size" data-lfp-i="image_size" placeholder="auto" spellcheck="false">
                        <p class="lfp-help" data-lfp-i="size-help"></p>
                    </div>
                </div>
                <div class="lfp-grid lfp-grid-3">
                    <?php foreach (['mobile' => 'Columns on mobile', 'tablet' => 'Columns on tablet', 'desktop' => 'Columns on desktop'] as $bp => $label): ?>
                        <div class="lfp-field">
                            <label for="lfp-i-cols-<?php echo $bp; ?>"><?php echo $label; ?></label>
                            <select id="lfp-i-cols-<?php echo $bp; ?>" data-lfp-i="cols-<?php echo $bp; ?>">
                                <?php for ($i = 1; $i <= 4; $i++): ?><option value="<?php echo $i; ?>"><?php echo $i; ?></option><?php endfor; ?>
                            </select>
                        </div>
                    <?php endforeach; ?>
                </div>
                <label class="lfp-switch">
                    <input type="checkbox" data-lfp-i="wide">
                    <span>Full width when the page uses columns</span>
                </label>
            </div>

            <div class="lfp-dialog-section">
                <h4>Placement</h4>
                <div class="lfp-grid">
                    <div class="lfp-field" data-for="link">
                        <label for="lfp-i-group">Group</label>
                        <select id="lfp-i-group" data-lfp-i="group"></select>
                    </div>
                    <div class="lfp-field">
                        <label for="lfp-i-page">Page</label>
                        <select id="lfp-i-page" data-lfp-i="page"></select>
                        <p class="lfp-help" data-lfp-i="page-help" hidden>Moves when you save the page.</p>
                    </div>
                </div>
                <label class="lfp-switch">
                    <input type="checkbox" data-lfp-i="hidden">
                    <span>Hide on the public page (keep it here for later)</span>
                </label>
            </div>
        </div>
        <footer class="lfp-dialog-foot">
            <button type="button" class="lfp-btn lfp-btn-danger-quiet" data-lfp-i="delete">Delete</button>
            <span class="lfp-dialog-foot-spacer"></span>
            <button type="button" class="lfp-btn" data-lfp-dialog-close>Cancel</button>
            <button type="button" class="lfp-btn lfp-btn-primary" data-lfp-i="save">Apply</button>
        </footer>
    </form>
</dialog>

<dialog id="lfp-imgrid-dialog" class="lfp-dialog" aria-labelledby="lfp-imgrid-dialog-title">
    <form method="dialog" class="lfp-dialog-form" id="lfp-imgrid-form">
        <header class="lfp-dialog-head">
            <h3 id="lfp-imgrid-dialog-title">Add image tile</h3>
            <button type="button" class="lfp-icon-btn" data-lfp-dialog-close aria-label="Close">
                <svg viewBox="0 0 24 24" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </header>
        <div class="lfp-dialog-body">
            <div class="lfp-field">
                <label for="lfp-imgrid-image-url">Image</label>
                <div class="lfp-image-field">
                    <span class="lfp-image-preview lfp-image-preview--square" id="lfp-imgrid-preview" aria-hidden="true"></span>
                    <div class="lfp-image-controls">
                        <input type="text" inputmode="url" id="lfp-imgrid-image-url" placeholder="https://example.com/photo.jpg">
                        <div class="lfp-image-actions">
                            <input type="file" id="lfp-imgrid-image-file" accept="image/*" hidden>
                            <button type="button" class="lfp-btn lfp-btn-sm" id="lfp-imgrid-image-upload">Upload…</button>
                        </div>
                    </div>
                </div>
            </div>
            <div class="lfp-grid">
                <div class="lfp-field">
                    <label for="lfp-imgrid-source">Links to</label>
                    <select id="lfp-imgrid-source">
                        <option value="url">A URL</option>
                        <option value="keyword">A YOURLS shortlink</option>
                    </select>
                </div>
                <div class="lfp-field" data-lfp-imgrid-block="url">
                    <label for="lfp-imgrid-url">URL</label>
                    <input type="url" id="lfp-imgrid-url" placeholder="https://example.com/post">
                </div>
                <div class="lfp-field" data-lfp-imgrid-block="keyword" hidden>
                    <span class="lfp-label">Shortlink</span>
                    <div class="lfp-keyword-pick">
                        <code id="lfp-imgrid-keyword-display">—</code>
                        <button type="button" class="lfp-btn lfp-btn-sm" id="lfp-imgrid-pick">Choose…</button>
                    </div>
                </div>
            </div>
            <div class="lfp-grid">
                <div class="lfp-field">
                    <label for="lfp-imgrid-title-input">Caption</label>
                    <input type="text" id="lfp-imgrid-title-input" placeholder="e.g. New blog post">
                </div>
                <div class="lfp-field">
                    <label for="lfp-imgrid-show-mode">Show caption</label>
                    <select id="lfp-imgrid-show-mode">
                        <option value="always">Always</option>
                        <option value="hover">On hover</option>
                        <option value="never">Never</option>
                    </select>
                </div>
            </div>
            <p class="lfp-form-error" id="lfp-imgrid-error" role="alert" hidden></p>
        </div>
        <footer class="lfp-dialog-foot">
            <span class="lfp-dialog-foot-spacer"></span>
            <button type="button" class="lfp-btn" data-lfp-dialog-close>Cancel</button>
            <button type="button" class="lfp-btn lfp-btn-primary" id="lfp-imgrid-save">Apply</button>
        </footer>
    </form>
</dialog>

<dialog id="lfp-newpage-dialog" class="lfp-dialog" aria-labelledby="lfp-newpage-title">
    <form method="post" class="lfp-dialog-form" action="<?php echo $attr(lfp_admin_url()); ?>">
        <?php yourls_nonce_field(LFP_NONCE_ACTION); ?>
        <input type="hidden" name="lfp_action" value="create_page">
        <header class="lfp-dialog-head">
            <h3 id="lfp-newpage-title">New link page</h3>
            <button type="button" class="lfp-icon-btn" data-lfp-dialog-close aria-label="Close">
                <svg viewBox="0 0 24 24" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </header>
        <div class="lfp-dialog-body">
            <div class="lfp-field">
                <label for="lfp-new-label">Name</label>
                <input type="text" id="lfp-new-label" name="new_page_label" required placeholder="e.g. Students">
            </div>
            <div class="lfp-field">
                <label for="lfp-new-path">Address</label>
                <div class="lfp-prefix-input">
                    <span><bdi><?php echo $html($site_root); ?></bdi></span>
                    <input type="text" id="lfp-new-path" name="new_page_path" required pattern="[A-Za-z0-9_\-]+" spellcheck="false" placeholder="students">
                </div>
                <p class="lfp-help">One word: letters, digits, "-" and "_". It can't be an existing shortlink keyword.</p>
            </div>
            <div class="lfp-field">
                <label for="lfp-new-copy">Start from</label>
                <select id="lfp-new-copy" name="new_page_copy">
                    <option value="">An empty page</option>
                    <?php foreach ($pages as $p): ?>
                        <option value="<?php echo $attr($p['id']); ?>">A copy of /<?php echo $html($p['path']); ?> — <?php echo $html($p['label']); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <p class="lfp-help" data-lfp-newpage-dirty hidden>You have unsaved changes on this page. Save them first, or they will be lost.</p>
        </div>
        <footer class="lfp-dialog-foot">
            <span class="lfp-dialog-foot-spacer"></span>
            <button type="button" class="lfp-btn" data-lfp-dialog-close>Cancel</button>
            <button type="submit" class="lfp-btn lfp-btn-primary">Create page</button>
        </footer>
    </form>
</dialog>

<dialog id="lfp-confirm" class="lfp-dialog lfp-dialog--small" aria-labelledby="lfp-confirm-title">
    <form method="dialog" class="lfp-dialog-form">
        <header class="lfp-dialog-head">
            <h3 id="lfp-confirm-title">Are you sure?</h3>
        </header>
        <div class="lfp-dialog-body">
            <p id="lfp-confirm-message"></p>
        </div>
        <footer class="lfp-dialog-foot">
            <span class="lfp-dialog-foot-spacer"></span>
            <button type="button" class="lfp-btn" id="lfp-confirm-cancel">Cancel</button>
            <button type="button" class="lfp-btn lfp-btn-primary" id="lfp-confirm-ok">Confirm</button>
        </footer>
    </form>
</dialog>

<dialog id="lfp-picker" class="lfp-dialog" aria-labelledby="lfp-picker-title">
    <form method="dialog" class="lfp-dialog-form">
        <header class="lfp-dialog-head">
            <h3 id="lfp-picker-title">Choose a shortlink</h3>
            <button type="button" class="lfp-icon-btn" data-lfp-dialog-close aria-label="Close">
                <svg viewBox="0 0 24 24" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
            </button>
        </header>
        <div class="lfp-dialog-body lfp-picker-body">
            <input type="search" id="lfp-picker-q" placeholder="Search keyword, title or URL…" autocomplete="off" aria-label="Search shortlinks">
            <ul id="lfp-picker-list" class="lfp-picker-list" role="listbox" aria-label="Shortlinks"></ul>
            <p class="lfp-help">Shows the first 200 matches.</p>
        </div>
    </form>
</dialog>

</div>

<script id="lfp-bootstrap" type="application/json"><?php echo json_encode($bootstrap, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP); ?></script>
<script src="<?php echo $attr(lfp_asset_url('assets/admin.js')); ?>"></script>
