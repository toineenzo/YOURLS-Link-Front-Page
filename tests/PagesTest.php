<?php
/**
 * Multiple link pages: storage, v2 migration, path validation, request
 * matching and the keyword_is_reserved filter. Uses the YOURLS test
 * database through the options API.
 */

declare(strict_types=1);

class PagesTest extends PHPUnit\Framework\TestCase
{
    private const OPTIONS = [
        'lfp_global', 'lfp_pages', 'lfp_page_main', 'lfp_flash',
        'lfp_general', 'lfp_appearance', 'lfp_items', 'lfp_image_grid', 'lfp_instagram',
    ];

    protected function setUp(): void
    {
        foreach (self::OPTIONS as $option) {
            yourls_delete_option($option);
        }
        foreach ((array) yourls_get_option('lfp_test_pages', []) as $id) {
            yourls_delete_option('lfp_page_' . $id);
        }
    }

    private function addPage(string $id, string $path): void
    {
        $pages   = lfp_get_pages();
        $pages[] = ['id' => $id, 'path' => $path, 'label' => ucfirst($path)];
        lfp_save_pages($pages);
        lfp_save_page_data($id, lfp_default_page_data());
        yourls_update_option('lfp_test_pages', array_merge((array) yourls_get_option('lfp_test_pages', []), [$id]));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('providePaths')]
    public function test_sanitize_path(string $input, string $expected): void
    {
        $this->assertSame($expected, lfp_sanitize_path($input));
    }

    public static function providePaths(): array
    {
        return [
            'plain'             => ['links', 'links'],
            'upper case'        => ['Links', 'links'],
            'slashes trimmed'   => ['/links/', 'links'],
            'inner slash gone'  => ['a/b', 'ab'],
            'dash + underscore' => ['my-page_2', 'my-page_2'],
            'unsafe chars'      => ['<b>x</b>', 'bxb'],
            'empty'             => ['', ''],
        ];
    }

    public function test_main_page_always_exists_and_comes_first(): void
    {
        lfp_save_pages([['id' => 'page_x', 'path' => 'x', 'label' => 'X']]);
        $pages = lfp_get_pages();
        $this->assertSame(LFP_MAIN_PAGE, $pages[0]['id']);
        $this->assertSame('', $pages[0]['path']);
        $this->assertSame('x', $pages[1]['path']);
    }

    public function test_v2_options_migrate_to_the_main_page(): void
    {
        yourls_update_option('lfp_general', [
            'enabled'     => false,
            'login_path'  => 'enter',
            'site_title'  => 'Old title',
            'show_footer' => true,
        ]);
        yourls_update_option('lfp_appearance', ['border_radius' => '12']);
        yourls_update_option('lfp_items', [['id' => 'l1', 'type' => 'link', 'source' => 'url', 'url' => 'https://example.com']]);
        yourls_update_option('lfp_instagram', ['enabled' => true, 'items' => []]);

        $pages = lfp_get_pages();
        $this->assertCount(1, $pages);

        $global = lfp_get_global();
        $this->assertFalse($global['enabled']);
        $this->assertSame('enter', $global['login_path']);

        $data = lfp_get_page_data(LFP_MAIN_PAGE);
        $this->assertSame('Old title', $data['general']['site_title']);
        $this->assertTrue($data['general']['show_login_link']);
        $this->assertArrayNotHasKey('login_path', $data['general']);
        $this->assertSame('12px', $data['appearance']['border_radius']);
        $this->assertCount(1, $data['items']);
        $this->assertTrue($data['image_grid']['enabled']);

        // The v2 options stay, so downgrading keeps working.
        $this->assertSame('Old title', yourls_get_option('lfp_general')['site_title']);
    }

