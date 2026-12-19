import { execFileSync } from 'node:child_process';
import { expect, test, type Locator, type Page } from '@playwright/test';
import type { HeadlessFormsCompleted } from '../src/api/schema';
import { uniqueName } from './faults';

function sql(query: string): string {
  return execFileSync('ddev', ['mysql', '-N', '-e', query], { encoding: 'utf8' }).trim();
}

function mailCount(subject: string): number {
  const query = encodeURIComponent(`subject:"${subject}"`);
  return JSON.parse(execFileSync('ddev', ['exec', 'curl', '-s', `http://127.0.0.1:8025/api/v1/search?query=${query}`], { encoding: 'utf8' })).messages_count;
}

async function submit(page: Page, form: Locator, button = 'Submit'): Promise<HeadlessFormsCompleted> {
  const response = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().endsWith('/_api/headless_forms'));
  await form.getByRole('button', { name: button, exact: true }).click();
  const answer = await response;
  expect(answer.status()).toBe(200);
  const completed = await answer.json() as HeadlessFormsCompleted;
  expect(completed.status).toBe('completed');
  return completed;
}

// The one mail with the subject: its recipients and the names of its attachments.
function mail(subject: string): { to: string[]; attachments: string[] } {
  const query = encodeURIComponent(`subject:"${subject}"`);
  const found = JSON.parse(execFileSync('ddev', ['exec', 'curl', '-s', `http://127.0.0.1:8025/api/v1/search?query=${query}`], { encoding: 'utf8' })) as { messages: { ID: string }[] };
  expect(found.messages).toHaveLength(1);
  const message = JSON.parse(execFileSync('ddev', ['exec', 'curl', '-s', `http://127.0.0.1:8025/api/v1/message/${found.messages[0].ID}`], { encoding: 'utf8' })) as { To: { Address: string }[]; Attachments: { FileName: string }[] };
  return { to: message.To.map((recipient) => recipient.Address), attachments: message.Attachments.map((attachment) => attachment.FileName).sort() };
}

// The paths of the files with the name below a folder of the DDEV project.
function filesNamed(folder: string, name: string): string[] {
  return execFileSync('ddev', ['exec', 'find', `/var/www/html/${folder}`, '-type', 'f', '-name', name], { encoding: 'utf8' }).trim().split('\n').filter((path) => path !== '');
}

const quarantine = 'var/form-quarantine';
const uploads = 'public/fileadmin/user_upload';

function textFile(name: string, contents = 'A text file.\n'): { name: string; mimeType: string; buffer: Buffer } {
  return { name, mimeType: 'text/plain', buffer: Buffer.from(contents) };
}

function typo3Major(): number {
  return Number(/TYPO3 CMS (\d+)\./.exec(execFileSync('ddev', ['exec', 'vendor/bin/typo3', '--version'], { encoding: 'utf8' }))?.[1]);
}

function counts(): string {
  return sql('SELECT (SELECT COUNT(*) FROM tx_tcaapiheadless_form_interaction), (SELECT COUNT(*) FROM tx_tcaapiheadless_form_attempt), (SELECT COUNT(*) FROM tx_formsfixture_submission), (SELECT COUNT(*) FROM fe_sessions)');
}

