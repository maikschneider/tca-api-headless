import { expect, test } from '@playwright/test';

test('loads the player of online media only once the visitor asks for it', async ({ page }) => {
  const playerRequests: string[] = [];
  // Never load the provider's player in a test.
  await page.route(/youtube-nocookie\.com|player\.vimeo\.com/, (route) => {
    playerRequests.push(route.request().url());
    return route.fulfill({ status: 204 });
  });
  await page.goto('/content-types');

  await expect(page.getByRole('link', { name: 'Tour on YouTube' })).toHaveAttribute('href', 'https://www.youtube.com/watch?v=M7lc1UVf-VE');
  expect(playerRequests).toEqual([]);

  await page.getByRole('button', { name: 'Load the player of youtube' }).click();

  const player = page.locator('iframe[title="Tour on YouTube"]');
  await expect(player).toHaveAttribute('src', 'https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?autohide=1&controls=1');
  await expect(page.getByRole('button', { name: 'Load the player of youtube' })).toHaveCount(0);
  // The Vimeo player stays unloaded.
  await expect(page.getByRole('button', { name: 'Load the player of vimeo' })).toBeVisible();
  await expect.poll(() => playerRequests).toEqual(['https://www.youtube-nocookie.com/embed/M7lc1UVf-VE?autohide=1&controls=1']);
  const size = await player.boundingBox();
  expect(size?.width).toBeGreaterThanOrEqual(200);
  expect(size?.height).toBeGreaterThanOrEqual(200);
});
