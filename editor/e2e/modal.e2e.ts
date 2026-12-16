import { expect, test, type Page } from '@playwright/test';
import { courseId, logIn } from './helpers';

const pathEditor = async (page: Page): Promise<void> => {
  await page.goto('/local/flow/paths.php?contextid=1201');
  await page.locator('a[href*="/local/flow/path.php?id="]').first().click();
  await expect(page.locator('#lf-path-name')).toBeVisible();
};

const dialog = (page: Page) => page.locator('.lf-sheet--card[role="dialog"]');

test('on the path map a course card opens in a modal; the inspector keeps Path settings; Esc, ×, backdrop and Done close it; Del still works', async ({ browser }) => {
  const page = await logIn(browser, 'lf_manager');
  await pathEditor(page);
  const inspector = page.locator('.lf-pane--inspector');
  const card = page.locator('.lf-canvas .lf-card__body').nth(1);
  const name = (await card.locator('.lf-card__text').textContent()) ?? '';

  await card.click();
  await expect(dialog(page)).toBeVisible();
  await expect(dialog(page).locator('.lf-sheet__title')).toContainText(name);
  await expect(dialog(page).getByRole('button', { name: 'Take out of the path' })).toBeVisible();
  await expect(dialog(page).getByRole('link', { name: "Edit this course's flow" })).toBeVisible();
  await expect(inspector.locator('#lf-path-name')).toBeVisible();

  await page.keyboard.press('Escape');
  await expect(dialog(page)).toHaveCount(0);
  await expect(page.locator('.lf-canvas .lf-card--selected')).toHaveCount(1);
  await expect(card).toBeFocused();
  await page.keyboard.press('Enter');
  await expect(dialog(page)).toBeVisible();
  await dialog(page).getByRole('button', { name: 'Close' }).click();
  await expect(dialog(page)).toHaveCount(0);

  await card.click();
  await page.locator('.lf-scrim').click({ position: { x: 10, y: 10 } });
  await expect(dialog(page)).toHaveCount(0);
  await card.click();
  await dialog(page).getByRole('button', { name: 'Done' }).click();
  await expect(dialog(page)).toHaveCount(0);

  const box = (await card.boundingBox())!;
  await page.mouse.move(box.x + 20, box.y + 10);
  await page.mouse.down();
  await page.mouse.move(box.x + 80, box.y + 50, { steps: 5 });
  await page.mouse.up();
  await expect(dialog(page)).toHaveCount(0);

  await page.locator('nav.lf-pane--list .lf-row', { hasText: name }).click();
  await expect(dialog(page)).toBeVisible();
  await page.keyboard.press('Delete');
  await expect(dialog(page)).toHaveCount(0);
  await expect(page.locator('nav.lf-pane--list .lf-row', { hasText: name })).toHaveCount(0);
  await page.locator('.lf-notice button', { hasText: 'Undo' }).click();
  await expect(page.locator('nav.lf-pane--list .lf-row', { hasText: name })).toHaveCount(1);
  await expect(inspector.locator('#lf-path-name')).toBeVisible();
});

test('in a course flow an activity or section card opens in a modal; the inspector keeps Course settings', async ({ browser }) => {
  const page = await logIn(browser, 'lf_teacher');
  const id = await courseId(page, 'LF-WELCOME');
  await page.goto(`/local/flow/flow.php?id=${id}`);
  const inspector = page.locator('.lf-pane--inspector');
  for (const nth of [0, 1]) {
    const card = page.locator('.lf-canvas .lf-card__body').nth(nth);
    await card.click();
    await expect(dialog(page)).toBeVisible();
    await expect(dialog(page).locator('.lf-sheet__title')).toContainText((await card.locator('.lf-card__text').textContent()) ?? '');
    await expect(dialog(page).locator('select[aria-label="Add a step it waits for"]')).toBeVisible();
    await expect(inspector.locator('#lf-inspector-title')).toHaveText('Course settings');
    await page.keyboard.press('Escape');
    await expect(dialog(page)).toHaveCount(0);
  }
  await page.keyboard.press('Escape');
  await expect(page.locator('.lf-canvas .lf-card--selected')).toHaveCount(0);
});

test('at 400x800 the modal is a full-screen sheet that scrolls inside', async ({ browser }) => {
  const page = await logIn(browser, 'lf_teacher', { width: 400, height: 800 });
  const id = await courseId(page, 'LF-WELCOME');
  await page.goto(`/local/flow/flow.php?id=${id}`);
  await page.locator('nav.lf-pane--list .lf-row').nth(1).click();
  await expect(dialog(page)).toBeVisible();
  const box = (await dialog(page).boundingBox())!;
  expect(Math.round(box.width)).toBe(400);
  expect(Math.round(box.height)).toBe(800);
  expect(await dialog(page).locator('.lf-sheet__body').evaluate((el) => getComputedStyle(el).overflowY)).toBe('auto');
});