test('previews arbitrary pages with a real backend session without creating an interaction', async ({ page, context }) => {
  const denied = await page.goto('/form-preview?uid=1620&page=1');
  expect(denied?.status()).toBe(403);
  const cookie = execFileSync('ddev', ['be-session', 'admin'], { encoding: 'utf8' }).trim();
  expect(cookie.startsWith('be_typo_user=')).toBe(true);
  await context.addCookies([{ name: 'be_typo_user', value: cookie.slice('be_typo_user='.length), url: 'http://localhost:4321', httpOnly: true, sameSite: 'Lax' }]);
  const before = counts();
  const mailsBefore = mailCount('');
  const response = await page.goto('/form-preview?uid=1620&page=1');
  expect(response?.status()).toBe(200);
  expect(response?.headers()['cache-control']).toContain('no-store');
  await expect(page.getByRole('heading', { name: 'Where you live' })).toBeVisible();
  await expect(page.getByLabel('City')).toBeDisabled();
  await expect(page.locator('tca-form, form, input[type="hidden"], button[type="submit"]')).toHaveCount(0);
  await page.getByRole('link', { name: 'Page 3', exact: true }).click();
  await expect(page.getByRole('heading', { name: 'Your message' })).toBeVisible();
  await expect(page.getByLabel('Message')).toBeDisabled();
  expect(counts()).toBe(before);
  expect(mailCount('')).toBe(mailsBefore);
  expect((await context.cookies()).some((cookie) => cookie.name === 'fe_typo_user')).toBe(false);
});

test('conditional pages and fields follow the selected branch and retain the earlier answer', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1633"]');
  await form.getByLabel(/^Kind(?: \*)?$/).selectOption('company');
  await form.getByRole('button', { name: 'next Page', exact: true }).click();
  await expect(form.locator('h3.step')).toHaveText('Company');
  await form.getByLabel(/^Company(?: \*)?$/).fill('Reference company');
  await form.getByRole('button', { name: 'next Page', exact: true }).click();
  await expect(form.locator('h3.step')).toHaveText('Details');
  await expect(form.getByLabel('Nickname')).toHaveCount(0);
  await expect(form.getByLabel('Hobby')).toHaveCount(0);
  await form.getByRole('button', { name: 'previous Page', exact: true }).click();
  await expect(form.getByLabel(/^Company(?: \*)?$/)).toHaveValue('Reference company');
  await form.getByRole('button', { name: 'previous Page', exact: true }).click();
  await form.getByLabel(/^Kind(?: \*)?$/).selectOption('private');
  await form.getByRole('button', { name: 'next Page', exact: true }).click();
  await expect(form.locator('h3.step')).toHaveText('Details');
  await expect(form.getByLabel('Nickname')).toHaveValue('Anonymous');
  await expect(form.getByLabel('Hobby')).toBeVisible();
});

test('hook and event output reaches labels, placeholders, returned values and saved records', async ({ page }) => {
  const loaded = page.waitForResponse((response) => response.url().endsWith('/_api/headless_forms/1635'));
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1635"]');
  const name = uniqueName();
  expect((await (await loaded).json()).definition.label).toBe('Loaded');
  await form.getByLabel(/^Name(?: \*)?$/).fill(name.toLowerCase());
  await form.getByRole('button', { name: 'next Page', exact: true }).click();
  await expect(form.getByLabel('City')).toHaveAttribute('placeholder', 'Added');
  await form.getByRole('button', { name: 'previous Page', exact: true }).click();
  await expect(form.getByLabel(/^Name(?: \*)?$/)).toHaveValue(name.toUpperCase());
  await form.getByRole('button', { name: 'next Page', exact: true }).click();
  await form.getByLabel('City').fill('Dresden');
  const answer = await submit(page, form, 'Built');
  expect(answer.completion.results.map((result) => result.finisher)).toEqual(['SaveToDatabase', 'EmailToReceiver']);
  expect(sql(`SELECT topic FROM tx_formsfixture_submission WHERE name = '${name.toUpperCase()}'`)).toBe('Dresden');
});

