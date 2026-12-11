import { test, expect, createYourlsShortlink } from '../utils/fixtures';
import type { Page } from '@playwright/test';

const ADMIN_PATH = '/admin/plugins.php?page=lfp&tab=links';

// 1×1 transparent PNG used as the file payload for image-upload assertions.
const PIXEL_PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR4nGNgAAIAAAUAAarVyFEAAAAASUVORK5CYII=',
  'base64'
);

async function save(page: Page) {
  await page.locator('#lfp-form button[type=submit]').click();
  await page.waitForLoadState('networkidle');
  expect(page.url()).toContain('saved=1');
}

const row = (page: Page, text: string) =>
  page.locator('#lfp-tree li.lfp-row', { has: page.locator('.lfp-row-title', { hasText: text }) }).first();

test.describe.configure({ mode: 'serial' });

test.describe('Links, groups and the item editor', () => {
  let yourlsKeyword: string;
  const stamp = Date.now().toString(36);
  const customUrlMarker = `Custom-${stamp}`;
  const customUrlDescription = `Description for custom link ${stamp}.`;
  const yourlsCustomTitle = `Picked-${stamp}`;
  const groupTitle = `Group-${stamp}`;
  const groupDescription = `Grouping for ${stamp}.`;
  const groupImageUrl = 'https://example.com/cat-banner.png';

  test.beforeAll(async ({ browser }) => {
    yourlsKeyword = `pluginlink${stamp}`;
    const ctx = await browser.newContext({
      baseURL: process.env.YOURLS_BASE_URL ?? 'http://127.0.0.1:8080',
      storageState: '.auth/admin.json',
    });
    const page = await ctx.newPage();
    await createYourlsShortlink(page, {
      url: 'https://example.com/from-yourls',
      keyword: yourlsKeyword,
      title: 'From YOURLS',
    });
    await ctx.close();
  });

  test('custom URL link: title, description and site-icon button', async ({ page, errors }) => {
    await page.goto(ADMIN_PATH);
    await page.locator('button[data-lfp-add="url"]').click();

    const dlg = page.locator('#lfp-item-dialog');
    await expect(dlg).toBeVisible();
    await dlg.locator('[data-lfp-i="url"]').fill('https://github.com/toineenzo/YOURLS-Link-Front-Page');
    await dlg.locator('[data-lfp-i="title"]').fill(customUrlMarker);
    await dlg.locator('[data-lfp-i="description"]').fill(customUrlDescription);
    await dlg.locator('[data-lfp-i="favicon"]').click();
    const imageUrl = await dlg.locator('[data-lfp-i="image"]').inputValue();
    expect(imageUrl).toContain('s2/favicons');
    expect(imageUrl).toContain('domain=github.com');
    await dlg.locator('[data-lfp-i="save"]').click();
    await expect(dlg).toBeHidden();

    await expect(row(page, customUrlMarker)).toBeVisible();
    await expect(page.locator('[data-lfp-savebar]')).toHaveClass(/is-dirty/);
    await save(page);

    await page.goto('/');
    const linkCard = page.locator('a.lfp-link', { hasText: customUrlMarker });
    await expect(linkCard).toBeVisible();
    await expect(linkCard.locator('.lfp-link-desc')).toContainText(customUrlDescription);
    expect(await linkCard.locator('.lfp-link-image img').getAttribute('src')).toContain('s2/favicons');
    expect(errors.serverErrors).toEqual([]);
  });

  test('YOURLS shortlink: pick, then edit title and upload an icon', async ({ page, errors }) => {
    await page.goto(ADMIN_PATH);
    await page.locator('button[data-lfp-add="keyword"]').click();
    await expect(page.locator('#lfp-picker')).toBeVisible();
    await page.locator('#lfp-picker-q').fill(yourlsKeyword);
    await page.locator(`#lfp-picker-list li[data-keyword="${yourlsKeyword}"]`).click();

    // New shortlinks are added straight to the list, titled from YOURLS.
    const newRow = page.locator('#lfp-tree li.lfp-row', { hasText: `/${yourlsKeyword}` }).last();
    await expect(newRow).toBeVisible();
    await newRow.locator('[data-act="edit"]').click();

    const dlg = page.locator('#lfp-item-dialog');
    await expect(dlg.locator('[data-lfp-i="keyword-display"]')).toHaveText(yourlsKeyword);
    await dlg.locator('[data-lfp-i="title"]').fill(yourlsCustomTitle);
    await dlg.locator('[data-lfp-i="image-file"]').setInputFiles({
      name: 'tile.png',
      mimeType: 'image/png',
      buffer: PIXEL_PNG,
    });
    await expect(dlg.locator('[data-lfp-i="image-preview"]')).toHaveAttribute('style', /data:image\/png/);
    await dlg.locator('[data-lfp-i="save"]').click();
    await save(page);

    await page.goto('/');
    const linkCard = page.locator('a.lfp-link', { hasText: yourlsCustomTitle });
    await expect(linkCard).toBeVisible();
    const src = await linkCard.locator('.lfp-link-image img').getAttribute('src');
    expect(src!).toMatch(/uploads\//);
    expect(errors.serverErrors).toEqual([]);
  });

  test('group with an icon next to the title and 2 link columns', async ({ page, errors }) => {
    await page.goto(ADMIN_PATH);
    await page.locator('button[data-lfp-add="category"]').click();

    const dlg = page.locator('#lfp-item-dialog');
    await dlg.locator('[data-lfp-i="title"]').fill(groupTitle);
    await dlg.locator('[data-lfp-i="description"]').fill(groupDescription);
    await dlg.locator('[data-lfp-i="image"]').fill(groupImageUrl);
    await dlg.locator('[data-lfp-i="image_layout"]').selectOption('inline');
    await dlg.locator('[data-lfp-i="image_fit"]').selectOption('contain');
    await dlg.locator('[data-lfp-i="image_size"]').fill('50px');
    await dlg.locator('[data-lfp-i="cols-desktop"]').selectOption('2');
    await dlg.locator('[data-lfp-i="save"]').click();

    // Move the custom URL link into the group via the editor.
    await row(page, customUrlMarker).locator('[data-act="edit"]').click();
    await dlg.locator('[data-lfp-i="group"]').selectOption({ label: groupTitle });
    await dlg.locator('[data-lfp-i="save"]').click();
    await expect(row(page, groupTitle).locator('.lfp-children .lfp-row-title', { hasText: customUrlMarker })).toBeVisible();
    await save(page);

    await page.goto('/');
    const cat = page.locator('article.lfp-category', { hasText: groupTitle });
    await expect(cat).toBeVisible();
    await expect(cat).toHaveClass(/lfp-category--image-inline/);
    await expect(cat.locator('.lfp-category-desc')).toContainText(groupDescription);
    await expect(cat.locator('.lfp-category-icon img')).toHaveAttribute('src', groupImageUrl);
    const style = (await cat.getAttribute('style')) ?? '';
    expect(style).toContain('--lfp-cols-d:2');
    expect(style).toContain('--lfp-cat-img-size:50px');
    expect(style).toContain('--lfp-cat-img-fit:contain');
    await expect(cat.locator('a.lfp-link', { hasText: customUrlMarker })).toBeVisible();
    expect(errors.serverErrors).toEqual([]);
  });

  test('hide, duplicate and reorder with the row buttons', async ({ page, errors }) => {
    await page.goto(ADMIN_PATH);
    await row(page, yourlsCustomTitle).locator('> .lfp-row-main [data-act="hide"]').click();
    await expect(row(page, yourlsCustomTitle)).toHaveClass(/is-hidden/);

    await row(page, groupTitle).locator('> .lfp-row-main [data-act="duplicate"]').click();
    const groups = page.locator('#lfp-tree > li', { has: page.locator('> .lfp-row-main .lfp-row-title', { hasText: groupTitle }) });
    await expect(groups).toHaveCount(2);
    // Remove the copy again (it sits right after the original).
    await groups.nth(1).locator('> .lfp-row-main [data-act="delete"]').click();
    await page.locator('#lfp-confirm-ok').click();
    await expect(groups).toHaveCount(1);

    const ids = () => page.locator('#lfp-tree > li').evaluateAll((els) => els.map((e) => (e as HTMLElement).dataset.id));
    const before = await ids();
    const up = row(page, groupTitle).locator('> .lfp-row-main [data-act="up"]');
    if (await up.isEnabled()) {
      await up.click();
      expect(await ids()).not.toEqual(before);
    }
    await save(page);

    await page.goto('/');
    await expect(page.locator('a.lfp-link', { hasText: yourlsCustomTitle })).toHaveCount(0);
    await expect(page.locator('article.lfp-category', { hasText: groupTitle })).toHaveCount(1);
    expect(errors.serverErrors).toEqual([]);
  });

  test('drag and drop reorders top-level items', async ({ page, errors }) => {
    await page.goto(ADMIN_PATH);
    const top = page.locator('#lfp-tree > li');
    const count = await top.count();
    test.skip(count < 2, 'needs two top-level items');

    const firstId = await top.first().getAttribute('data-id');
    const handle = top.first().locator('> .lfp-row-main [data-sort-handle]');
    // The neighbour stays on screen however long the (re-used) test list grows.
    const target = top.nth(1).locator('> .lfp-row-main');
    const hb = (await handle.boundingBox())!;
    const tb = (await target.boundingBox())!;
    await page.mouse.move(hb.x + hb.width / 2, hb.y + hb.height / 2);
    await page.mouse.down();
    await page.mouse.move(tb.x + tb.width / 2, tb.y + tb.height * 0.8, { steps: 12 });
    await page.mouse.up();

    await expect(top.first()).not.toHaveAttribute('data-id', firstId!);
    await expect(page.locator('[data-lfp-savebar]')).toHaveClass(/is-dirty/);
    expect(errors.pageErrors).toEqual([]);
  });
});
