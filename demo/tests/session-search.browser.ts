import { expect, test, type Page } from '@playwright/test';
import { readFileSync } from 'node:fs';

const fixture = readFileSync(new URL('../../Tests/Http/api.test.ts', import.meta.url), 'utf8');
const password = fixture.match(/browser\.login\('jane', '([^']+)', unknown\.loginToken, 200\)/)?.[1];
if (!password) throw new Error('The native-login fixture password is missing');

async function login(page: Page) {
  await page.goto('/account');
  await page.getByLabel('Username', { exact: true }).fill('jane');
  await page.getByLabel('Password', { exact: true }).fill(password!);
  const submitted = page.waitForResponse((response) => response.url().endsWith('/account') && response.request().method() === 'POST');
  await page.getByRole('button', { name: 'Log in', exact: true }).click();
  expect((await submitted).status()).toBe(303);
  await expect(page.getByRole('status')).toContainText('Jane Doe');
  const refreshed = await page.reload();
  expect(refreshed?.request().method()).toBe('GET');
  expect(refreshed?.headers()['cache-control']).toBe('private, no-store');
  await expect(page.getByRole('status')).toContainText('Jane Doe');
}

const members = ['/access/members', '/de/zugang/mitglieder'];

test('native login rejects a wrong password, opens protected EN/DE pages and logs out', async ({ page }) => {
  await page.goto('/account');
  await page.getByLabel('Username', { exact: true }).fill('jane');
  await page.getByLabel('Password', { exact: true }).fill('not-the-fixture-password');
  await page.getByRole('button', { name: 'Log in', exact: true }).click();
  await expect(page.getByRole('alert')).toHaveText('Login failed.');
  await expect(page.getByLabel('Password', { exact: true })).toHaveValue('');
  for (const path of members) {
    expect((await page.goto(path))?.status()).toBe(404);
  }
  await login(page);
  for (const path of members) {
    expect((await page.goto(path))?.status()).toBe(200);
    await expect(page.locator('main')).toContainText(/Members|Mitglieder/);
  }
  await page.goto('/account');
  await page.getByRole('button', { name: 'Log out', exact: true }).click();
  await expect(page.getByRole('status')).toHaveText('Not logged in.');
  for (const path of members) expect((await page.goto(path))?.status()).toBe(404);
});