for (const chain of [
  { uid: 1662, route: 'base', topic: 'base', prefix: 'Base', finishers: ['SaveToDatabase', 'Confirmation'] },
  { uid: 1662, route: 'variant', topic: 'variant', prefix: 'Variant', finishers: ['SaveToDatabase', 'EmailToReceiver', 'Confirmation'] },
  { uid: 1662, route: 'stored', topic: 'base', prefix: 'Base', finishers: ['SaveToDatabase', 'Confirmation'] },
  { uid: 1663, route: null, topic: 'prototype', prefix: 'Prototype', finishers: ['SaveToDatabase', 'Confirmation'] },
]) {
  test(`consumes the ${chain.topic} finisher chain for ${chain.route ?? 'prototype'} answers`, async ({ page }) => {
    await page.goto('/form-probes');
    const form = page.locator(`tca-form[data-uid="${chain.uid}"]`);
    const name = uniqueName();
    await form.getByLabel(/^Name(?: \*)?$/).fill(name);
    if (chain.route !== null) {
      await form.getByLabel('Route', { exact: true }).fill(chain.route);
    }
    const answer = await submit(page, form);
    expect(answer.completion.cancelled).toBe(false);
    expect(answer.completion.results.map((result) => result.finisher)).toEqual(chain.finishers);
    const saved = sql(`SELECT uid, topic FROM tx_formsfixture_submission WHERE name = '${name}'`).split('\t');
    expect(saved[1]).toBe(chain.topic);
    const message = `${chain.prefix} ${name}${chain.prefix === 'Base' ? '' : ` #${saved[0]}`}`;
    await expect(form.locator('.completed')).toHaveText(message);
    await expect(form.locator('.completed')).toBeFocused();
    if (chain.route === 'variant') {
      await expect.poll(() => mailCount(message)).toBe(1);
    }
  });
}

test('cancellation keeps the earlier confirmation and record but stops the mail and later confirmation', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1610"]');
  const name = uniqueName();
  await form.getByLabel(/^Name(?: \*)?$/).fill(name);
  const answer = await submit(page, form);
  expect(answer.completion.cancelled).toBe(true);
  expect(answer.completion.results.map((result) => result.finisher)).toEqual(['SaveToDatabase', 'Confirmation', 'Probe']);
  await expect(form.locator('.completed')).toHaveText(`Saved ${name}`);
  expect(sql(`SELECT COUNT(*) FROM tx_formsfixture_submission WHERE name = '${name}'`)).toBe('1');
  expect(mailCount(`Probe from ${name}`)).toBe(0);
});

test('Redirect returns its result, cancels the later mail and navigates to its real target', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1613"]');
  const name = uniqueName();
  await form.getByLabel(/^Name(?: \*)?$/).fill(name);
  let answer: HeadlessFormsCompleted | undefined;
  await page.route('**/_api/headless_forms', async (route) => {
    const response = await route.fetch();
    answer = await response.json() as HeadlessFormsCompleted;
    await route.fulfill({ response });
  });
  await form.getByRole('button', { name: 'Submit', exact: true }).click();
  await expect.poll(() => answer?.status).toBe('completed');
  expect(answer!.completion.cancelled).toBe(true);
  expect(answer!.completion.results).toEqual([{ finisher: 'Redirect' }]);
  expect(answer!.completion.navigation?.mode).toBe('replace');
  const target = new URL(answer!.completion.navigation!.url);
  await expect(page).toHaveURL(target.href);
  expect(mailCount(`Probe from ${name}`)).toBe(0);
});

test('Closure and FlashMessage results are consumed without treating them as confirmation markup', async ({ page }) => {
  await page.goto('/form-probes');
  const closure = page.locator('tca-form[data-uid="1722"]');
  await closure.getByLabel(/^Name(?: \*)?$/).fill(uniqueName());
  const closed = await submit(page, closure);
  expect(closed.completion.results).toEqual([{ finisher: 'Closure' }, { finisher: 'Confirmation' }]);
  await expect(closure.locator('.completed')).toHaveText('Closure ran.');
  const flash = page.locator('tca-form[data-uid="1720"]');
  await flash.getByLabel(/^Name(?: \*)?$/).fill('Jane');
  const flashed = await submit(page, flash);
  expect(flashed.completion.results).toEqual([
    { finisher: 'FlashMessage', result: { title: 'Saved for Jane', message: 'Thanks, Jane.', severity: 'warning' } },
    { finisher: 'Confirmation' },
  ]);
  await expect(flash.locator('.flash-message.warning')).toContainText('Saved for Jane');
  await expect(flash.locator('.flash-message.warning')).toContainText('Thanks, Jane.');
});

