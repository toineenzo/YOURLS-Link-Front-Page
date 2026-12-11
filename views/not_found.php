<?php
/**
 * Themed 404 page, rendered by lfp_handle_loader_failed() in "page" mode.
 * Uses the main page's design so it feels like part of the same site.
 *
 * @var array  $global      lfp_get_global()
 * @var array  $appearance  The main page's appearance settings
 * @var string $request     The keyword the visitor tried
 */

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH')) {
    die();
}

$nf_title  = trim((string) $global['not_found_title']) ?: 'Link not found';
$nf_msg    = trim((string) $global['not_found_message']) ?: 'The short link you tried to visit does not exist or has been removed.';
$btn_url   = lfp_resolve_not_found_target($global);
$btn_label = trim((string) $global['not_found_button_label']) ?: ($btn_url !== '' ? 'Continue' : 'Back to homepage');
$btn_url   = $btn_url !== '' ? $btn_url : YOURLS_SITE;

?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="<?php echo yourls_esc_attr((string) $appearance['background_color']); ?>">
    <meta name="robots" content="noindex">
    <title>404 &mdash; <?php echo yourls_esc_html(trim(strip_tags(lfp_render_inline($nf_title)))); ?></title>
    <?php echo lfp_page_head_styles($appearance); ?>
</head>
<body class="<?php echo yourls_esc_attr(lfp_body_class($appearance)); ?>">
<main class="lfp-page lfp-404-page">
    <section class="lfp-404">
        <div class="lfp-404-code" aria-hidden="true">404</div>
        <h1 class="lfp-404-title"><?php echo lfp_render_inline($nf_title); ?></h1>
        <div class="lfp-404-message"><?php echo lfp_render_text($nf_msg); ?></div>
        <?php if ($request !== ''): ?>
            <p class="lfp-404-keyword"><code>/<?php echo yourls_esc_html($request); ?></code></p>
        <?php endif; ?>
        <a class="lfp-404-btn" href="<?php echo yourls_esc_url($btn_url); ?>">
            <?php echo lfp_render_inline($btn_label); ?>
            <span aria-hidden="true">&rarr;</span>
        </a>
    </section>
</main>
</body>
</html>
