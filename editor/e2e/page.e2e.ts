import { expect, test } from '@playwright/test';
import { courseId, logIn } from './helpers';

test('the canvas keeps room at 1366 with the course index open', async ({ browser }) => {
  const page = await logIn(browser, 'lf_teacher');
  const id = await courseId(page, 'LF-WELCOME');
  await page.goto(`/local/flow/flow.php?id=${id}`);
  await expect(page.locator('#theme_boost-drawers-courseindex')).toHaveClass(/show/);
  const canvas = page.locator('.lf-pane--canvas');
  await expect(canvas).toBeVisible();
  expect((await canvas.boundingBox())?.width ?? 0).toBeGreaterThanOrEqual(560);
  for (const pane of ['.lf-pane--list', '.lf-pane--inspector']) {
    expect((await page.locator(pane).boundingBox())?.width ?? 0).toBeGreaterThanOrEqual(240);
  }
});
