import { expect, test } from '@playwright/test';
import { confirmModal, courseId, logIn } from './helpers';

test('the canvas keeps room at 1366 with the course index open or closed', async ({ browser }) => {
  const page = await logIn(browser, 'lf_teacher');
  const id = await courseId(page, 'LF-WELCOME');
  await page.goto(`/local/flow/flow.php?id=${id}`);
  const main = page.locator('#page');
  const canvas = page.locator('.lf-pane--canvas');
  for (const open of [true, false]) {
    if ((await main.getAttribute('class'))?.includes('show-drawer-left') !== open) {
      await page.locator(open ? '.drawer-left-toggle [data-action="toggle"]'
        : '#theme_boost-drawers-courseindex [data-action="closedrawer"]').click();
    }
    if (open) await expect(main).toHaveClass(/show-drawer-left/);
    else await expect(main).not.toHaveClass(/show-drawer-left/);
    await expect(canvas).toBeVisible();
    await expect.poll(async () => (await canvas.boundingBox())?.width ?? 0).toBeGreaterThanOrEqual(560);
    for (const pane of ['.lf-pane--list', '.lf-pane--inspector']) {
      await expect.poll(async () => (await page.locator(pane).boundingBox())?.width ?? 0).toBeGreaterThanOrEqual(240);
    }
  }
});

test('a new path shows its saved name in the breadcrumb and title without a reload', async ({ browser }) => {
  const page = await logIn(browser, 'lf_manager');
  await courseId(page, 'LF-ONB4');
  const category = /category-(\d+)/.exec((await page.getAttribute('body', 'class')) ?? '')?.[1];
  await page.goto(`/course/index.php?categoryid=${category}`);
  const contextid = await page.evaluate(() => (window as unknown as { M: { cfg: { contextid: number } } }).M.cfg.contextid);
  await page.goto(`/local/flow/paths.php?contextid=${contextid}`);
  await page.locator('form button.btn-primary').click();
  await page.fill('#lf-wz-name', 'Team path');
  const next = page.locator('.lf-wizard__foot .lf-btn--primary');
  await next.click();
  await page.fill('#lf-course-search', 'Onboarding 4');
  await page.locator('.lf-result').first().click();
  for (let i = 0; i < 3; i++) await next.click();
  await confirmModal(page);
  await expect(page.locator('.lf-notice')).toContainText('Saved');
  const crumb = page.locator('.breadcrumb-item').last();
  await expect(crumb).toHaveText('Team path');
  await expect(page).toHaveTitle(/Team path/);

  await page.locator('#lf-path-name').fill('Team path renamed');
  await page.locator('#lf-path-name').blur();
  await page.locator('.lf-top .lf-save').click();
  await confirmModal(page);
  await expect(page.locator('.lf-notice')).toContainText('Name saved');
  await expect(crumb).toHaveText('Team path renamed');
  await expect(page).toHaveTitle(/Team path renamed/);

  await page.goto(`/local/flow/paths.php?contextid=${contextid}`);
  await page.locator('a.btn-outline-danger[aria-label$="Team path renamed"]').click();
  await page.locator('[type="submit"].btn-primary').click();
  await expect(page.locator('a.btn-outline-danger[aria-label$="Team path renamed"]')).toHaveCount(0);
});
