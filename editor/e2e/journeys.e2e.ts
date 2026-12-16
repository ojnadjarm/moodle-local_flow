import { expect, test, type Browser, type Page } from '@playwright/test';

const password = process.env.LF_PASS ?? 'Flowdemo-2026!';

const logIn = async (browser: Browser, username: string): Promise<Page> => {
  const page = await (await browser.newContext()).newPage();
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

const courseId = async (page: Page, shortname: string): Promise<number> => {
  await page.goto(`/course/view.php?name=${shortname}`);
  const id = Number(/course-(\d+)/.exec((await page.getAttribute('body', 'class')) ?? '')?.[1]);
  expect(id).toBeGreaterThan(0);
  return id;
};

const confirmModal = async (page: Page): Promise<void> => {
  await page.locator('.modal.show [data-action="save"]').click();
};

test('a teacher puts sections in order, the learner sees the lock, undo opens it', async ({ browser }) => {
  let page = await logIn(browser, 'lf_teacher');
  const id = await courseId(page, 'LF-WELCOME');
  await page.goto(`/local/flow/flow.php?id=${id}`);
  await page.locator('.lf-quick__item[data-start="sections"]').click();
  await page.locator('.lf-top .lf-btn--primary').click();
  await expect(page.locator('.lf-change').first()).toBeVisible();
  await page.locator('.lf-sheet__foot .lf-btn--primary').click();
  await confirmModal(page);
  await expect(page.locator('.lf-notice')).toContainText('Applied');

  page = await logIn(browser, 'lf_learner1');
  await page.goto(`/course/view.php?id=${id}`);
  await expect(page.locator('#section-2 .availabilityinfo')).toContainText('Not available unless');

  page = await logIn(browser, 'lf_teacher');
  await page.goto(`/local/flow/flow.php?id=${id}`);
  await page.locator('.lf-top button:has-text("Undo last apply")').click();
  await confirmModal(page);
  await expect(page.locator('.lf-notice')).toContainText('undone');

  page = await logIn(browser, 'lf_learner1');
  await page.goto(`/course/view.php?id=${id}`);
  await expect(page.locator('#section-2')).toBeVisible();
  await expect(page.locator('#section-2 .availabilityinfo')).toHaveCount(0);
});

test('a manager builds a 3-course path, the learner finishes course 1 and course 2 is up next', async ({ browser }) => {
  let page = await logIn(browser, 'lf_manager');
  const first = await courseId(page, 'LF-ONB1');
  const category = /category-(\d+)/.exec((await page.getAttribute('body', 'class')) ?? '')?.[1];
  await page.goto(`/course/index.php?categoryid=${category}`);
  const contextid = await page.evaluate(() => (window as unknown as { M: { cfg: { contextid: number } } }).M.cfg.contextid);
  await page.goto(`/local/flow/paths.php?contextid=${contextid}`);
  await page.locator('form button.btn-primary').click();
  await page.fill('#lf-wz-name', 'Starter path');
  const next = page.locator('.lf-wizard__foot .lf-btn--primary');
  await next.click();
  for (const name of ['Onboarding 1', 'Onboarding 2', 'Onboarding 3']) {
    await page.fill('#lf-course-search', name);
    await page.locator('.lf-result').first().click();
  }
  await expect(page.locator('.lf-order__name')).toHaveCount(3);
  await next.click();
  await next.click();
  await expect(page.locator('#lf-wz-who option:checked')).toHaveText('New starters');
  await next.click();
  await expect(page.locator('.lf-change').first()).toBeVisible();
  await page.locator('.lf-sheet__foot .lf-btn--primary').click();
  await confirmModal(page);
  await expect(page.locator('.lf-notice')).toContainText('Applied');

  page = await logIn(browser, 'lf_learner2');
  await page.goto(`/course/view.php?id=${first}`);
  const toggles = page.locator('button[data-action="toggle-manual-completion"][data-toggletype="manual:mark-done"]');
  const marks = await toggles.count();
  expect(marks).toBeGreaterThan(0);
  for (let left = marks; left > 0; left--) {
    await toggles.first().click();
    await expect(toggles).toHaveCount(left - 1);
  }
  await page.getByRole('menuitem', { name: 'My paths' }).click();
  const path = page.locator('[data-region="local-flow-mypath"]', { hasText: 'Starter path' });
  await expect(path.locator('li[data-state="done"]')).toContainText('Onboarding 1');
  await expect(path.locator('li[data-state="upnext"]')).toContainText('Onboarding 2');
  await expect(path.locator('li[data-state="upnext"] a.btn')).toContainText('Continue');
});
