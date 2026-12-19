import { test, expect, type Page } from '@playwright/test';
import { readFile } from 'node:fs/promises';
import { resolve } from 'node:path';

// Every menu entry must take a real click: the hero heading and other
// positioned content below the masthead must never cover the open panel.
const root = resolve(process.env.WEBSITE_DIST ?? 'dist');
const manifest = JSON.parse(await readFile(root + '/routes.json', 'utf8')) as { routes: { output: string; site: string; uid: number; language: string }[] };
const pick = (site: string, uid: number, language: string) => manifest.routes.find((route) => route.site === site && route.uid === uid && route.language === language)!.output;
const pages = [pick('website', 2000, 'en'), pick('website', 2000, 'de'), pick('kettenblatt', 3000, 'en')];
const widths = [320, 390, 768, 1024];
const mobile = (width: number) => width <= 832;

const menuLinks = async (page: Page, width: number) => {
  if (!mobile(width)) return page.locator('.nav-bar a');
  await page.locator('.nav-menu > summary').click();
  return page.locator('.nav-panel a');
};

for (const path of pages) {
  for (const width of widths) {
    test(`every menu entry takes a click at ${width}px: ${path}`, async ({ page }) => {
      await page.setViewportSize({ width, height: 844 });
      await page.goto(path);
      const count = await (await menuLinks(page, width)).count();
      expect(count).toBeGreaterThan(2);
      for (let index = 0; index < count; index++) {
        await page.goto(path);
        const link = (await menuLinks(page, width)).nth(index);
        const href = await link.getAttribute('href');
        await link.click({ timeout: 2000 });
        await expect(page).toHaveURL(new URL(href!, page.url()).href);
      }
    });
  }
}

test.describe('with JS', () => {
  test.use({ javaScriptEnabled: true, viewport: { width: 390, height: 844 } });

  test('Escape closes the open mobile menu and returns focus to its toggle', async ({ page }) => {
    await page.goto(pages[0]);
    const summary = page.locator('.nav-menu > summary');
    await summary.focus();
    await page.keyboard.press('Enter');
    await expect(page.locator('.nav-menu')).toHaveAttribute('open', '');
    await page.keyboard.press('Tab');
    await expect(page.locator('.nav-panel a').first()).toBeFocused();
    await page.keyboard.press('Escape');
    await expect(page.locator('.nav-menu')).not.toHaveAttribute('open', '');
    await expect(summary).toBeFocused();
  });

  test('the mobile menu closes when focus moves past it, so it never hides the focused element', async ({ page }) => {
    await page.goto(pages[0]);
    await page.locator('.nav-menu > summary').click();
    await page.locator('.nav-panel a').last().focus();
    await page.keyboard.press('Tab');
    await expect(page.locator('.nav-menu')).not.toHaveAttribute('open', '');
    const focused = await page.evaluate(() => {
      const element = document.activeElement!;
      const box = element.getBoundingClientRect();
      return element === document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2) || element.contains(document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2));
    });
    expect(focused).toBeTruthy();
  });
});