test('EmailToReceiver and EmailToSender each send their mail with the answer', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1649"]');
  const value = uniqueName();
  await form.getByLabel('A', { exact: true }).fill(value);
  const answer = await submit(page, form);
  expect(answer.completion.results).toEqual([{ finisher: 'EmailToReceiver' }, { finisher: 'EmailToSender' }]);
  await expect.poll(() => mailCount(`Receiver [${value}]`)).toBe(1);
  await expect.poll(() => mailCount(`Sender [${value}]`)).toBe(1);
  expect(mail(`Receiver [${value}]`).to).toEqual(['owner@example.com']);
  expect(mail(`Sender [${value}]`).to).toEqual(['sender@example.com']);
});

// The application form (tt_content 1697): a document on its first page; the
// scanner of the forms fixture rejects files with the EICAR test signature.
test('a rejected upload takes no effect; the finishers use a clean one and DeleteUploads removes it', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1697"]');
  const name = uniqueName();
  const id = name.slice(-8);
  const toSummary = async (file: string, contents?: string): Promise<void> => {
    await form.getByLabel(/^Document(?: \*)?$/).setInputFiles(textFile(file, contents));
    await form.getByRole('button', { name: 'next Page', exact: true }).click();
    await expect(form.locator('h3.step')).toHaveText('About you');
    await form.getByLabel(/^Name(?: \*)?$/).fill(name);
    await form.getByRole('button', { name: 'next Page', exact: true }).click();
    await expect(form.locator('h3.step')).toHaveText('Summary');
    await expect(form.locator('.summary')).toContainText(file);
  };

  await toSummary(`infected-${id}.txt`, 'EICAR-STANDARD-ANTIVIRUS-TEST-FILE\n');
  const rejected = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().endsWith('/_api/headless_forms'));
  await form.getByRole('button', { name: 'Submit', exact: true }).click();
  expect((await rejected).status()).toBe(422);
  await expect(form.locator('h3.step')).toHaveText('Document');
  await expect(form).toContainText('Malware found in document.');
  expect(filesNamed(quarantine, `infected-${id}.txt`)).toHaveLength(1);
  expect(filesNamed(uploads, `infected-${id}.txt`)).toEqual([]);
  expect(sql(`SELECT COUNT(*) FROM tx_formsfixture_submission WHERE name = '${name}'`)).toBe('0');
  expect(mailCount(`Application from ${name}`)).toBe(0);

  await toSummary(`clean-${id}.txt`);
  const answer = await submit(page, form);
  expect(answer.completion.results.map((result) => result.finisher)).toEqual(['SaveToDatabase', 'EmailToReceiver', 'DeleteUploads', 'Confirmation']);
  await expect(form.locator('.completed')).toHaveText('Application received.');
  expect(sql(`SELECT message FROM tx_formsfixture_submission WHERE name = '${name}'`)).toMatch(new RegExp(`^1:/user_upload/form_[0-9a-f]+/clean-${id}\\.txt$`));
  await expect.poll(() => mailCount(`Application from ${name}`)).toBe(1);
  expect(mail(`Application from ${name}`)).toEqual({ to: ['owner@example.com'], attachments: [`clean-${id}.txt`] });
  expect(filesNamed(uploads, `clean-${id}.txt`)).toEqual([]);
  expect(filesNamed(quarantine, `*-${id}.txt`)).toEqual([]);
});

