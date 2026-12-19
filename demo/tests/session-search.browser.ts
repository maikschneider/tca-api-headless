import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { readFileSync, writeFileSync } from 'node:fs';
import { expect, test, type Page } from '@playwright/test';

const fixture = readFileSync(new URL('../../Tests/Http/api.test.ts', import.meta.url), 'utf8');
const password = fixture.match(/browser\.login\('jane', '([^']+)', unknown\.loginToken, 200\)/)?.[1];
if (!password) throw new Error('The native-login fixture password is missing');

function ddev(...command: string[]): string {
  return execFileSync('ddev', command, { encoding: 'utf8' }).trim();
}

async function login(page: Page, secret = password!) {
  await page.goto('/account');
  await page.getByLabel('Username', { exact: true }).fill('jane');
  await page.getByLabel('Password', { exact: true }).fill(secret);
  const submitted = page.waitForResponse((response) => response.url().endsWith('/account') && response.request().method() === 'POST');
  await page.getByRole('button', { name: 'Log in', exact: true }).click();
  expect((await submitted).status()).toBe(303);
  await expect(page.getByRole('status')).toContainText('Jane Doe');
  const refreshed = await page.reload();
  expect(refreshed?.request().method()).toBe('GET');
  expect(refreshed?.headers()['cache-control']).toBe('private, no-store');
  await expect(page.getByRole('status')).toContainText('Jane Doe');
}

async function logout(page: Page) {
  await page.goto('/account');
  await page.getByRole('button', { name: 'Log out', exact: true }).click();
  await expect(page.getByRole('status')).toHaveText('Not logged in.');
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
  await logout(page);
  for (const path of members) expect((await page.goto(path))?.status()).toBe(404);
});

// Mailpit of DDEV gets felogin's recovery mail through sendmail.
function recoveryMails(): string[] {
  const query = encodeURIComponent('to:jane@example.com');
  const found = JSON.parse(ddev('exec', 'curl', '-s', `http://127.0.0.1:8025/api/v1/search?query=${query}`)) as { messages: { ID: string }[] };

  return found.messages.map((message) => message.ID);
}

async function newRecoveryLink(known: string[]): Promise<URL> {
  let id: string | undefined;
  await expect.poll(() => (id = recoveryMails().find((candidate) => !known.includes(candidate))), { timeout: 15000 }).toBeDefined();
  const text = (JSON.parse(ddev('exec', 'curl', '-s', `http://127.0.0.1:8025/api/v1/message/${id}`)) as { Text: string }).Text;
  const link = text.match(/https?:\/\/\S+[?&]hash=\S+/)?.[0];
  // Never print the link: its hash sets the password.
  expect(link !== undefined, 'the recovery mail contains the reset link').toBe(true);

  return new URL(link!);
}

// The site's frontend base is the demo during the recovery journey only: then
// felogin's mail links to the demo's reset page. Every other check, also of
// Tests/Http, asserts the URLs of the site without one.
const siteSettings = new URL('../../config/sites/main/settings.yaml', import.meta.url);

function setSiteSettings(yaml: string) {
  writeFileSync(siteSettings, yaml);
  ddev('exec', 'vendor/bin/typo3', 'cache:flush', '--group', 'system');
}

