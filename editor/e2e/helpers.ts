import { expect, type Browser, type Page } from '@playwright/test';

const password = process.env.LF_PASS ?? 'Flowdemo-2026!';

export const logIn = async (browser: Browser, username: string, viewport = { width: 1366, height: 900 }): Promise<Page> => {
  const page = await (await browser.newContext({ viewport })).newPage();
  await page.addLocatorHandler(page.locator('[data-flexitour="container"]'), async () => {
    await page.locator('[data-flexitour="container"] [data-role="end"]').click();
  });
  await page.goto('/login/index.php');
  await page.fill('#username', username);
  await page.fill('#password', password);
  await page.click('#loginbtn');
  await expect(page.locator('#user-menu-toggle')).toBeVisible();
  return page;
};

export const courseId = async (page: Page, shortname: string): Promise<number> => {
  await page.goto(`/course/view.php?name=${shortname}`);
  const id = Number(/course-(\d+)/.exec((await page.getAttribute('body', 'class')) ?? '')?.[1]);
  expect(id).toBeGreaterThan(0);
  return id;
};

export const confirmModal = async (page: Page): Promise<void> => {
  await page.locator('.modal.show [data-action="save"]').click();
};

/** Opens the demo category's paths page. */
export const demoPaths = async (page: Page): Promise<void> => {
  await courseId(page, 'LF-WELCOME');
  const category = /category-(\d+)/.exec((await page.getAttribute('body', 'class')) ?? '')?.[1];
  await page.goto(`/course/index.php?categoryid=${category}`);
  const contextid = await page.evaluate(() => (window as unknown as { M: { cfg: { contextid: number } } }).M.cfg.contextid);
  await page.goto(`/local/flow/paths.php?contextid=${contextid}`);
};

/** Builds a demo path through the wizard and leaves its editor open. */
export const buildPath = async (page: Page, name: string, courses: string[]): Promise<void> => {
  await demoPaths(page);
  await page.locator('form button.btn-primary').click();
  await page.fill('#lf-wz-name', name);
  const next = page.locator('.lf-wizard__foot .lf-btn--primary');
  await next.click();
  for (const course of courses) {
    await page.fill('#lf-course-search', course);
    await page.locator('.lf-result').first().click();
  }
  await expect(page.locator('.lf-order__name')).toHaveCount(courses.length);
  for (let i = 0; i < 3; i++) await next.click();
  await confirmModal(page);
  await expect(page.locator('.lf-notice')).toContainText('Saved');
  await expect(page.locator('#lf-path-name')).toHaveValue(name);
};

/** Deletes a demo path by name, from a fresh page so unsaved edits never block it. */
export const deletePath = async (browser: Browser, name: string): Promise<void> => {
  const page = await logIn(browser, 'lf_manager');
  await demoPaths(page);
  await page.locator(`a.btn-outline-danger[aria-label$="${name}"]`).click();
  await page.locator('[type="submit"].btn-primary').click();
  await expect(page.locator(`a.btn-outline-danger[aria-label$="${name}"]`)).toHaveCount(0);
};
