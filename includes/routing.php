<?php
/**
 * Public routing: "/" (main page), "/<path>" (sub pages), "<page>/contact.vcf",
 * the login path and the 404 behaviour.
 *
 * We hook in three places so the plugin works regardless of which entry
 * point YOURLS uses (root index.php served directly by the web server,
 * yourls-loader.php via .htaccess rewrite, or third-party front-ends that
 * also bootstrap YOURLS):
 *
 *   - plugins_loaded    fires from includes/load-yourls.php on every entry
 *                       point. Catches direct index.php hits.
 *   - pre_load_template fires inside yourls-loader.php right after the
 *                       request is resolved, before keyword matching.
 *   - loader_failed     final fallback before YOURLS does its 302 to
 *                       YOURLS_SITE, which would otherwise loop on "/".
 */

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH')) {
    die();
}

function lfp_handle_routing(): void
{
    if (yourls_is_admin() || basename((string) ($_SERVER['SCRIPT_NAME'] ?? '')) === 'yourls-api.php') {
        return;
    }
    $global = lfp_get_global();
    if (empty($global['enabled'])) {
        return;
    }

    $request = lfp_resolve_request();

    $login_path = trim((string) $global['login_path'], '/');
    if ($login_path !== '' && $request === $login_path) {
        yourls_redirect(yourls_admin_url(), 302);
        exit;
    }

    if (str_contains((string) ($_SERVER['SCRIPT_NAME'] ?? ''), '/admin/')) {
        return;
    }
    lfp_serve_request($request);
}

/**
 * Fires from yourls-loader.php after the request is resolved. YOURLS wraps
 * the single string argument in an array, hence lfp_unwrap_action_arg().
 */
function lfp_handle_pre_load_template(mixed $request = ''): void
{
    if (empty(lfp_get_global()['enabled'])) {
        return;
    }
    lfp_serve_request(trim((string) strtok(lfp_unwrap_action_arg($request), '?'), '/'));
}

/**
 * Final safety net from yourls-loader.php when the request matched no
 * shortlink: serve a link page if it is one, otherwise apply the 404 mode.
 */
function lfp_handle_loader_failed(mixed $request = ''): void
{
    $global = lfp_get_global();
    if (empty($global['enabled'])) {
        return;
    }
    $resolved = trim((string) strtok(lfp_unwrap_action_arg($request), '?'), '/');
    lfp_serve_request($resolved);

    switch ((string) $global['not_found_mode']) {
        case 'root':
            yourls_redirect(YOURLS_SITE, 302);
            exit;
        case 'redirect':
            $url = lfp_resolve_not_found_target($global);
            if ($url !== '') {
                yourls_redirect($url, 302);
                exit;
            }
            return; // no valid target: fall through to YOURLS' default
        case 'page':
            lfp_render_not_found_page($global, $resolved);
            exit;
    }
}

/**
 * Render the link page or vCard the request points at, then exit. Returns
 * (without output) when the request is not one of ours.
 */
function lfp_serve_request(string $request): void
{
    $match = lfp_match_request($request);
    if ($match === null) {
        return;
    }
    [$page, $vcard] = $match;
    $wrong = false;
    if (!lfp_page_unlocked($page, $wrong)) {
        lfp_render_password_page($page, $wrong);
        exit;
    }
    if ($vcard) {
        lfp_serve_vcard(lfp_get_page_data($page['id'])['general']);
    } else {
        lfp_render_frontend($page);
    }
    exit;
}

/**
 * Map a request path to [page, is_vcard]:
 *   ""  / "index.php"           → main page
 *   "contact.vcf"               → main page vCard
 *   "<path>"                    → sub page
 *   "<path>/contact.vcf"        → sub page vCard
 *
 * @return array{0: array, 1: bool}|null
 */
function lfp_match_request(string $request): ?array
{
    $vcard = false;
    if ($request === 'contact.vcf' || str_ends_with($request, '/contact.vcf')) {
        $vcard   = true;
        $request = substr($request, 0, -strlen('contact.vcf'));
        $request = rtrim($request, '/');
    }
    if (lfp_is_root_request($request)) {
        return [lfp_get_pages()[0], $vcard];
    }
    if (str_contains($request, '/')) {
        return null;
    }
    $page = lfp_find_page_by_path(strtolower($request));
    return $page !== null ? [$page, $vcard] : null;
}

function lfp_is_root_request(string $request): bool
{
    return $request === '' || $request === 'index.php';
}

/**
 * yourls_do_action() passes a single argument wrapped in a one-element
 * array; peel it back off. Returns '' for anything that is not a scalar.
 */
function lfp_unwrap_action_arg(mixed $arg): string
{
    if (is_array($arg)) {
        $arg = $arg[0] ?? '';
    }
    return is_scalar($arg) ? (string) $arg : '';
}

/**
 * Request path relative to YOURLS_SITE, without query string or slashes at
 * either end. Falls back to REQUEST_URI when yourls_get_request() is empty.
 */