test('password recovery mails a reset link, applies the policy, changes the password and ends an existing session', async ({ page, browser, baseURL }) => {
  // Two cache flushes, the random delay of the recovery request and the mail delivery.
  test.setTimeout(60000);
  const stored = ddev('mysql', '-N', '-e', 'SELECT password FROM fe_users WHERE uid = 10');
  const settings = readFileSync(siteSettings, 'utf8');
  const signedIn = await (await browser.newContext()).newPage();
  try {
    setSiteSettings(settings.replace(/^tca_api_headless:\n/m, `tca_api_headless:\n  frontendBase: '${baseURL}/'\n`));
    await login(signedIn);

    await page.goto('/account');
    await page.getByRole('link', { name: 'Forgot your password?', exact: true }).click();
    const known = recoveryMails();
    await page.getByLabel('Username or email address', { exact: true }).fill('jane');
    await page.getByRole('button', { name: 'Send link', exact: true }).click();
    await expect(page.getByRole('status')).toHaveText('If the account exists, a link to set a new password is on its way.');

    const link = await newRecoveryLink(known);
    expect(link.origin).toBe(baseURL);
    expect(link.pathname).toBe('/reset-password');
    const reset = await page.goto(link.href);
    expect(reset?.status()).toBe(200);
    expect(reset?.headers()['cache-control']).toBe('private, no-store');
    await expect(page.locator('#requirements')).not.toBeEmpty();

    await page.getByLabel('New password', { exact: true }).fill('short');
    await page.getByRole('button', { name: 'Change password', exact: true }).click();
    await expect(page.getByRole('alert')).not.toBeEmpty();
    const changed = `Reset-${randomBytes(6).toString('hex')}-9aZ!`;
    await page.getByLabel('New password', { exact: true }).fill(changed);
    await page.getByRole('button', { name: 'Change password', exact: true }).click();
    await expect(page.getByRole('status')).toHaveText('Your password has been changed.');
    expect(new URL(page.url()).searchParams.has('hash')).toBe(false);

    expect((await page.goto(link.href))?.status()).toBe(400);
    await expect(page.getByRole('alert')).toHaveText('This link is invalid or has expired.');

    await signedIn.goto('/account');
    await expect(signedIn.getByRole('status')).toHaveText('Not logged in.');
    for (const path of members) expect((await signedIn.goto(path))?.status()).toBe(404);

    await page.goto('/account');
    await page.getByLabel('Username', { exact: true }).fill('jane');
    await page.getByLabel('Password', { exact: true }).fill(password!);
    await page.getByRole('button', { name: 'Log in', exact: true }).click();
    await expect(page.getByRole('alert')).toHaveText('Login failed.');
    await login(page, changed);
    await logout(page);
  } finally {
    try {
      setSiteSettings(settings);
    } finally {
      // The fixture password doesn't meet the password policy, so only the database can restore it for later runs.
      ddev('mysql', '-e', `UPDATE fe_users SET password = '${stored}' WHERE uid = 10`);
      await signedIn.context().close();
    }
  }
});

async function search(page: Page, path: string, words: string) {
  await page.goto(path);
  await page.getByRole('searchbox').fill(words);
  await page.getByRole('searchbox').press('Enter');
  await page.waitForURL((url) => url.searchParams.get('q') === words);
}

// The index of `ddev index-search`: the fixture pages below Products and Service.
test('searches the index of indexed_search with result pages, languages and access', async ({ page }) => {
  await search(page, '/search', 'bicycle');
  await expect(page.getByRole('status')).toHaveText('4 results');
  const results = page.locator('main ol > li');
  await expect(results).toHaveCount(3);
  await expect(results.first().locator('mark').first()).toHaveText(/^bicycle$/i);
  await expect(page.getByRole('link', { name: 'Previous', exact: true })).toHaveCount(0);
  await page.getByRole('link', { name: 'Next', exact: true }).click();
  await expect(results).toHaveCount(1);
  await expect(page.getByRole('status')).toHaveText('4 results');
  await expect(page.getByRole('link', { name: 'Next', exact: true })).toHaveCount(0);
  await page.getByRole('link', { name: 'Previous', exact: true }).click();
  await expect(results).toHaveCount(3);
  await expect(page.locator('main')).not.toContainText('Member deals');
  await page.getByRole('link', { name: 'Bicycles', exact: true }).click();
  await expect(page).toHaveURL(/\/products\/bicycles$/);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Bicycles');

  expect((await page.goto('/search?q=bicycle&page=first'))?.status()).toBe(400);
  await expect(page.getByRole('alert')).toHaveText('The search could not be run.');

  await search(page, '/de/search', 'fahrrad');
  await expect(page.getByRole('status')).toHaveText('1 Treffer');
  await page.getByRole('link', { name: 'Fahrräder', exact: true }).click();
  await expect(page).toHaveURL(/\/de\/fahrraeder$/);
  await expect(page.getByRole('heading', { level: 1 })).toHaveText('Fahrräder');

  await search(page, '/search', 'deals');
  await expect(page.getByRole('status')).toHaveText('0 results');
  await login(page);
  await search(page, '/search', 'deals');
  await expect(page.getByRole('status')).toHaveText('1 result');
  await expect(page.getByRole('link', { name: 'Member deals', exact: true })).toBeVisible();
  await search(page, '/search', 'bicycle');
  await expect(page.getByRole('status')).toHaveText('5 results');
  await logout(page);
  await search(page, '/search', 'deals');
  await expect(page.getByRole('status')).toHaveText('0 results');
});
