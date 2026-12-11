<?php
/**
 * Public link page. Rendered by lfp_render_frontend() for "/" and every sub
 * page path.
 *
 * @var array $page  Page index row: id, path, label
 * @var array $data  lfp_get_page_data(): general, appearance, items, image_grid
 */

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH')) {
    die();
}

$general    = $data['general'];
$appearance = $data['appearance'];
$items      = $data['items'];
$image_grid = $data['image_grid'];
$page_url   = lfp_page_url($page);
$login_path = trim((string) lfp_get_global()['login_path'], '/');

$site_title       = $general['site_title'] !== '' ? (string) $general['site_title'] : (string) parse_url(YOURLS_SITE, PHP_URL_HOST);
$site_title_plain = trim(strip_tags(lfp_render_inline($site_title)));
$site_desc        = (string) $general['site_description'];
$site_desc_plain  = trim(strip_tags(lfp_render_text($site_desc)));
$tab_title        = trim((string) $general['tab_title']) ?: $site_title_plain;
$meta_title       = trim((string) $general['meta_title']) ?: $tab_title;
$meta_desc        = trim((string) $general['meta_description']) ?: $site_desc_plain;
$site_logo        = (string) $general['site_logo'];
$site_favicon     = trim((string) $general['site_favicon']) ?: $site_logo;
$new_tab          = !empty($general['open_in_new_tab']);
$link_attrs       = $new_tab ? ' target="_blank" rel="noopener noreferrer"' : ' rel="noopener"';
$lang             = defined('YOURLS_LANG') && YOURLS_LANG !== '' ? strtolower(substr((string) YOURLS_LANG, 0, 2)) : 'en';

/** One link card. */
$render_link = static function (array $item) use ($link_attrs): string {
    $link = lfp_resolve_link($item);
    if ($link === null) {
        return '';
    }
    $image = $link['image'] !== ''
        ? '<span class="lfp-link-image"><img src="' . yourls_esc_url($link['image']) . '" alt="" loading="lazy"></span>'
        : '';
    $desc = $link['description'] !== ''
        ? '<span class="lfp-link-desc">' . lfp_render_inline($link['description']) . '</span>'
        : '';
    return '<a class="lfp-link" href="' . yourls_esc_url($link['url']) . '"' . $link_attrs . '>'
        . $image
        . '<span class="lfp-link-text"><span class="lfp-link-title">' . lfp_render_inline($link['title']) . '</span>' . $desc . '</span>'
        . '<span class="lfp-link-arrow" aria-hidden="true">&rarr;</span>'
        . '</a>';
};

