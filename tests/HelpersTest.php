<?php
/**
 * Pure-function helper coverage. None of these touch the database or plugin
 * options — they are quick to run and pin the behaviour of small utilities
 * that several other tests / specs rely on.
 */

declare(strict_types=1);

class HelpersTest extends PHPUnit\Framework\TestCase
{
    #[\PHPUnit\Framework\Attributes\DataProvider('provideUnwrapCases')]
    public function test_unwrap_action_arg(mixed $input, string $expected): void
    {
        $this->assertSame($expected, lfp_unwrap_action_arg($input));
    }

    public static function provideUnwrapCases(): array
    {
        return [
            'plain string'       => ['site', 'site'],
            'integer cast'       => [42, '42'],
            'array (YOURLS hook)'=> [['site'], 'site'],
            'empty array'        => [[], ''],
            'object (rejected)'  => [new \stdClass(), ''],
            'null'               => [null, ''],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideRootRequestCases')]
    public function test_is_root_request(string $request, bool $expected): void
    {
        $this->assertSame($expected, lfp_is_root_request($request));
    }

    public static function provideRootRequestCases(): array
    {
        return [
            'empty'         => ['', true],
            'index.php'     => ['index.php', true],
            'shortlink'     => ['abc123', false],
            'admin path'    => ['admin/index.php', false],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideColorCases')]
    public function test_sanitize_color(string $input, string $expected): void
    {
        $this->assertSame($expected, lfp_sanitize_color($input));
    }

    public static function provideColorCases(): array
    {
        return [
            'hex 6 digits'         => ['#1a2b3c', '#1a2b3c'],
            'hex 3 digits'         => ['#abc', '#abc'],
            'hex 8 digits (alpha)' => ['#1a2b3c80', '#1a2b3c80'],
            'rgb()'                => ['rgb(10, 20, 30)', 'rgb(10, 20, 30)'],
            'rgba()'               => ['rgba(10,20,30,0.5)', 'rgba(10,20,30,0.5)'],
            'hsl()'                => ['hsl(180, 50%, 50%)', 'hsl(180, 50%, 50%)'],
            'named'                => ['rebeccapurple', 'rebeccapurple'],
            'whitespace trimmed'   => ['  #fff  ', '#fff'],
            'rejects script'       => ['<script>', ''],
            'rejects bare text'    => ['foo bar', ''],
            'rejects empty'        => ['', ''],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('provideSizeCases')]
    public function test_sanitize_size(string $input, string $default, string $expected): void
    {
        $this->assertSame($expected, lfp_sanitize_size($input, $default));
    }

    public static function provideSizeCases(): array
    {
        return [
            'bare integer becomes px' => ['12',     '0px',  '12px'],
            'bare decimal becomes px' => ['1.5',    '0px',  '1.5px'],
            'px passes through'       => ['16px',   '0px',  '16px'],
            'percent passes through'  => ['50%',    '0px',  '50%'],
            'em passes through'       => ['1.25em', '0px',  '1.25em'],
            'rem passes through'      => ['1rem',   '0px',  '1rem'],
            'vh passes through'       => ['100vh',  '0px',  '100vh'],
            'clamp() passes through'  => ['clamp(1rem, 2vw, 3rem)', '0px', 'clamp(1rem, 2vw, 3rem)'],
            'calc() passes through'   => ['calc(100% - 16px)',      '0px', 'calc(100% - 16px)'],
            'rejects gibberish'       => ['banana', '0px', '0px'],
            'rejects script'          => ['10px;</style><script>', '0px', '0px'],
            'empty returns default'   => ['',       '0px', '0px'],
        ];
    }

    public function test_favicon_for_url_extracts_hostname(): void
    {
        $url = lfp_favicon_for_url('https://github.com/toineenzo');
        $this->assertStringContainsString('s2/favicons',         $url);
        $this->assertStringContainsString('domain=github.com',   $url);
    }

    public function test_favicon_for_url_handles_schemeless_input(): void
    {
        $url = lfp_favicon_for_url('example.com/path');
        $this->assertStringContainsString('domain=example.com', $url);
    }

    public function test_favicon_for_url_returns_empty_for_garbage(): void
    {
        $this->assertSame('', lfp_favicon_for_url(''));
    }

    public function test_quickadd_sign_is_deterministic_and_keyword_specific(): void
    {
        // YOURLS_COOKIEKEY is set by the test bootstrap.
        $a1 = lfp_quickadd_sign('hello');
        $a2 = lfp_quickadd_sign('hello');
        $b  = lfp_quickadd_sign('world');

        $this->assertSame($a1, $a2, 'Same keyword must produce the same signature.');
        $this->assertNotSame($a1, $b, 'Different keywords must produce different signatures.');
        $this->assertSame(16, strlen($a1), 'Signature is the truncated 16-char form.');
    }

    public function test_parse_google_fonts_reads_the_metadata_list(): void
    {
        // Google prefixes the JSON with an anti-XSSI line.
        $body = ")]}'\n" . json_encode(['familyMetadataList' => [
            ['family' => 'Bricolage Grotesque', 'category' => 'Sans Serif'],
            ['family' => '', 'category' => 'Serif'],
            ['category' => 'Display'],
        ]]);
        $this->assertSame([['family' => 'Bricolage Grotesque', 'category' => 'sans-serif']], lfp_parse_google_fonts($body));
        $this->assertSame([], lfp_parse_google_fonts('<html>error</html>'));
    }

    public function test_logo_keeps_its_shape_when_not_round(): void
    {
        $a = ['logo_size' => '500px', 'logo_round' => false] + lfp_default_appearance();
        $css = lfp_page_head_styles($a);
        $this->assertStringContainsString('--lfp-logo:500px', str_replace(' ', '', $css));
        $this->assertStringContainsString('--lfp-logo-height:auto', str_replace(' ', '', $css));
        $this->assertStringContainsString('--lfp-logo-shadow:none', str_replace(' ', '', $css));

        $css = str_replace(' ', '', lfp_page_head_styles(['logo_round' => true] + lfp_default_appearance()));
        $this->assertStringContainsString('--lfp-logo-height:96px', $css);
        $this->assertStringContainsString('--lfp-logo-radius:999px', $css);
    }

    public function test_background_filter_is_none_when_neutral(): void
    {
        $neutral = ['background_blur' => '0px', 'background_brightness' => 100, 'background_saturation' => 100];
        $this->assertSame('none', lfp_background_filter($neutral));
        $this->assertSame('none', lfp_background_filter(['background_blur' => ''] + $neutral));
        $this->assertSame('blur(4px) brightness(80%)', lfp_background_filter(['background_blur' => '4px', 'background_brightness' => 80] + $neutral));
        $this->assertSame('saturate(120%)', lfp_background_filter(['background_saturation' => '120'] + $neutral));
    }

    public function test_font_css_per_source(): void
    {
        $a = lfp_default_appearance();
        $this->assertSame(['', 'sans-serif'], lfp_font_css($a, 'heading_font_', 'X', 'sans-serif'), "'same' adds nothing");

        $a['heading_font_source'] = 'google';
        $a['heading_font_google'] = 'Bricolage Grotesque';
        [$tags, $stack] = lfp_font_css($a, 'heading_font_', 'X', 'sans-serif');
        $this->assertStringContainsString('family=Bricolage+Grotesque:wght@600;700', $tags);
        $this->assertSame('"Bricolage Grotesque", sans-serif', $stack);

        $a['font_source']        = 'custom';
        $a['font_custom_url']    = 'https://example.com/f.woff2';
        $a['font_custom_format'] = 'woff2';
        [$tags, $stack] = lfp_font_css($a, 'font_', 'LFPCustom', 'serif');
        $this->assertStringContainsString('font-family:"LFPCustom"', $tags);
        $this->assertSame('"LFPCustom", serif', $stack);
    }

    public function test_sanitize_id_strips_unsafe_chars(): void
    {
        // Allowed: [a-zA-Z0-9_-]. Anything else is stripped — character-level
        // filter, not an HTML sanitiser, so any leftover letters from inline
        // tags survive.
        $this->assertSame('safe_id-123', lfp_sanitize_id('safe_id-123'));
        $this->assertSame('foobar',      lfp_sanitize_id('foo bar!@#'));
        $this->assertSame('',            lfp_sanitize_id('!!!'));
    }

    public function test_move_upload_urls_copies_files_out_of_plugin_folders(): void
    {
        $old = YOURLS_USERDIR . '/plugins/lfp-old-copy/uploads';
        @mkdir($old . '/fonts', 0777, true);
        file_put_contents($old . '/photo.png', 'png');
        file_put_contents($old . '/fonts/f.woff2', 'font');
        $base = rtrim(YOURLS_SITE, '/') . '/user/plugins/lfp-old-copy/uploads/';
        $other = 'https://elsewhere.example/user/plugins/lfp-old-copy/uploads/photo.png';

        $moved = lfp_move_upload_urls([
            'photo' => $base . 'photo.png',
            'css'   => 'src:url("' . $base . 'fonts/f.woff2")',
            'gone'  => $base . 'missing.png',
            'other' => $other,
            'up'    => rtrim(YOURLS_SITE, '/') . '/user/plugins/../uploads/photo.png',
            'n'     => 3,
        ]);

        $this->assertSame(lfp_uploads_url() . 'photo.png', $moved['photo']);
        $this->assertSame('src:url("' . lfp_uploads_url() . 'fonts/f.woff2")', $moved['css']);
        $this->assertFileExists(lfp_uploads_dir() . '/photo.png');
        $this->assertFileExists(lfp_uploads_dir() . '/fonts/f.woff2');
        $this->assertSame($base . 'missing.png', $moved['gone']);
        $this->assertSame($other, $moved['other']);
        $this->assertStringContainsString('/plugins/../uploads/', $moved['up']);
        $this->assertSame(3, $moved['n']);
        $this->assertStringContainsString('/user/lfp-uploads/', lfp_uploads_url());

        foreach ([$old . '/fonts/f.woff2', $old . '/photo.png', lfp_uploads_dir() . '/fonts/f.woff2', lfp_uploads_dir() . '/photo.png'] as $f) {
            @unlink($f);
        }
    }
}