    public function test_validate_page_path(): void
    {
        $this->addPage('page_promo', 'promo');
        $keyword = 'lfpkw' . substr(md5((string) microtime(true)), 0, 6);
        $added = yourls_add_new_link('https://example.com/kw/' . $keyword, $keyword, 'kw');
        // add_new_link cached the keyword as free earlier in this request; refresh it.
        $this->assertTrue(yourls_keyword_is_taken($keyword, false), 'test shortlink not created: ' . ($added['message'] ?? ''));

        $this->assertNotSame('', lfp_validate_page_path('', ''));
        $this->assertNotSame('', lfp_validate_page_path('a/b', ''));
        $this->assertNotSame('', lfp_validate_page_path('login', ''), 'login path');
        $this->assertNotSame('', lfp_validate_page_path('admin', ''), 'reserved name');
        $this->assertNotSame('', lfp_validate_page_path('promo', ''), 'used by another page');
        $this->assertStringContainsString('shortlink keyword', lfp_validate_page_path($keyword, ''));
        $this->assertSame('', lfp_validate_page_path('promo', 'page_promo'), 'a page may keep its own path');
        $this->assertSame('', lfp_validate_page_path('fresh-path', ''));
    }

    public function test_page_paths_and_login_path_are_reserved_keywords(): void
    {
        $this->addPage('page_promo', 'promo');

        $this->assertTrue(yourls_keyword_is_reserved('promo'));
        $this->assertTrue(yourls_keyword_is_reserved('login'));
        $this->assertFalse(yourls_keyword_is_reserved('something-else'));
        // The core check used for validation ignores our own reservations.
        $this->assertFalse(lfp_core_keyword_is_reserved('promo'));

        lfp_save_global(['enabled' => false] + lfp_get_global());
        $this->assertFalse(yourls_keyword_is_reserved('promo'), 'no reservations while the plugin is off');
    }

    public function test_match_request(): void
    {
        $this->addPage('page_promo', 'promo');

        $this->assertSame([LFP_MAIN_PAGE, false], $this->matched(''));
        $this->assertSame([LFP_MAIN_PAGE, false], $this->matched('index.php'));
        $this->assertSame([LFP_MAIN_PAGE, true], $this->matched('contact.vcf'));
        $this->assertSame(['page_promo', false], $this->matched('promo'));
        $this->assertSame(['page_promo', false], $this->matched('Promo'));
        $this->assertSame(['page_promo', true], $this->matched('promo/contact.vcf'));
        $this->assertNull(lfp_match_request('unknown'));
        $this->assertNull(lfp_match_request('promo/extra'));
    }

    private function matched(string $request): ?array
    {
        $m = lfp_match_request($request);
        return $m === null ? null : [$m[0]['id'], $m[1]];
    }

    public function test_page_url(): void
    {
        $this->assertSame(YOURLS_SITE . '/', lfp_page_url(['path' => '']));
        $this->assertSame(YOURLS_SITE . '/promo', lfp_page_url(['path' => 'promo']));
    }

    public function test_sanitize_items(): void
    {
        $items = lfp_sanitize_items([
            ['id' => 'a', 'type' => 'link', 'source' => 'url', 'url' => 'https://example.com', 'hidden' => 1],
            ['id' => 'a', 'type' => 'link', 'source' => 'keyword', 'keyword' => 'kw'], // duplicate id
            ['id' => 'b', 'type' => 'link', 'source' => 'keyword', 'keyword' => ''],    // no target: dropped
            [
                'id' => 'g', 'type' => 'category', 'title' => 'Group',
                'image_layout' => 'sideways', 'image_fit' => 'contain', 'image_size' => '50',
                'columns' => ['mobile' => 0, 'tablet' => 2, 'desktop' => 9],
                'children' => [
                    ['id' => 'c', 'type' => 'link', 'source' => 'url', 'url' => 'https://example.org'],
                    ['id' => 'g2', 'type' => 'category', 'children' => []], // nested group: dropped
                ],
            ],
        ]);

        $this->assertCount(3, $items);
        $this->assertTrue($items[0]['hidden']);
        $this->assertNotSame('a', $items[1]['id'], 'duplicate ids get a fresh id');

        $group = $items[2];
        $this->assertSame('banner', $group['image_layout']);
        $this->assertSame('contain', $group['image_fit']);
        $this->assertSame('50px', $group['image_size']);
        $this->assertSame(['mobile' => 1, 'tablet' => 2, 'desktop' => 4], $group['columns']);
        $this->assertCount(1, $group['children']);
        $this->assertSame('c', $group['children'][0]['id']);
    }
}