// The files form (tt_content 1698): documents the visitor may remove, at most
// two, and an appendix that keeps its files. TYPO3 13 takes one file per
// field, its Count validator none.
test('fields of several files keep, add and remove files; TYPO3 13 takes one', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1698"]');
  const id = uniqueName().slice(-8);
  const documents = form.getByLabel(/^Documents(?: \*)?$/);
  const appendix = form.getByLabel('Appendix', { exact: true });
  const released = (): string[] => filesNamed(uploads, `*-${id}.txt`).map((path) => path.split('/').pop() ?? '').sort();
  if (typo3Major() < 14) {
    await expect(documents).not.toHaveAttribute('multiple');
    await documents.setInputFiles(textFile(`one-${id}.txt`));
    await appendix.setInputFiles(textFile(`appendix-${id}.txt`));
    const refused = page.waitForResponse((response) => response.request().method() === 'POST' && response.url().endsWith('/_api/headless_forms'));
    await form.getByRole('button', { name: 'next Page', exact: true }).click();
    const answer = await (await refused).json() as { fieldErrors: { path: string[]; code: string }[] };
    expect(answer.fieldErrors.map((error) => [error.path, error.code])).toEqual([[['documents'], '1475002976']]);
    await expect(form.locator('h3.step')).toHaveText('Probe');
    await expect(form).toContainText('You must enter a countable subject.');
    expect(released()).toEqual([]);
    return;
  }
  await expect(documents).toHaveAttribute('multiple');
  await documents.setInputFiles([textFile(`one-${id}.txt`), textFile(`two-${id}.txt`)]);
  await appendix.setInputFiles(textFile(`appendix-${id}.txt`));
  await form.getByRole('button', { name: 'next Page', exact: true }).click();
  await expect(form.locator('h3.step')).toHaveText('Summary');
  await form.getByRole('button', { name: 'previous Page', exact: true }).click();
  await expect(form.getByRole('checkbox', { name: `one-${id}.txt` })).toBeChecked();
  await expect(form.getByRole('checkbox', { name: `two-${id}.txt` })).toBeChecked();
  // The appendix may not lose its files: listed without a checkbox.
  await expect(form.getByRole('checkbox', { name: `appendix-${id}.txt` })).toHaveCount(0);
  await expect(form.locator('.uploads').last()).toHaveText(`appendix-${id}.txt`);

  await documents.setInputFiles(textFile(`three-${id}.txt`));
  await form.getByRole('button', { name: 'next Page', exact: true }).click();
  await expect(form.locator('.error')).toHaveCount(1);
  await form.getByRole('checkbox', { name: `one-${id}.txt` }).uncheck();
  await form.getByRole('button', { name: 'next Page', exact: true }).click();
  await expect(form.locator('h3.step')).toHaveText('Summary');
  await expect(form.locator('.summary')).toContainText(`two-${id}.txt`);
  await expect(form.locator('.summary')).toContainText(`three-${id}.txt`);
  await expect(form.locator('.summary')).not.toContainText(`one-${id}.txt`);

  await submit(page, form);
  await expect(form.locator('.completed')).toHaveText('Files received.');
  expect(released()).toEqual([`appendix-${id}.txt`, `three-${id}.txt`, `two-${id}.txt`]);
  expect(filesNamed(quarantine, `*-${id}.txt`)).toEqual([]);
});

// The overrides probe (tt_content 1727): its name label by TypoScript, which
// only TYPO3 13 reads for forms, its email label by AfterFormDefinitionLoadedEvent,
// its city label by a label override of core.
test('definition and label overrides reach the rendered form and its answer', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1727"]');
  const name = form.getByLabel(typo3Major() < 14 ? /^Full name(?: \*)?$/ : /^Name(?: \*)?$/);
  await expect(name).toBeVisible();
  await expect(form.getByLabel('Email address', { exact: true })).toBeVisible();
  await expect(form.getByLabel('Town or city', { exact: true })).toBeVisible();
  await form.getByRole('button', { name: 'Submit', exact: true }).click();
  await expect(form.locator('.error')).toHaveCount(1);
  await expect(form.getByLabel('Email address', { exact: true })).toBeVisible();
  await expect(form.getByLabel('Town or city', { exact: true })).toBeVisible();
  await name.fill('Jane');
  await submit(page, form);
  await expect(form.locator('.completed')).toHaveText('Thanks Jane.');
});
