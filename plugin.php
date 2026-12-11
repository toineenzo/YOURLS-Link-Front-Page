<?php
/*
Plugin Name: Link Front Page
Plugin URI: https://github.com/toineenzo/YOURLS-Link-Front-Page
Description: Turn your YOURLS homepage into a Linktree-style link page, and add extra link pages on their own path. Group links, lay them out in columns, reorder by drag and drop, and style every page from the admin.
Version: 3.0.1
Author: Toine Rademacher (toineenzo)
Author URI: https://toine.click
*/

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH')) {
    die();
}

const LFP_VERSION         = '3.0.1';
const LFP_DIR             = __DIR__;
const LFP_MAIN_PAGE       = 'main';
const LFP_OPT_GLOBAL      = 'lfp_global';
const LFP_OPT_PAGES       = 'lfp_pages';
const LFP_OPT_PAGE_PREFIX = 'lfp_page_';
const LFP_OPT_FLASH       = 'lfp_flash';
const LFP_NONCE_ACTION    = 'lfp_save_settings';

/** URL of a file inside this plugin, whatever its folder is called. */
function lfp_plugin_url(string $path = ''): string
{
    return YOURLS_SITE . '/user/plugins/' . basename(__DIR__) . '/' . ltrim($path, '/');
}

/** URL of a bundled asset; the file time in the query busts long browser/CDN caches after an update. */
function lfp_asset_url(string $path): string
{
    return lfp_plugin_url($path) . '?v=' . LFP_VERSION . '-' . (int) @filemtime(LFP_DIR . '/' . $path);
}

require_once LFP_DIR . '/includes/settings.php';
require_once LFP_DIR . '/includes/sanitize.php';
require_once LFP_DIR . '/includes/render.php';
require_once LFP_DIR . '/includes/routing.php';
require_once LFP_DIR . '/includes/admin.php';

// Before routing, so the first page view after an update already uses the moved uploads.
yourls_add_action('plugins_loaded', 'lfp_maybe_move_uploads', 5);

// Public routing (see includes/routing.php for why there are three hooks).
yourls_add_action('plugins_loaded',    'lfp_handle_routing');
yourls_add_action('pre_load_template', 'lfp_handle_pre_load_template');
yourls_add_action('loader_failed',     'lfp_handle_loader_failed');

// Page paths and the login path can't become shortlink keywords.
yourls_add_filter('keyword_is_reserved', 'lfp_filter_keyword_is_reserved', 10, 2);

// Admin.
yourls_register_plugin_page('lfp', 'Link Front Page', 'lfp_admin_page_callback');
yourls_add_filter('table_add_row_action_array', 'lfp_table_row_action', 10, 2);
yourls_add_action('plugins_loaded',             'lfp_handle_admin_quickadd');
yourls_add_action('html_head',                  'lfp_admin_quickadd_styles');
