import { expect, test, type Page } from '@playwright/test';
import { courseId, logIn } from './helpers';

/** A point on the map where nothing but the empty canvas is under the pointer. */
const emptySpot = async (page: Page): Promise<{ x: number; y: number }> => {
  const spot = await page.evaluate(() => {
    const box = document.querySelector('.lf-canvas .svelte-flow__pane')?.getBoundingClientRect();
    if (!box) return null;
    for (let y = box.top + 20; y < box.bottom - 60; y += 20) {
      for (let x = box.left + 20; x < box.right - 20; x += 20) {
        if (document.elementFromPoint(x, y)?.classList.contains('svelte-flow__pane')) return { x, y };
      }
    }
    return null;
  });
  expect(spot).not.toBeNull();
  return spot as { x: number; y: number };
};

const pathEditor = async (page: Page): Promise<void> => {
  await page.goto('/local/flow/paths.php?contextid=1201');
  await page.locator('a[href*="/local/flow/path.php?id="]').first().click();
  await expect(page.locator('#lf-path-name')).toBeVisible();
};

test('on the path map a click on empty space goes back to Path settings; a drag, a zoom or a click in the inspector does not', async ({ browser }) => {
  const page = await logIn(browser, 'lf_manager');
  await pathEditor(page);
  const inspector = page.locator('.lf-pane--inspector');
  await page.locator('nav.lf-pane--list .lf-row').first().click();
  await expect(inspector.locator('.lf-back')).toBeVisible();

  const spot = await emptySpot(page);
  await page.mouse.move(spot.x, spot.y);
  await page.mouse.down();
  await page.mouse.move(spot.x + 60, spot.y + 40, { steps: 5 });
  await page.mouse.up();
  await expect(inspector.locator('.lf-back')).toBeVisible();
  await page.mouse.wheel(0, 200);
  await expect(inspector.locator('.lf-back')).toBeVisible();
  await inspector.locator('.lf-inspector__title').click();
  await expect(inspector.locator('.lf-back')).toBeVisible();

  const starts = inspector.locator('input[type="date"]').first();
  await starts.click();
  await page.keyboard.type('01152027');
  const empty = await emptySpot(page);
  await page.mouse.click(empty.x, empty.y);
  await expect(inspector.locator('#lf-path-name')).toBeVisible();
  await expect(page.locator('.lf-top__dirty')).toHaveText('1 unsaved edit');
  await page.locator('nav.lf-pane--list .lf-row').first().click();
  await expect(inspector.locator('input[type="date"]').first()).toHaveValue('2027-01-15');

  await page.locator('nav.lf-pane--list').click({ position: { x: 20, y: (await page.locator('nav.lf-pane--list').boundingBox())!.height - 10 } });
  await expect(inspector.locator('#lf-path-name')).toBeVisible();
});

test('in a course flow a click on empty space or Esc goes back to Course settings', async ({ browser }) => {
  const page = await logIn(browser, 'lf_teacher');
  const id = await courseId(page, 'LF-WELCOME');
  await page.goto(`/local/flow/flow.php?id=${id}`);
  const inspector = page.locator('.lf-pane--inspector');
  await page.locator('.lf-canvas .lf-card__body').nth(1).click();
  await expect(inspector.locator('.lf-back')).toBeVisible();
  const spot = await emptySpot(page);
  await page.mouse.click(spot.x, spot.y);
  await expect(inspector.locator('#lf-inspector-title')).toHaveText('Course settings');
  await expect(page.locator('.lf-canvas .lf-card--selected')).toHaveCount(0);

  await page.locator('nav.lf-pane--list .lf-row').nth(1).click();
  await expect(inspector.locator('.lf-back')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(inspector.locator('#lf-inspector-title')).toHaveText('Course settings');
});
