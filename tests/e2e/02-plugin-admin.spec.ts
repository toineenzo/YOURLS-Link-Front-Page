import { test, expect } from '../utils/fixtures';

const ADMIN_PATH = '/admin/plugins.php?page=lfp';
const TABS = ['links', 'image_grid', 'profile', 'design', 'page', 'global'];

test.describe('Plugin admin page loads cleanly', () => {
  test('settings page renders all tabs', async ({ page, errors }) => {
    await page.goto(ADMIN_PATH);

    await expect(page.locator('#lfp-form')).toBeVisible();
    for (const tab of TABS) {
      await expect(page.locator(`button[data-tab="${tab}"]`)).toBeVisible();
    }

    expect(errors.serverErrors).toEqual([]);
  });

  test('switching tabs does not trigger JS errors', async ({ page, errors }) => {
    await page.goto(ADMIN_PATH);

    for (const tab of [...TABS].reverse()) {
      await page.locator(`button[data-tab="${tab}"]`).click();
      await expect(page.locator(`section[data-pane="${tab}"]`)).toBeVisible();
      await expect(page.locator(`button[data-tab="${tab}"]`)).toHaveAttribute('aria-selected', 'true');
    }

    expect(errors.pageErrors).toEqual([]);
    expect(errors.consoleErrors).toEqual([]);
  });
});
