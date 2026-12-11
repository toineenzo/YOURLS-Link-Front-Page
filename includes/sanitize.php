<?php
/**
 * Input sanitizers and upload handling. Everything posted by the settings
 * form passes through here before it is stored.
 */

declare(strict_types=1);

if (!defined('YOURLS_ABSPATH')) {
    die();
}

const LFP_MAX_UPLOAD = 5 * 1024 * 1024;

function lfp_sanitize_color(string $color): string
{
    $color = trim($color);
    if ($color === '') {
        return '';
    }
    if (preg_match('/^#[0-9a-fA-F]{3,8}$/', $color) === 1) {
        return $color;
    }
    if (preg_match('/^(rgb|rgba|hsl|hsla)\([^)]+\)$/i', $color) === 1) {
        return $color;
    }
    if (preg_match('/^[a-zA-Z]+$/', $color) === 1) {
        return $color;
    }
    return '';
}

function lfp_sanitize_id(string $id): string
{
    $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $id);
    return is_string($clean) ? $clean : '';
}

function lfp_sanitize_keyword(string $keyword): string
{
    $clean = preg_replace('/[^a-zA-Z0-9_-]/', '', $keyword);
    return is_string($clean) ? $clean : '';
}

/**
 * Validate a CSS length value: accepts plain numbers (interpreted as px),
 * px / % / em / rem / vh / vw / vmin / vmax / ch / ex, and the calc() /
 * clamp() / min() / max() functional forms. Falls back to $default on
 * anything else so we never inject hostile CSS.
 */
function lfp_sanitize_size(string $value, string $default = ''): string
{
    $value = trim($value);
    if ($value === '') {
        return $default;
    }
    if (preg_match('/^-?\d+(\.\d+)?$/', $value) === 1) {
        return $value . 'px';
    }
    if (preg_match('/^-?\d+(\.\d+)?(px|%|em|rem|vh|vw|vmin|vmax|ch|ex|pt|pc|cm|mm|in)$/i', $value) === 1) {
        return $value;
    }
    if (preg_match('/^(clamp|calc|min|max)\([^;{}<>]+\)$/i', $value) === 1) {
        return $value;
    }
    return $default;
}

function lfp_clamp_int(mixed $value, int $min, int $max, int $default): int
{
    if (!is_numeric($value)) {
        return $default;
    }
    return max($min, min($max, (int) $value));
}

function lfp_pick(mixed $value, array $allowed, string $default): string
{
    $value = is_scalar($value) ? (string) $value : '';
    return in_array($value, $allowed, true) ? $value : $default;
}

/** Plain text that ends up inside a <style> block (font stacks). */
function lfp_sanitize_css_text(string $value): string
{
    return trim(str_replace(['<', '>', '{', '}', ';'], '', $value));
}

function lfp_new_id(string $prefix): string
{
    try {
        return $prefix . '_' . bin2hex(random_bytes(4));
    } catch (\Throwable) {
        return $prefix . '_' . substr(md5(uniqid('', true)), 0, 8);
    }
}

/**
 * Pull a Personal/Business contact block out of $_POST. Field names are
 * "about_<scope>_<field>", e.g. about_personal_phone.
 */
function lfp_sanitize_contact(string $scope): array
{
    $prefix = 'about_' . $scope . '_';
    return [
        'enabled'     => isset($_POST[$prefix . 'enabled']),
        'show_inline' => isset($_POST[$prefix . 'show_inline']),
        'name'        => trim((string) ($_POST[$prefix . 'name']    ?? '')),
        'phone'       => trim((string) ($_POST[$prefix . 'phone']   ?? '')),
        'email'       => trim((string) ($_POST[$prefix . 'email']   ?? '')),
        'website'     => trim((string) ($_POST[$prefix . 'website'] ?? '')),
        'address'     => trim((string) ($_POST[$prefix . 'address'] ?? '')),
    ];
}

/** Image field value: URL as-is, data: URLs from the admin become real files. */
function lfp_sanitize_image(mixed $value): string
{
    $value = trim(is_scalar($value) ? (string) $value : '');
    if (str_starts_with($value, 'data:')) {
        return lfp_save_data_url_image($value) ?? '';
    }
    return $value;
}