function lfp_resolve_request(): string
{
    $request = function_exists('yourls_get_request') ? (string) yourls_get_request() : '';
    if ($request === '') {
        $uri  = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $base = (string) (parse_url(YOURLS_SITE, PHP_URL_PATH) ?: '');
        if ($base !== '' && str_starts_with($uri, $base)) {
            $uri = substr($uri, strlen($base));
        }
        $request = $uri;
    }
    return trim((string) strtok($request, '?'), '/');
}

function lfp_render_frontend(array $page): void
{
    $data = lfp_get_page_data($page['id']);
    if (!headers_sent()) {
        header('Content-Type: text/html; charset=utf-8');
        header('X-LFP-Rendered: ' . ($page['path'] === '' ? '1' : $page['path']));
        if ($data['general']['password_hash'] !== '') {
            lfp_send_private_headers();
        } elseif (!empty($data['general']['noindex'])) {
            header('X-Robots-Tag: noindex');
        }
    }
    require LFP_DIR . '/views/frontend.php';
}

/* ---------------------------------------------------------------------------
 * Password-protected pages
 * ------------------------------------------------------------------------ */

function lfp_page_cookie_name(array $page): string
{
    return 'lfp_access_' . $page['id'];
}

/** Cookie value for an unlocked page; changes when the password changes. */
function lfp_page_access_token(array $page, string $hash): string
{
    return hash_hmac('sha256', $page['id'] . '|' . $hash, (string) YOURLS_COOKIEKEY);
}

/**
 * True when the page is public or this visitor unlocked it. Handles the
 * unlock form: a right password sets a 30-day cookie and redirects (PRG),
 * a wrong one sets $wrong.
 */
function lfp_page_unlocked(array $page, bool &$wrong = false): bool
{
    $hash = (string) lfp_get_page_data($page['id'])['general']['password_hash'];
    if ($hash === '') {
        return true;
    }
    $token = lfp_page_access_token($page, $hash);
    if (hash_equals($token, (string) ($_COOKIE[lfp_page_cookie_name($page)] ?? ''))) {
        return true;
    }
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['lfp_page_password'])) {
        if (password_verify((string) $_POST['lfp_page_password'], $hash)) {
            setcookie(lfp_page_cookie_name($page), $token, [
                'expires'  => time() + 30 * 86400,
                'path'     => '/',
                'secure'   => yourls_is_ssl(),
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            header('Location: ' . lfp_page_url($page), true, 303);
            exit;
        }
        $wrong = true;
        usleep(500_000); // slows down guessing
    }
    return false;
}

/** Keep protected content out of shared caches and search engines. */
function lfp_send_private_headers(): void
{
    header('Cache-Control: private, no-store');
    header('X-Robots-Tag: noindex');
}

function lfp_render_password_page(array $page, bool $wrong): void
{
    $data       = lfp_get_page_data($page['id']);
    $general    = $data['general'];
    $appearance = $data['appearance'];
    if (!headers_sent()) {
        header($wrong ? 'HTTP/1.1 401 Unauthorized' : 'HTTP/1.1 200 OK');
        header('Content-Type: text/html; charset=utf-8');
        header('X-LFP-Rendered: locked');
        lfp_send_private_headers();
    }
    require LFP_DIR . '/views/password.php';
}

function lfp_serve_vcard(array $general): void
{
    $type    = ($_GET['type'] ?? 'personal') === 'business' ? 'business' : 'personal';
    $contact = is_array($general['about_' . $type] ?? null) ? $general['about_' . $type] : [];
    $vcard   = !empty($contact['enabled'])
        ? lfp_build_vcard($contact, $type === 'business' ? trim((string) ($contact['name'] ?? '')) : null)
        : null;

    if ($vcard === null) {
        if (!headers_sent()) {
            header('HTTP/1.1 404 Not Found');
        }
        echo 'Contact not configured.';
        return;
    }

    $name     = (string) ($contact['name'] ?? '');
    $filename = ($name !== '' ? preg_replace('/[^a-zA-Z0-9._-]/', '_', $name) : 'contact') . '.vcf';
    if (!headers_sent()) {
        header('Content-Type: text/vcard; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($vcard));
    }
    echo $vcard;
}

function lfp_resolve_not_found_target(array $global): string
{
    if (($global['not_found_target_type'] ?? 'url') === 'keyword') {
        $kw = (string) ($global['not_found_target_keyword'] ?? '');
        return $kw !== '' && yourls_keyword_is_taken($kw) ? (string) yourls_link($kw) : '';
    }
    return trim((string) ($global['not_found_target_url'] ?? ''));
}

function lfp_render_not_found_page(array $global, string $request): void
{
    if (!headers_sent()) {
        header('HTTP/1.1 404 Not Found');
        header('Content-Type: text/html; charset=utf-8');
        header('X-LFP-Rendered: 404');
    }
    $appearance = lfp_get_page_data(LFP_MAIN_PAGE)['appearance'];
    require LFP_DIR . '/views/not_found.php';
}
