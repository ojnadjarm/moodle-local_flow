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

const selectedCards = (page: Page) => page.locator('.lf-canvas .lf-card--selected');
const card = (page: Page) => page.locator('.lf-sheet--card[role="dialog"]');

test('on the path map a click on empty space clears the selection; a drag, a zoom or a click in the inspector does not; a modal edit stays', async ({ browser }) => {
  const page = await logIn(browser, 'lf_manager');
  await pathEditor(page);
  const inspector = page.locator('.lf-pane--inspector');
  await page.locator('nav.lf-pane--list .lf-row').first().click();
  await card(page).getByRole('button', { name: 'Done' }).click();
  await expect(selectedCards(page)).toHaveCount(1);

  const spot = await emptySpot(page);
  await page.mouse.move(spot.x, spot.y);
  await page.mouse.down();
  await page.mouse.move(spot.x + 60, spot.y + 40, { steps: 5 });
  await page.mouse.up();
  await expect(selectedCards(page)).toHaveCount(1);
  await page.mouse.wheel(0, 200);
  await expect(selectedCards(page)).toHaveCount(1);
  await inspector.locator('#lf-inspector-title').click();
  await expect(selectedCards(page)).toHaveCount(1);

  await page.locator('nav.lf-pane--list .lf-row').first().click();
  const starts = card(page).locator('input[type="date"]').first();
  await starts.click();
  await page.keyboard.type('01152027');
  await page.locator('.lf-scrim').click({ position: { x: 10, y: 10 } });
  await expect(card(page)).toHaveCount(0);
  const empty = await emptySpot(page);
  await page.mouse.click(empty.x, empty.y);
  await expect(selectedCards(page)).toHaveCount(0);
  await expect(page.locator('.lf-top__dirty')).toHaveText('1 unsaved edit');
  await page.locator('nav.lf-pane--list .lf-row').first().click();
  await expect(card(page).locator('input[type="date"]').first()).toHaveValue('2027-01-15');
  await page.keyboard.press('Escape');

  await page.locator('nav.lf-pane--list').click({ position: { x: 20, y: (await page.locator('nav.lf-pane--list').boundingBox())!.height - 10 } });
  await expect(page.locator('nav.lf-pane--list .lf-row--selected')).toHaveCount(0);
});

test('in a course flow a click on empty space or Esc clears the selection', async ({ browser }) => {
  const page = await logIn(browser, 'lf_teacher');
  const id = await courseId(page, 'LF-WELCOME');
  await page.goto(`/local/flow/flow.php?id=${id}`);
  const inspector = page.locator('.lf-pane--inspector');
  await page.locator('.lf-canvas .lf-card__body').nth(1).click();
  await page.keyboard.press('Escape');
  await expect(selectedCards(page)).toHaveCount(1);
  const spot = await emptySpot(page);
  await page.mouse.click(spot.x, spot.y);
  await expect(selectedCards(page)).toHaveCount(0);
  await expect(inspector.locator('#lf-inspector-title')).toHaveText('Course settings');

  await page.locator('nav.lf-pane--list .lf-row').nth(1).click();
  await page.keyboard.press('Escape');
  await page.keyboard.press('Escape');
  await expect(page.locator('nav.lf-pane--list .lf-row--selected')).toHaveCount(0);
});
