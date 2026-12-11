import { test, expect, createYourlsShortlink } from '../utils/fixtures';
import type { Page } from '@playwright/test';

const ADMIN_PATH = '/admin/plugins.php?page=lfp';

test.describe.configure({ mode: 'serial' });

test.describe('Multiple link pages', () => {
  const stamp = Date.now().toString(36);
  const path = `sub${stamp}`;
  const takenKeyword = `taken${stamp}`;
  const pageTitle = `Sub page ${stamp}`;
  const subLink = `Sub-only link ${stamp}`;
  const movedLink = `Moved link ${stamp}`;
  let subAdminUrl = '';

  const createPage = async (page: Page, label: string, p: string) => {
    await page.goto(ADMIN_PATH);
    await page.locator('[data-lfp-new-page]').click();
    const dlg = page.locator('#lfp-newpage-dialog');
    await dlg.locator('#lfp-new-label').fill(label);
    await dlg.locator('#lfp-new-path').fill(p);
    await dlg.locator('button[type=submit]').click();
    await page.waitForLoadState('networkidle');
  };

  const addCustomLink = async (page: Page, title: string, url: string) => {
    await page.locator('button[data-tab="links"]').click();
    await page.locator('button[data-lfp-add="url"]').click();
    const dlg = page.locator('#lfp-item-dialog');
    await dlg.locator('[data-lfp-i="url"]').fill(url);
    await dlg.locator('[data-lfp-i="title"]').fill(title);
    await dlg.locator('[data-lfp-i="save"]').click();
  };

  const save = async (page: Page) => {
    await page.locator('#lfp-form button[type=submit]').click();
    await page.waitForLoadState('networkidle');
  };

  test('a page path that is already a shortlink keyword is refused', async ({ page, errors }) => {
    await createYourlsShortlink(page, { url: 'https://example.com/taken', keyword: takenKeyword });
    await createPage(page, 'Clash', takenKeyword);
    await expect(page.locator('.lfp-notice--error')).toContainText('not created');
    await expect(page.locator('[data-lfp-page-select] option', { hasText: `/${takenKeyword}` })).toHaveCount(0);
    expect(errors.serverErrors).toEqual([]);
  });

  test('create a sub page with its own title and links', async ({ page, errors }) => {
    await createPage(page, 'Sub', path);
    await expect(page.locator('.lfp-notice--success')).toContainText(`/${path}`);
    expect(page.url()).toContain('lfp_page=');
    subAdminUrl = page.url().replace(/&saved=1|&tab=[a-z_]+/g, '');

    await page.locator('button[data-tab="profile"]').click();
    await page.locator('#lfp-site-title').fill(pageTitle);
    await addCustomLink(page, subLink, 'https://example.com/sub-only');
    await save(page);
    expect(page.url()).toContain('saved=1');

    const resp = await page.goto(`/${path}`);
    expect(resp!.status()).toBe(200);
    expect(resp!.headers()['x-lfp-rendered']).toBeTruthy();
    await expect(page.locator('body')).toContainText(pageTitle);
    await expect(page.locator('a.lfp-link', { hasText: subLink })).toBeVisible();

    await page.goto('/');
    await expect(page.locator('a.lfp-link', { hasText: subLink })).toHaveCount(0);
    expect(errors.serverErrors).toEqual([]);
  });

  test('the page path is reserved: YOURLS refuses it as a keyword', async ({ page }) => {
    const resp = await page.request.post('/yourls-api.php', {
      form: { username: 'admin', password: 'admin', action: 'shorturl', url: 'https://example.com/x', keyword: path, format: 'json' },
    });
    const json = await resp.json();
    expect(json.status).toBe('fail');
  });

  test('move a link from the main page to the sub page', async ({ page, errors }) => {
    await page.goto(ADMIN_PATH);
    await addCustomLink(page, movedLink, 'https://example.com/moved');
    await save(page);

    await page.goto(ADMIN_PATH + '&tab=links');
    await page.locator('#lfp-tree li.lfp-row', { hasText: movedLink }).locator('[data-act="edit"]').first().click();
    const dlg = page.locator('#lfp-item-dialog');
    await dlg.locator('[data-lfp-i="page"]').selectOption({ label: `/${path} — Sub` });
    await dlg.locator('[data-lfp-i="save"]').click();
    await expect(page.locator('#lfp-tree li.lfp-row', { hasText: movedLink })).toHaveCount(0);
    await save(page);

    await page.goto(`/${path}`);
    await expect(page.locator('a.lfp-link', { hasText: movedLink })).toBeVisible();
    await page.goto('/');
    await expect(page.locator('a.lfp-link', { hasText: movedLink })).toHaveCount(0);
    expect(errors.serverErrors).toEqual([]);
  });

  test('a password locks the page until it is entered', async ({ page, browser, errors }) => {
    await page.goto(subAdminUrl + '&tab=page');
    await page.locator('#lfp-page-password').fill('open sesame');
    await save(page);
    expect(page.url()).toContain('saved=1');

    // A fresh visitor sees the lock screen, not the links.
    const ctx = await browser.newContext({ baseURL: process.env.YOURLS_BASE_URL ?? 'http://127.0.0.1:8080' });
    const visitor = await ctx.newPage();
    const resp = await visitor.goto(`/${path}`);
    expect(resp!.headers()['x-lfp-rendered']).toBe('locked');
    expect(resp!.headers()['cache-control']).toContain('no-store');
    await expect(visitor.locator('a.lfp-link')).toHaveCount(0);
    expect((await visitor.request.get(`/${path}/contact.vcf`)).headers()['x-lfp-rendered']).toBe('locked');

    await visitor.locator('#lfp-lock-password').fill('wrong');
    await visitor.locator('form.lfp-lock button[type=submit]').click();
    await expect(visitor.locator('.lfp-lock-error')).toBeVisible();

    await visitor.locator('#lfp-lock-password').fill('open sesame');
    await visitor.locator('form.lfp-lock button[type=submit]').click();
    await expect(visitor.locator('a.lfp-link', { hasText: subLink })).toBeVisible();
    await ctx.close();

    // Removing the password makes the page public again.
    await page.goto(subAdminUrl + '&tab=page');
    await page.locator('input[name="page_password_remove"]').check();
    await save(page);
    const pub = await page.request.get(`/${path}`);
    expect(pub.headers()['x-lfp-rendered']).toBe(path);
    expect(errors.serverErrors).toEqual([]);
  });

  test('deleting the sub page frees its path', async ({ page, errors }) => {
    await page.goto(subAdminUrl + '&tab=page');
    await page.locator('[data-lfp-delete-page]').click();
    await page.locator('#lfp-confirm-ok').click();
    await page.waitForLoadState('networkidle');
    await expect(page.locator('.lfp-notice--success')).toContainText('Deleted');

    const resp = await page.request.get(`/${path}`, { maxRedirects: 0 });
    expect(resp.headers()['x-lfp-rendered']).toBeFalsy();
    expect(errors.serverErrors).toEqual([]);
  });
});
