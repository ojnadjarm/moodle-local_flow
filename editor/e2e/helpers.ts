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