/**
 * Sanitize the link tree posted as JSON. Groups ("category" items) may hold
 * links but not other groups.
 *
 * @param array<string, true> $seen Ids already used, so duplicates get a fresh id.
 */
function lfp_sanitize_items(array $items, bool $top_level = true, array &$seen = []): array
{
    $result = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $type = ($item['type'] ?? '') === 'category' ? 'category' : 'link';
        if ($type === 'category' && !$top_level) {
            continue;
        }
        $id = lfp_sanitize_id((string) ($item['id'] ?? ''));
        if ($id === '' || isset($seen[$id])) {
            $id = lfp_new_id($type === 'category' ? 'cat' : 'link');
        }

        $base = [
            'id'          => $id,
            'type'        => $type,
            'title'       => trim((string) ($item['title'] ?? '')),
            'description' => trim((string) ($item['description'] ?? '')),
            'image'       => lfp_sanitize_image($item['image'] ?? ''),
            'hidden'      => !empty($item['hidden']),
        ];

        if ($type === 'link') {
            // Items stored before the URL source existed have no `source`.
            $base['source'] = ($item['source'] ?? 'keyword') === 'url' ? 'url' : 'keyword';
            if ($base['source'] === 'url') {
                $base['url']     = trim((string) ($item['url'] ?? ''));
                $base['keyword'] = '';
                if ($base['url'] === '') {
                    continue; // a custom-URL link without a URL is meaningless
                }
            } else {
                $base['keyword'] = lfp_sanitize_keyword((string) ($item['keyword'] ?? ''));
                $base['url']     = '';
                if ($base['keyword'] === '') {
                    continue;
                }
            }
        } else {
            $columns = is_array($item['columns'] ?? null) ? $item['columns'] : [];
            $base += [
                'image_layout' => lfp_pick($item['image_layout'] ?? 'banner', ['banner', 'inline'], 'banner'),
                'image_fit'    => lfp_pick($item['image_fit'] ?? 'cover', ['cover', 'contain'], 'cover'),
                'image_size'   => lfp_sanitize_size((string) ($item['image_size'] ?? ''), ''),
                'columns'      => [
                    'mobile'  => lfp_clamp_int($columns['mobile']  ?? 1, 1, 4, 1),
                    'tablet'  => lfp_clamp_int($columns['tablet']  ?? 1, 1, 4, 1),
                    'desktop' => lfp_clamp_int($columns['desktop'] ?? 1, 1, 4, 1),
                ],
                'wide'         => !empty($item['wide']),
            ];
            $seen[$id] = true;
            $base['children'] = lfp_sanitize_items(is_array($item['children'] ?? null) ? $item['children'] : [], false, $seen);
        }

        $seen[$id] = true;
        $result[] = $base;
    }
    return $result;
}

function lfp_sanitize_socials(array $socials): array
{
    $platforms = lfp_get_social_platforms();
    $result = [];
    foreach ($socials as $entry) {
        if (!is_array($entry)) {
            continue;
        }
        $id = lfp_sanitize_id((string) ($entry['id'] ?? ''));
        $platform = (string) ($entry['platform'] ?? '');
        if ($id === '' || !isset($platforms[$platform])) {
            continue;
        }
        $source = ($entry['source'] ?? 'url') === 'keyword' ? 'keyword' : 'url';
        $clean = [
            'id'       => $id,
            'platform' => $platform,
            'source'   => $source,
            'url'      => $source === 'url' ? trim((string) ($entry['url'] ?? '')) : '',
            'keyword'  => $source === 'keyword' ? lfp_sanitize_keyword((string) ($entry['keyword'] ?? '')) : '',
            'label'    => trim((string) ($entry['label'] ?? '')),
        ];
        if ($clean['url'] === '' && $clean['keyword'] === '') {
            continue;
        }
        $result[] = $clean;
    }
    return $result;
}