/** One group box. */
$render_group = static function (array $group) use ($render_link): string {
    if (!empty($group['hidden'])) {
        return '';
    }
    $links = implode('', array_map($render_link, is_array($group['children'] ?? null) ? $group['children'] : []));
    $title = trim((string) ($group['title'] ?? ''));
    $desc  = trim((string) ($group['description'] ?? ''));
    $image = trim((string) ($group['image'] ?? ''));
    if ($links === '' && $title === '' && $desc === '') {
        return '';
    }

    $layout  = ($group['image_layout'] ?? 'banner') === 'inline' ? 'inline' : 'banner';
    $columns = is_array($group['columns'] ?? null) ? $group['columns'] : [];
    $style   = sprintf(
        '--lfp-cols-m:%d;--lfp-cols-t:%d;--lfp-cols-d:%d;--lfp-cat-img-fit:%s;',
        lfp_clamp_int($columns['mobile'] ?? 1, 1, 4, 1),
        lfp_clamp_int($columns['tablet'] ?? 1, 1, 4, 1),
        lfp_clamp_int($columns['desktop'] ?? 1, 1, 4, 1),
        ($group['image_fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover',
    );
    $size = lfp_sanitize_size((string) ($group['image_size'] ?? ''), '');
    if ($size !== '') {
        $style .= '--lfp-cat-img-size:' . $size . ';';
    }

    $classes = 'lfp-category lfp-category--image-' . $layout
        . ($image !== '' ? ' has-image' : '')
        . ($size !== '' ? ' has-image-size' : '')
        . (!empty($group['wide']) ? ' is-wide' : '');
    $img_tag = $image !== '' ? '<img src="' . yourls_esc_url($image) . '" alt="" loading="lazy">' : '';

    $html = '<article class="' . $classes . '" style="' . yourls_esc_attr($style) . '">';
    if ($layout === 'banner' && $img_tag !== '') {
        $html .= '<div class="lfp-category-image">' . $img_tag . '</div>';
    }
    if ($title !== '' || $desc !== '' || ($layout === 'inline' && $img_tag !== '')) {
        $html .= '<header class="lfp-category-head">';
        if ($layout === 'inline' && $img_tag !== '') {
            $html .= '<span class="lfp-category-icon">' . $img_tag . '</span>';
        }
        $html .= '<div class="lfp-category-heading">';
        if ($title !== '') {
            $html .= '<h2 class="lfp-category-title">' . lfp_render_inline($title) . '</h2>';
        }
        if ($desc !== '') {
            $html .= '<div class="lfp-category-desc">' . lfp_render_text($desc) . '</div>';
        }
        $html .= '</div></header>';
    }
    if ($links !== '') {
        $html .= '<div class="lfp-category-links">' . $links . '</div>';
    }
    return $html . '</article>';
};

$list_html = '';
foreach ($items as $item) {
    if (is_array($item)) {
        $list_html .= ($item['type'] ?? 'link') === 'category' ? $render_group($item) : $render_link($item);
    }
}

$tiles = !empty($image_grid['enabled'])
    ? array_values(array_filter(array_map('lfp_resolve_image_grid', $image_grid['items'])))
    : [];
$tiles_visible  = max(1, (int) $image_grid['visible_count']);
$tiles_overflow = count($tiles) > $tiles_visible;

?><!DOCTYPE html>
<html lang="<?php echo yourls_esc_attr($lang); ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="<?php echo yourls_esc_attr((string) $appearance['background_color']); ?>">
    <title><?php echo yourls_esc_html($tab_title); ?></title>
    <link rel="canonical" href="<?php echo yourls_esc_url($page_url); ?>">
    <?php if ($meta_desc !== ''): ?>
    <meta name="description" content="<?php echo yourls_esc_attr($meta_desc); ?>">
<?php if (!empty($general['noindex'])): ?>
    <meta name="robots" content="noindex">
<?php endif; ?>
    <meta property="og:description" content="<?php echo yourls_esc_attr($meta_desc); ?>">
    <?php endif; ?>
    <meta property="og:title" content="<?php echo yourls_esc_attr($meta_title); ?>">
    <meta name="twitter:title" content="<?php echo yourls_esc_attr($meta_title); ?>">
    <meta property="og:url" content="<?php echo yourls_esc_url($page_url); ?>">
    <?php if ($site_logo !== ''): ?>
    <meta property="og:image" content="<?php echo yourls_esc_url($site_logo); ?>">
    <?php endif; ?>
    <?php if ($site_favicon !== ''): ?>
    <link rel="icon" href="<?php echo yourls_esc_url($site_favicon); ?>">
    <?php endif; ?>
    <?php echo lfp_page_head_styles($appearance); ?>
</head>
<body class="<?php echo yourls_esc_attr(lfp_body_class($appearance)); ?>">
<main class="lfp-page">
    <header class="lfp-header">
        <?php if ($site_logo !== ''): ?>
            <img class="lfp-logo" src="<?php echo yourls_esc_url($site_logo); ?>" alt="">
        <?php endif; ?>
        <?php if ($general['site_title'] !== ''): ?>
            <h1 class="lfp-title"><?php echo lfp_render_inline($site_title); ?></h1>
        <?php endif; ?>
        <?php if ($site_desc !== ''): ?>
            <div class="lfp-subtitle"><?php echo lfp_render_text($site_desc); ?></div>
        <?php endif; ?>
    </header>

    <?php if (!empty($general['about_enabled'])):
        $about_image = (string) $general['about_image'];
        $about_text  = (string) $general['about_text'];
        $socials     = array_values(array_filter(array_map('lfp_resolve_social', $general['about_socials'])));
        $contacts    = [];
        foreach (['personal' => 'Personal', 'business' => 'Business'] as $scope => $heading) {
            $c = $general['about_' . $scope];
            $contacts[$scope] = [
                'heading'  => $heading,
                'contact'  => $c,
                'download' => !empty($c['enabled']) && lfp_build_vcard($c) !== null,
                'inline'   => !empty($c['show_inline']),
            ];
        }
    ?>
        <section class="lfp-about" aria-label="About">
            <?php if ($about_image !== ''): ?>
                <img class="lfp-about-photo" src="<?php echo yourls_esc_url($about_image); ?>" alt="">
            <?php endif; ?>
            <?php if ($about_text !== ''): ?>
                <div class="lfp-about-text"><?php echo lfp_render_text($about_text); ?></div>
            <?php endif; ?>

            <?php
            $inline = '';
            foreach ($contacts as $entry) {
                if (!$entry['inline']) {
                    continue;
                }
                $c    = $entry['contact'];
                $rows = '';
                $tel  = (string) preg_replace('/[^\d+]/', '', (string) $c['phone']);
                if ($c['name'] !== '')    $rows .= '<dt>' . yourls_esc_html($entry['heading']) . '</dt><dd class="lfp-contact-name">' . yourls_esc_html($c['name']) . '</dd>';
                if ($c['phone'] !== '')   $rows .= '<dt>Phone</dt><dd><a href="tel:' . yourls_esc_attr($tel) . '">' . yourls_esc_html($c['phone']) . '</a></dd>';
                if ($c['email'] !== '')   $rows .= '<dt>Email</dt><dd><a href="mailto:' . yourls_esc_attr($c['email']) . '">' . yourls_esc_html($c['email']) . '</a></dd>';
                if ($c['website'] !== '') $rows .= '<dt>Website</dt><dd><a href="' . yourls_esc_url($c['website']) . '"' . $link_attrs . '>' . yourls_esc_html($c['website']) . '</a></dd>';
                if ($c['address'] !== '') $rows .= '<dt>Address</dt><dd>' . lfp_render_text($c['address']) . '</dd>';
                if ($rows !== '') {
                    $inline .= '<dl class="lfp-contact-info">' . $rows . '</dl>';
                }
            }
            if ($inline !== '') {
                echo '<div class="lfp-contact-info-wrap">' . $inline . '</div>';
            }
            ?>

            <?php if ($contacts['personal']['download'] || $contacts['business']['download']): ?>
                <div class="lfp-contact-buttons">
                    <?php if ($contacts['personal']['download']): ?>
                        <a class="lfp-contact-btn" href="<?php echo yourls_esc_url(rtrim($page_url, '/') . '/contact.vcf?type=personal'); ?>" download>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                            <span>Save personal contact</span>
                        </a>
                    <?php endif; ?>
                    <?php if ($contacts['business']['download']): ?>
                        <a class="lfp-contact-btn" href="<?php echo yourls_esc_url(rtrim($page_url, '/') . '/contact.vcf?type=business'); ?>" download>
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="2" y="7" width="20" height="14" rx="2"/><path d="M16 21V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v16"/></svg>
                            <span>Save business contact</span>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <?php if ($socials !== []): ?>
                <ul class="lfp-socials">
                    <?php foreach ($socials as $soc): ?>
                        <li>
                            <a href="<?php echo yourls_esc_url($soc['url']); ?>" class="lfp-social-btn"
                               style="--lfp-social-color: <?php echo yourls_esc_attr($soc['color']); ?>"
                               aria-label="<?php echo yourls_esc_attr($soc['label']); ?>" title="<?php echo yourls_esc_attr($soc['label']); ?>"
                               rel="me noopener"<?php echo $new_tab ? ' target="_blank"' : ''; ?>>
                                <?php echo lfp_render_social_icon($soc['platform']); ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <?php if ($tiles !== []): ?>
        <div class="lfp-imgrid-wrap">
            <section class="lfp-imgrid" aria-label="Image gallery">
                <?php foreach ($tiles as $i => $tile): ?>
                    <a class="lfp-imgrid-tile lfp-imgrid-show-<?php echo yourls_esc_attr($tile['show_mode']); ?><?php echo $tiles_overflow && $i >= $tiles_visible ? ' is-hidden' : ''; ?>"
                       href="<?php echo yourls_esc_url($tile['url']); ?>"<?php echo $link_attrs; ?>
                       <?php if ($tile['title'] !== ''): ?>aria-label="<?php echo yourls_esc_attr(strip_tags(lfp_render_inline($tile['title']))); ?>"<?php endif; ?>>
                        <img src="<?php echo yourls_esc_url($tile['image']); ?>" alt="" loading="lazy">
                        <?php if ($tile['title'] !== '' && $tile['show_mode'] !== 'never'): ?>
                            <span class="lfp-imgrid-overlay"><?php echo lfp_render_inline($tile['title']); ?></span>
                        <?php endif; ?>
                    </a>
                <?php endforeach; ?>
            </section>
            <?php if ($tiles_overflow): ?>
                <button type="button" class="lfp-imgrid-more" data-lfp-imgrid-more>
                    Show more <span class="lfp-imgrid-more-count">(<?php echo count($tiles) - $tiles_visible; ?>)</span>
                </button>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <section class="lfp-list">
        <?php if ($list_html === ''): ?>
            <div class="lfp-empty">
                <p>No links to show yet.</p>
                <p class="lfp-empty-hint">An administrator can add links in the YOURLS admin under <em>Manage Plugins &rsaquo; Link Front Page</em>.</p>
            </div>
        <?php else: ?>
            <?php echo $list_html; ?>
        <?php endif; ?>
    </section>

    <?php
    $show_login  = !empty($general['show_login_link']) && $login_path !== '';
    $show_pby    = !empty($general['show_powered_by']);
    $footer_html = trim((string) $general['footer_custom_html']);
    if ($show_login || $show_pby || $footer_html !== ''):
        $pby_text = trim((string) $general['powered_by_text']) ?: 'YOURLS';
        $pby_url  = trim((string) $general['powered_by_url']) ?: 'https://yourls.org';
    ?>
        <footer class="lfp-footer">
            <?php if ($show_login || $show_pby): ?>
                <div class="lfp-footer-line">
                    <?php if ($show_login): ?>
                        <a href="<?php echo yourls_esc_url(rtrim(YOURLS_SITE, '/') . '/' . $login_path); ?>" rel="nofollow">Login</a>
                    <?php endif; ?>
                    <?php if ($show_login && $show_pby): ?>
                        <span aria-hidden="true">&middot;</span>
                    <?php endif; ?>
                    <?php if ($show_pby): ?>
                        <span>Powered by <a href="<?php echo yourls_esc_url($pby_url); ?>"<?php echo $link_attrs; ?>><?php echo yourls_esc_html($pby_text); ?></a></span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            <?php if ($footer_html !== ''): ?>
                <div class="lfp-footer-custom"><?php echo lfp_render_text($footer_html); ?></div>
            <?php endif; ?>
        </footer>
    <?php endif; ?>
</main>
<?php if ($tiles_overflow): ?>
<script>
    document.querySelector('[data-lfp-imgrid-more]')?.addEventListener('click', (e) => {
        const btn = e.currentTarget;
        btn.closest('.lfp-imgrid-wrap')?.querySelectorAll('.is-hidden').forEach((el) => el.classList.remove('is-hidden'));
        btn.remove();
    });
</script>
<?php endif; ?>
</body>
</html>
