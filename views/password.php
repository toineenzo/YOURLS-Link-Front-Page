<?php
/**
 * Unlock form for a password-protected link page.
 *
 * @var array $page        The page index entry
 * @var array $general     The page's general settings
 * @var array $appearance  The page's appearance settings
 * @var bool  $wrong       True after a wrong password
 */

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH')) {
    die();
}

$lock_title = trim((string) $general['tab_title']) ?: (trim(strip_tags(lfp_render_inline((string) $general['site_title']))) ?: (string) parse_url(YOURLS_SITE, PHP_URL_HOST));
$favicon    = trim((string) $general['site_favicon']) ?: (string) $general['site_logo'];

?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="<?php echo yourls_esc_attr((string) $appearance['background_color']); ?>">
    <meta name="robots" content="noindex">
    <title><?php echo yourls_esc_html($lock_title); ?></title>
    <?php if ($favicon !== ''): ?>
    <link rel="icon" href="<?php echo yourls_esc_url($favicon); ?>">
    <?php endif; ?>
    <?php echo lfp_page_head_styles($appearance); ?>
</head>
<body class="<?php echo yourls_esc_attr(lfp_body_class($appearance)); ?>">
<main class="lfp-page lfp-404-page lfp-lock-page">
    <form class="lfp-404 lfp-lock" method="post" action="<?php echo yourls_esc_url(lfp_page_url($page)); ?>">
        <h1 class="lfp-404-title"><?php echo yourls_esc_html($lock_title); ?></h1>
        <p class="lfp-404-message">This page is protected. Enter the password to continue.</p>
        <label class="lfp-lock-label" for="lfp-lock-password">Password</label>
        <input class="lfp-lock-input" type="password" id="lfp-lock-password" name="lfp_page_password" autocomplete="current-password" required autofocus<?php echo $wrong ? ' aria-invalid="true" aria-describedby="lfp-lock-error"' : ''; ?>>
        <?php if ($wrong): ?>
            <p class="lfp-lock-error" id="lfp-lock-error" role="alert">That password is not correct.</p>
        <?php endif; ?>
        <button type="submit" class="lfp-404-btn">Open page <span aria-hidden="true">&rarr;</span></button>
    </form>
</main>
</body>
</html>