function lfp_sanitize_image_grid(array $items): array
{
    $result = [];
    foreach ($items as $item) {
        if (!is_array($item)) {
            continue;
        }
        $id = lfp_sanitize_id((string) ($item['id'] ?? ''));
        if ($id === '') {
            continue;
        }
        $image = lfp_sanitize_image($item['image'] ?? '');
        if ($image === '') {
            continue; // grid tiles always need an image
        }
        $source = ($item['source'] ?? 'url') === 'keyword' ? 'keyword' : 'url';
        // Tiles without a destination are kept (bulk uploads are filled in
        // later); lfp_resolve_image_grid() hides them on the public page.
        $result[] = [
            'id'        => $id,
            'source'    => $source,
            'url'       => $source === 'url' ? trim((string) ($item['url'] ?? '')) : '',
            'keyword'   => $source === 'keyword' ? lfp_sanitize_keyword((string) ($item['keyword'] ?? '')) : '',
            'image'     => $image,
            'title'     => trim((string) ($item['title'] ?? '')),
            'show_mode' => lfp_pick($item['show_mode'] ?? 'always', ['always', 'hover', 'never'], 'always'),
        ];
    }
    return $result;
}

/* ---------------------------------------------------------------------------
 * Uploads
 * ------------------------------------------------------------------------ */

/**
 * [dir, url] of the upload folder: user/lfp-uploads/, outside the plugin, so
 * replacing the plugin folder (manually or with a plugin manager) keeps the
 * uploads. Falls back to the plugin's own uploads/ when user/ is not writable.
 */
function lfp_uploads_location(): array
{
    static $location = null;
    if ($location !== null) {
        return $location;
    }
    $dir = YOURLS_USERDIR . '/lfp-uploads';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $location = is_dir($dir) && is_writable($dir)
        ? [$dir, YOURLS_USERURL . '/lfp-uploads/']
        : [LFP_DIR . '/uploads', lfp_plugin_url('uploads/')];
    if (!is_dir($location[0])) {
        @mkdir($location[0], 0755, true);
    }
    if (!is_file($location[0] . '/index.html')) {
        @file_put_contents($location[0] . '/index.html', '');
    }
    return $location;
}

function lfp_uploads_dir(): string
{
    return lfp_uploads_location()[0];
}

function lfp_uploads_url(): string
{
    return lfp_uploads_location()[1];
}

/**
 * One-time move (3.0.1) of uploads that still live inside a plugin folder,
 * this one or an older copy under another folder name, to the upload folder,
 * and rewrite the stored URLs. Runs before routing on every request until it
 * has had a writable folder to move to.
 */
function lfp_maybe_move_uploads(): void
{
    if (yourls_get_option('lfp_uploads_moved') || lfp_uploads_dir() === LFP_DIR . '/uploads') {
        return;
    }
    $names = [LFP_OPT_GLOBAL];
    foreach (lfp_get_pages() as $page) {
        $names[] = LFP_OPT_PAGE_PREFIX . $page['id'];
    }
    foreach ($names as $name) {
        $value = yourls_get_option($name, null);
        if ($value === null) {
            continue;
        }
        $moved = lfp_move_upload_urls($value);
        if ($moved !== $value) {
            yourls_update_option($name, $moved);
        }
    }
    yourls_update_option('lfp_uploads_moved', 1);
}

/**
 * Copy every file referenced as <site>/user/plugins/<folder>/uploads/<file>
 * to the upload folder and point the URL there. Walks arrays; a file that is
 * missing or can't be copied keeps its old URL.
 */
function lfp_move_upload_urls(mixed $value): mixed
{
    if (is_array($value)) {
        foreach ($value as $key => $item) {
            $value[$key] = lfp_move_upload_urls($item);
        }
        return $value;
    }
    if (!is_string($value) || !str_contains($value, '/uploads/')) {
        return $value;
    }
    // Scheme-agnostic: the URLs may have been saved before a switch to https.
    $plugins = preg_replace('#^https?:#', '', rtrim(YOURLS_SITE, '/')) . '/user/plugins/';
    $pattern = '#https?:' . preg_quote($plugins, '#') . '([A-Za-z0-9._-]+)/uploads/((?:fonts/)?[A-Za-z0-9][A-Za-z0-9._-]*)#';
    return preg_replace_callback($pattern, static function (array $m): string {
        [, $folder, $file] = $m;
        $src = YOURLS_USERDIR . '/plugins/' . $folder . '/uploads/' . $file;
        if ($folder === '.' || $folder === '..' || !is_file($src)) {
            return $m[0];
        }
        $dest = lfp_uploads_dir() . '/' . $file;
        if (!is_file($dest)) {
            @mkdir(dirname($dest), 0755, true);
            if (!@copy($src, $dest)) {
                return $m[0];
            }
        }
        return lfp_uploads_url() . $file;
    }, $value);
}

