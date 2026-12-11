import { test, expect } from '../utils/fixtures';

const ADMIN_PATH = '/admin/plugins.php?page=lfp';

test.describe.configure({ mode: 'serial' });

test.describe('Profile, design and layout settings', () => {
  const siteTitle = `LFP Test Site ${Date.now().toString(36)}`;
  const siteDescription = 'Automated test description.';
  const backgroundColor = '#112233';

  test('Profile tab: change site title + description and persist', async ({
    page,
    errors,
  }) => {
    await page.goto(ADMIN_PATH);
    await page.locator('button[data-tab="global"]').click();

    // Make sure the plugin homepage is enabled so we can verify the rendered
    // output afterwards.
    const enable = page.locator('input[name="enabled"]');
    if (!(await enable.isChecked())) {
      await enable.check();
    }
    await page.locator('button[data-tab="profile"]').click();

    await page.locator('#lfp-site-title').fill(siteTitle);
    await page.locator('#lfp-site-description').fill(siteDescription);

    await page.locator('#lfp-form button[type=submit]').click();
    await page.waitForLoadState('networkidle');
    expect(page.url()).toContain('saved=1');

    // Reload the admin and confirm the values stuck.
    await page.goto(ADMIN_PATH);
    await page.locator('button[data-tab="profile"]').click();
    await expect(page.locator('#lfp-site-title')).toHaveValue(siteTitle);
    await expect(page.locator('#lfp-site-description')).toHaveValue(siteDescription);

    // Public page should use the title we just set. Parsedown wraps the title
    // in markup, so we match by visible text rather than exact innerHTML.
    await page.goto('/');
    await expect(page.locator('body')).toContainText(siteTitle);

    expect(errors.serverErrors).toEqual([]);
  });

  test('Page tab: tab title and meta tags, with fallbacks', async ({ page, errors }) => {
    const save = async () => {
      await page.locator('#lfp-form button[type=submit]').click();
      await page.waitForLoadState('networkidle');
      expect(page.url()).toContain('saved=1');
    };
    await page.goto(ADMIN_PATH + '&tab=page');
    await page.locator('#lfp-tab-title').fill('Tab ' + siteTitle);
    await page.locator('#lfp-meta-title').fill('Meta ' + siteTitle);
    await page.locator('#lfp-meta-description').fill('Meta description for search.');
    await save();

    await page.goto('/');
    await expect(page).toHaveTitle('Tab ' + siteTitle);
    await expect(page.locator('meta[property="og:title"]')).toHaveAttribute('content', 'Meta ' + siteTitle);
    await expect(page.locator('meta[name="description"]')).toHaveAttribute('content', 'Meta description for search.');
    await expect(page.locator('meta[name="robots"]')).toHaveCount(0);

    // Hide from search engines: robots meta + header.
    await page.goto(ADMIN_PATH + '&tab=page');
    await page.locator('input[name="noindex"]').check();
    await save();
    const hidden = await page.goto('/');
    expect(hidden!.headers()['x-robots-tag']).toBe('noindex');
    await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', 'noindex');

    // Empty fields fall back to the profile title and tagline.
    await page.goto(ADMIN_PATH + '&tab=page');
    await page.locator('#lfp-tab-title').fill('');
    await page.locator('#lfp-meta-title').fill('');
    await page.locator('#lfp-meta-description').fill('');
    await page.locator('input[name="noindex"]').uncheck();
    await save();
    const shown = await page.goto('/');
    expect(shown!.headers()['x-robots-tag']).toBeUndefined();
    await expect(page.locator('meta[name="robots"]')).toHaveCount(0);
    await expect(page).toHaveTitle(siteTitle);
    await expect(page.locator('meta[property="og:title"]')).toHaveAttribute('content', siteTitle);
    await expect(page.locator('meta[name="description"]')).toHaveAttribute('content', siteDescription);
    expect(errors.serverErrors).toEqual([]);
  });

  test('Design tab: a separate font for titles', async ({ page, errors }) => {
    await page.goto(ADMIN_PATH + '&tab=design');
    await page.locator('#lfp-heading-font-source').selectOption('google');
    await page.locator('#lfp-heading-font-search').fill('Bricolage');
    await page.locator('#lfp-heading-font-google').selectOption('Bricolage Grotesque');
    await expect(page.locator('.lfp-fp-title')).toHaveCSS('font-family', /Bricolage Grotesque/);
    await expect(page.locator('.lfp-fp-body')).not.toHaveCSS('font-family', /Bricolage Grotesque/);
    await page.locator('#lfp-form button[type=submit]').click();
    await page.waitForLoadState('networkidle');
    expect(page.url()).toContain('saved=1');

    await page.goto('/');
    await expect(page.locator('link[href*="family=Bricolage+Grotesque"]')).toHaveCount(1);
    await expect(page.locator('.lfp-title')).toHaveCSS('font-family', /Bricolage Grotesque/);
    await expect(page.locator('body')).not.toHaveCSS('font-family', /Bricolage Grotesque/);

    // Back to the body font.
    await page.goto(ADMIN_PATH + '&tab=design');
    await page.locator('#lfp-heading-font-source').selectOption('same');
    await page.locator('#lfp-form button[type=submit]').click();
    await page.waitForLoadState('networkidle');
    await page.goto('/');
    await expect(page.locator('link[href*="family=Bricolage+Grotesque"]')).toHaveCount(0);
    expect(errors.serverErrors).toEqual([]);
  });

  test('Design tab: change background color and persist', async ({
    page,
    errors,
  }) => {
    await page.goto(ADMIN_PATH);
    await page.locator('button[data-tab="design"]').click();

    await page.locator('#lfp-bg').fill(backgroundColor);

    await page.locator('#lfp-form button[type=submit]').click();
    await page.waitForLoadState('networkidle');
    expect(page.url()).toContain('saved=1');

    // Reload the admin and verify the colour stuck.
    await page.goto(ADMIN_PATH);
    await page.locator('button[data-tab="design"]').click();
    await expect(page.locator('#lfp-bg')).toHaveValue(backgroundColor);

    // Public page should expose the colour via the --lfp-bg CSS variable on
    // either the <html> or <body> element.
    await page.goto('/');
    const cssBg = await page.evaluate(() => {
      const root = document.documentElement;
      const body = document.body;
      return (
        getComputedStyle(root).getPropertyValue('--lfp-bg').trim() ||
        getComputedStyle(body).getPropertyValue('--lfp-bg').trim()
      );
    });
    expect(cssBg.toLowerCase()).toContain(backgroundColor.toLowerCase());

    expect(errors.serverErrors).toEqual([]);
  });

  test('Design tab: page columns reach the public page', async ({ page, errors }) => {
    await page.goto(ADMIN_PATH + '&tab=design');
    await page.locator('#lfp-list_columns_desktop').selectOption('3');
    await page.locator('#lfp-list_columns_tablet').selectOption('2');
    await page.locator('#lfp-form button[type=submit]').click();
    await page.waitForLoadState('networkidle');
    expect(page.url()).toContain('tab=design');

    await page.goto('/');
    const vars = await page.evaluate(() => {
      const list = document.querySelector('.lfp-list');
      const cs = list ? getComputedStyle(list) : null;
      return cs ? [cs.getPropertyValue('--lfp-list-cols-t').trim(), cs.getPropertyValue('--lfp-list-cols-d').trim()] : [];
    });
    expect(vars).toEqual(['2', '3']);

    // Back to one column so other specs see the default layout.
    await page.goto(ADMIN_PATH + '&tab=design');
    await page.locator('#lfp-list_columns_desktop').selectOption('1');
    await page.locator('#lfp-list_columns_tablet').selectOption('1');
    await page.locator('#lfp-form button[type=submit]').click();
    await page.waitForLoadState('networkidle');
    expect(errors.serverErrors).toEqual([]);
  });
});
