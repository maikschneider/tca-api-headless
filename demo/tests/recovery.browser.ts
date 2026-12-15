import { expect, test } from '@playwright/test';
import { arm, effects, forwarded, proxy, submissions, uniqueName } from './faults';

// What the page sends: JSON needs a preflight, which TYPO3 answers for the
// allowed origin only; multipart is a "simple" request any page may send.
type Kind = 'json' | 'multipart';

// The demo talks to TYPO3 across origins: its forms begin and submit
// interactions from the browser. TYPO3 answers the site's allowed origin
// (http://localhost:4321) with CORS headers; any other origin, here the same
// demo at http://denied.localhost:4321, may neither read an answer nor submit.
test('lets only the allowed origin use the forms', async ({ page }) => {
  const begun = page.waitForResponse((response) => response.url() === `${proxy}/_api/headless_forms/1600`);
  await page.goto('/contact');
  expect((await begun).headers()['access-control-allow-origin']).toBe('http://localhost:4321');
  await expect(page.getByLabel('Your name *')).toBeVisible();

  // A complete submission of the contact form, sent by the page as fetch() does it.
  const interaction = (await (await fetch(`${proxy}/_api/headless_forms/1600`)).json()) as { state: string; revision: number; definition: { honeypot: string | null } };
  const name = uniqueName();
  const send = (kind: Kind) =>
    page.evaluate(
      async ({ url, kind, body }) => {
        const multipart = new FormData();
        multipart.append('payload', JSON.stringify(body));
        const init = kind === 'json' ? { headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) } : { body: multipart };
        try {
          const response = await fetch(url, { method: 'POST', ...init });
          return `${response.status} ${((await response.json()) as { status: string }).status}`;
        } catch (error) {
          return error instanceof TypeError ? 'blocked' : String(error);
        }
      },
      {
        url: `${proxy}/_api/headless_forms`,
        kind,
        body: {
          protocolVersion: 1,
          form: 1600,
          state: interaction.state,
          expectedRevision: interaction.revision,
          action: 'submit',
          requestId: crypto.randomUUID(),
          values: { name, email: 'jane@example.com', topic: 'sales', message: 'Hello there', ...(interaction.definition.honeypot === null ? {} : { [interaction.definition.honeypot]: '' }) },
        },
      },
    );

  await page.goto('http://denied.localhost:4321/contact');
  await expect(page.locator('tca-form')).toHaveText('The form is not available.');
  await arm();
  // The browser never sends the JSON request; TYPO3 refuses the multipart one before anything runs.
  expect(await send('json')).toBe('blocked');
  expect(await send('multipart')).toBe('blocked');
  const denied = (await forwarded()).map((request) => [request.method, request.origin, request.status, JSON.parse(request.answer || '{}').code ?? null]);
  expect(denied).toEqual([
    ['OPTIONS', 'http://denied.localhost:4321', 204, null],
    ['POST', 'http://denied.localhost:4321', 403, 'origin_not_allowed'],
  ]);
  expect(await effects(name)).toEqual({ records: 0, mails: 0 });

  // The same submission from the allowed origin runs.
  await page.goto('/contact');
  expect(await send('multipart')).toBe('200 completed');
  expect(await effects(name)).toEqual({ records: 1, mails: 1 });
});

// The contact form (tt_content 1600) stores a record and sends a mail. When
// the answer of its submission is lost after TYPO3 ran it, the form asks
// where the interaction stands instead of sending it again: the visitor sees
// the result, the record and the mail exist once. Keyboard only.
test('shows the result of a submission whose answer was lost and runs it once', async ({ page }) => {
  await page.goto('/contact');
  const form = page.locator('tca-form[data-uid="1600"]');
  const name = uniqueName();
  await form.getByLabel('Your name *').focus();
  await page.keyboard.press('Enter');
  await expect(form.getByLabel('Your name *')).toBeFocused();
  await expect(form.getByLabel('Your name *')).toHaveAttribute('aria-invalid', 'true');

  await page.keyboard.type(name);
  await page.keyboard.press('Tab');
  await page.keyboard.type('jane@example.com');
  await page.keyboard.press('Tab');
  await page.keyboard.press('ArrowDown');
  await expect(form.getByLabel('Topic *')).toHaveValue('sales');
  await page.keyboard.press('Tab');
  await page.keyboard.type('Hello there');
  await page.keyboard.press('Tab');
  await expect(form.getByRole('button', { name: 'Send' })).toBeFocused();
  await arm('response');
  await page.keyboard.press('Enter');

  await expect(form.locator('.completed')).toHaveText('Thank you for your message.');
  await expect(form.locator('.completed')).toBeFocused();
  expect(await submissions()).toEqual(['submit', 'resume']);
  expect(await effects(name)).toEqual({ records: 1, mails: 1 });
});

// The German contact form at /de/kontakt, with the demo's German notices.
test.describe('in German', () => {
  async function fill(page: import('@playwright/test').Page, name: string) {
    await page.goto('/de/kontakt');
    const form = page.locator('tca-form[data-uid="1600"]');
    await form.getByLabel('Ihr Name *').fill(name);
    await form.getByLabel('Email *').fill('jane@example.com');
    await form.getByLabel('Topic *').selectOption({ label: 'Kundendienst' });

    return form;
  }

  // A submission that never reached TYPO3 is sent again, with the values kept.
  test('sends a submission again that never arrived', async ({ page }) => {
    const name = uniqueName();
    const form = await fill(page, name);
    await arm('request');
    await form.getByRole('button', { name: 'Absenden' }).press('Enter');

    const notice = form.locator('.notice');
    await expect(notice).toHaveText('Die Verbindung wurde unterbrochen. Bitte senden Sie das Formular erneut.');
    await expect(notice).toBeFocused();
    await expect(form.getByLabel('Ihr Name *')).toHaveValue(name);
    await expect(form.getByLabel('Topic *')).toHaveValue('support');
    expect(await submissions()).toEqual(['resume']);
    expect(await effects(name)).toEqual({ records: 0, mails: 0 });

    // From the notice through the fields to the button.
    for (let field = 0; field < 5; field++) {
      await page.keyboard.press('Tab');
    }
    await expect(form.getByRole('button', { name: 'Absenden' })).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(form.locator('.completed')).toBeFocused();
    expect(await effects(name)).toEqual({ records: 1, mails: 1 });
  });

  // When the answer and the question where the submission stands are both
  // lost, the form never offers to send again, only to check again.
  test('checks again for a submission whose answers were lost', async ({ page }) => {
    const name = uniqueName();
    const form = await fill(page, name);
    await arm('response', 'response');
    await form.getByRole('button', { name: 'Absenden' }).press('Enter');

    const pending = form.locator('.notice');
    await expect(pending).toHaveText('Ihre Nachricht wird noch verarbeitet. Bitte senden Sie sie nicht erneut.');
    await expect(pending).toBeFocused();
    await expect(form.getByRole('button')).toHaveText(['Erneut prüfen']);
    expect(await effects(name)).toEqual({ records: 1, mails: 1 });

    await page.keyboard.press('Tab');
    await expect(form.getByRole('button', { name: 'Erneut prüfen' })).toBeFocused();
    await page.keyboard.press('Enter');
    await expect(form.locator('.completed')).toBeFocused();
    expect(await submissions()).toEqual(['submit', 'resume', 'resume']);
    expect(await effects(name)).toEqual({ records: 1, mails: 1 });
  });
});