function lfp_image_extensions(): array
{
    return [
        'image/jpeg'    => 'jpg',
        'image/pjpeg'   => 'jpg',
        'image/png'     => 'png',
        'image/gif'     => 'gif',
        'image/webp'    => 'webp',
        'image/svg+xml' => 'svg',
        'image/x-icon'  => 'ico',
        'image/vnd.microsoft.icon' => 'ico',
    ];
}

function lfp_unique_filename(string $ext): string
{
    try {
        return bin2hex(random_bytes(8)) . '.' . $ext;
    } catch (\Throwable) {
        return uniqid('lfp_', true) . '.' . $ext;
    }
}

/**
 * Decode a data: URL produced by FileReader.readAsDataURL and persist it as
 * a real file under uploads/. Returns the public URL or null on failure.
 */
function lfp_save_data_url_image(string $data_url): ?string
{
    if (preg_match('#^data:(image/[a-z0-9.+-]+);base64,(.+)$#i', $data_url, $m) !== 1) {
        return null;
    }
    $ext = lfp_image_extensions()[strtolower($m[1])] ?? null;
    $bin = base64_decode($m[2], true);
    if ($ext === null || $bin === false || $bin === '' || strlen($bin) > LFP_MAX_UPLOAD) {
        return null;
    }
    $filename = lfp_unique_filename($ext);
    if (file_put_contents(lfp_uploads_dir() . '/' . $filename, $bin) === false) {
        return null;
    }
    @chmod(lfp_uploads_dir() . '/' . $filename, 0644);
    return lfp_uploads_url() . $filename;
}

/**
 * Move uploaded image files (logo, favicon, about photo, background) into
 * uploads/. Returns [input name => public URL].
 */
function lfp_process_uploaded_files(): array
{
    $result = [];
    $allowed = lfp_image_extensions();

    foreach ($_FILES as $key => $file) {
        if (!is_array($file) || $key === 'font_custom_file' || !is_string($file['tmp_name'] ?? null)) {
            continue;
        }
        if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            continue;
        }
        $size = (int) ($file['size'] ?? 0);
        $tmp  = $file['tmp_name'];
        if ($size <= 0 || $size > LFP_MAX_UPLOAD || !is_uploaded_file($tmp)) {
            continue;
        }

        $mime = function_exists('mime_content_type') ? (string) @mime_content_type($tmp) : '';
        if ($mime === '') {
            $mime = (string) ($file['type'] ?? '');
        }
        if (!isset($allowed[$mime])) {
            continue;
        }

        $filename = lfp_unique_filename($allowed[$mime]);
        $dest = lfp_uploads_dir() . '/' . $filename;
        if (move_uploaded_file($tmp, $dest)) {
            @chmod($dest, 0644);
            $result[(string) $key] = lfp_uploads_url() . $filename;
        }
    }
    return $result;
}

/**
 * Process a custom font upload (input name="font_custom_file"). Accepts
 * woff2 / woff / ttf / otf, stores under uploads/fonts/, returns
 * ['url' => ..., 'format' => ...] or null when no upload happened.
 */
function lfp_process_uploaded_font(string $field = 'font_custom_file'): ?array
{
    $file = $_FILES[$field] ?? null;
    if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    $size = (int) ($file['size'] ?? 0);
    $tmp  = (string) ($file['tmp_name'] ?? '');
    if ($size <= 0 || $size > LFP_MAX_UPLOAD || !is_uploaded_file($tmp)) {
        return null;
    }

    $ext   = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    $valid = ['woff2' => 'woff2', 'woff' => 'woff', 'ttf' => 'truetype', 'otf' => 'opentype'];
    if (!isset($valid[$ext])) {
        return null;
    }

    $fonts_dir = lfp_uploads_dir() . '/fonts';
    if (!is_dir($fonts_dir)) {
        @mkdir($fonts_dir, 0755, true);
        @file_put_contents($fonts_dir . '/index.html', '');
    }
    $filename = lfp_unique_filename($ext);
    if (!move_uploaded_file($tmp, $fonts_dir . '/' . $filename)) {
        return null;
    }
    @chmod($fonts_dir . '/' . $filename, 0644);

    return ['url' => lfp_uploads_url() . 'fonts/' . $filename, 'format' => $valid[$ext]];
}
