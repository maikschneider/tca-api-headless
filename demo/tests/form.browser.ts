import { expect, test } from '@playwright/test';
import type { HeadlessFormsCheckboxElement, HeadlessFormsStaticTextElement, PortableText, PortableTextBlock } from '../src/api/schema';
import { arm } from './faults';

// Form texts have no code blocks: their RTE presets don't edit any.
const textBlocks = (items: PortableText): PortableTextBlock[] => items.filter((item): item is PortableTextBlock => item._type === 'block');

// The application form (tt_content 1620) has the pages "About you", "Where you
// live" and "Your message". Keyboard and screen reader users land on what
// changed: the first invalid field, else the heading of a new page.
test('walks through the pages of a form with the focus on what changed', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1620"]');
  const step = form.locator('h3.step');
  await expect(step).toHaveText('About you');
  await expect(form.getByRole('button')).toHaveText(['Continue']);

  await form.getByRole('button', { name: 'Continue' }).click();
  await expect(form.getByLabel('Name')).toBeFocused();
  await expect(form.locator('.error')).toHaveText('This field is mandatory.');

  await form.getByLabel('Name').fill('Jane');
  await form.getByLabel('Name').press('Enter');
  await expect(step).toHaveText('Where you live');
  await expect(step).toBeFocused();
  await expect(form.getByRole('button')).toHaveText(['Go back', 'Continue']);

  // Back needs no valid values and keeps those of the earlier page.
  await form.getByRole('button', { name: 'Go back' }).click();
  await expect(step).toHaveText('About you');
  await expect(step).toBeFocused();
  await expect(form.getByLabel('Name')).toHaveValue('Jane');

  await form.getByRole('button', { name: 'Continue' }).click();
  await form.getByLabel('City').fill('Dresden');
  await form.getByRole('button', { name: 'Continue' }).click();
  await expect(step).toHaveText('Your message');
  await expect(step).toBeFocused();
  await expect(form.getByRole('button')).toHaveText(['Go back', 'Apply']);

  await form.getByLabel('Message').fill('Hello there');
  await form.getByRole('button', { name: 'Apply' }).click();
  await expect(form.locator('.completed')).toHaveText('Application received.');
  await expect(form.locator('.completed')).toBeFocused();
});

// The callback form (tt_content 1651): what is typed is sent as it is, so the
// server's errors are the only ones, also for a number the browser can't parse.
test('sends numbers as typed and the hidden value back', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1651"]');
  await expect(form.getByLabel('Phone *')).toHaveAttribute('type', 'tel');
  await expect(form.getByLabel('Website')).toHaveAttribute('type', 'url');
  await expect(form.locator('input[type="hidden"][name="source"]')).toHaveValue('newsletter');

  await form.getByLabel('Phone *').fill('+49 351 123456');
  await form.getByLabel('Amount').fill('1,5');
  await form.getByRole('button', { name: 'Submit' }).click();
  await expect(form.getByLabel('Amount')).toBeFocused();
  await expect(form.getByLabel('Amount')).toHaveValue('1,5');
  await expect(form.locator('.error')).toHaveText('You must enter a valid number. You must enter a valid number.');

  await form.getByLabel('Amount').fill('0');
  await form.getByRole('button', { name: 'Submit' }).click();
  await expect(form.locator('.completed')).toHaveText('We will call you back.');
});

// The preferences form (tt_content 1652): radio and checkbox groups are
// fieldsets named by their legend; every input of an invalid group refers to
// its error, and the first one gets the focus.
test('sends choices as options and lists with errors on their group', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1652"]');
  const interests = form.getByRole('group', { name: 'Interests' });
  // TYPO3 13 shows the markup of this label as text, TYPO3 14 renders it.
  const terms = form.getByRole('checkbox', { name: /^I accept the .*terms.* \*$/ });
  await expect(form.getByRole('group', { name: 'Contact me *' })).toBeVisible();

  await terms.check();
  await form.getByLabel('By phone').check();
  for (const interest of ['News', 'Events', 'Jobs']) {
    await interests.getByLabel(interest).check();
  }
  await form.getByLabel('Channels *').selectOption(['web', '10']);
  await form.getByRole('button', { name: 'Submit' }).click();

  const error = interests.locator('.error');
  await expect(error).toBeVisible();
  await expect(interests.getByLabel('News')).toBeFocused();
  for (const interest of ['News', 'Events', 'Jobs']) {
    await expect(interests.getByLabel(interest)).toHaveAttribute('aria-invalid', 'true');
    await expect(interests.getByLabel(interest)).toHaveAttribute('aria-describedby', (await error.getAttribute('id')) ?? '');
  }
  // The answers as they were sent.
  await expect(form.getByLabel('By phone')).toBeChecked();
  await expect(terms).toBeChecked();
  await expect(form.getByLabel('Send me the newsletter')).not.toBeChecked();
  await expect(form.getByLabel('Channels *')).toHaveValues(['web', '10']);

  await interests.getByLabel('Jobs').uncheck();
  await form.getByRole('button', { name: 'Submit' }).click();
  await expect(form.locator('.completed')).toHaveText('Your preferences are saved.');
});

// The shipping form (tt_content 1654): country selects send the code of the
// chosen country; a select without prompt starts on its first country.
test('sends the code of the chosen country', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1654"]');
  const country = form.getByLabel('Country *');
  await expect(country.locator('option').first()).toHaveText('Please choose');
  await expect(country.locator('option').nth(1)).toHaveText('Switzerland');
  await expect(form.getByLabel('Made in')).toHaveValue('AT');

  await form.getByRole('button', { name: 'Submit' }).click();
  await expect(country).toBeFocused();
  await expect(form.locator('.error')).toHaveText('This field is mandatory.');

  await country.selectOption({ label: 'Germany' });
  await expect(country).toHaveValue('DE');
  await form.getByRole('button', { name: 'Submit' }).click();
  await expect(form.locator('.completed')).toHaveText('We ship there.');
});

// The appointment form (tt_content 1656): a Date is the browser's date input,
// a DatePicker a text input written in its format.
test('sends dates as the date input and the format write them', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1656"]');
  const birthday = form.getByLabel('Birthday *');
  await expect(birthday).toHaveAttribute('type', 'date');
  await expect(birthday).toHaveAttribute('max', '2026-12-31');
  await expect(form.getByLabel('Visit *')).toHaveValue('2027-03-28');
  await expect(form.getByLabel('Pick-up *')).toHaveAttribute('placeholder', 'd.m.Y');
  await expect(form.getByLabel('Delivery')).toHaveValue('2027-01-15 10:30');

  await birthday.fill('2027-01-01');
  await form.getByLabel('Pick-up *').fill('15.06.2027');
  await form.getByRole('button', { name: 'Submit' }).click();
  await expect(birthday).toBeFocused();
  await expect(birthday).toHaveValue('2027-01-01');
  await expect(form.locator('.error')).toHaveText('Born by 2026-12-31 at the latest');

  await birthday.fill('1990-05-17');
  await form.getByLabel('Pick-up *').fill('31.02.2027');
  await form.getByRole('button', { name: 'Submit' }).click();
  // No such day: the server rejects the values before anything runs, the page stays without the old errors.
  await expect(form.locator('.notice')).toHaveText('Please check your entries: a value is not in the expected format.');
  await expect(form.locator('.notice')).toBeFocused();
  await expect(form.locator('.error')).toHaveCount(0);
  await expect(birthday).toHaveValue('1990-05-17');
  await expect(form.getByLabel('Pick-up *')).toHaveValue('31.02.2027');

  await form.getByLabel('Pick-up *').fill('15.06.2027');
  await form.getByRole('button', { name: 'Submit' }).click();
  await expect(form.locator('.completed')).toHaveText('See you then.');
});

// The account form (tt_content 1658): a password with its confirmation on the
// first page, a PIN on the second. Password inputs always start empty.
test('sends a password with its confirmation and never shows it again', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1658"]');
  const password = form.getByLabel('Password *', { exact: true });
  const confirmation = form.getByLabel('Repeat password *');
  await expect(password).toHaveAttribute('type', 'password');
  await expect(confirmation).toHaveAttribute('type', 'password');

  await form.getByLabel('Name *').fill('Jane');
  await password.fill('Corr3ct-Horse-Battery');
  await confirmation.fill('Another-Password');
  await form.getByRole('button').click();
  await expect(password).toBeFocused();
  await expect(form.locator('.error')).toHaveCount(1);
  await expect(password).toHaveValue('');
  await expect(form.getByLabel('Name *')).toHaveValue('Jane');

  await password.fill('Corr3ct-Horse-Battery');
  await confirmation.fill('Corr3ct-Horse-Battery');
  await form.getByRole('button').click();
  await expect(form.locator('h3.step')).toHaveText('PIN');
  await expect(form.getByLabel('PIN *')).toHaveAttribute('type', 'password');
  await form.getByLabel('PIN *').fill('S3cr3t-P1n!');
  await form.getByRole('button', { name: 'Submit' }).click();
  // Cores that no longer resolve the request in placeholders keep {request.arguments.pin} as it is.
  await expect(form.locator('.completed')).toHaveText(/^Account created for Jane\.(\{request\.arguments\.pin\})?$/);
});

// The registration form (tt_content 1628): two pages, then a summary page that
// lists the entries by their labels, without the PIN.
test('shows the entries on the summary page and edits them from there', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1628"]');
  const step = form.locator('h3.step');
  await form.getByLabel('Name *').fill('Jane');
  await form.getByLabel('By phone').check();
  await form.getByLabel('Events').check();
  await form.getByLabel('Country').selectOption({ label: 'Germany' });
  await form.getByLabel('PIN').fill('S3cr3t-P1n!');
  await form.getByRole('button', { name: 'Continue' }).click();
  await expect(step).toHaveText('Details');
  await form.getByLabel('Phone').fill('+49 351 123456');
  await form.getByRole('button', { name: 'Continue' }).click();

  await expect(step).toHaveText('Check your entries');
  await expect(step).toBeFocused();
  const summary = form.locator('.summary');
  await expect(summary.locator('dt')).toHaveText(['Name', 'Contact me', 'Interests', 'Country', 'Visit', 'Send me the newsletter', 'City', 'Phone', 'Message']);
  await expect(summary.locator('dd')).toHaveText(['Jane', 'By phone', 'Events', 'Germany', '–', '–', '–', '+49 351 123456', '–']);
  await expect(summary.locator('section h4')).toHaveText('Address');
  // Phone and Message follow the Address section but are not part of it.
  await expect(summary.locator('section dt')).toHaveText(['City']);
  await expect(summary).not.toContainText('S3cr3t-P1n!');
  await expect(form.getByRole('button')).toHaveText(['Edit', 'Send']);

  await form.getByRole('button', { name: 'Edit' }).click();
  await expect(step).toHaveText('Details');
  await form.getByLabel('Message').fill('Hello there');
  await form.getByRole('button', { name: 'Continue' }).click();
  await expect(summary.locator('dd').last()).toHaveText('Hello there');

  await form.getByRole('button', { name: 'Send' }).click();
  await expect(form.locator('.completed')).toHaveText('Registration received.');
});

// The newsletter form (tt_content 1666): StaticText and the rich Checkbox
// label are built from the Portable Text of the API alone. Its marks and links
// become elements; markup of the editor (TYPO3 13 sends it as text) stays
// text and never runs.
test('renders static text and rich labels from their Portable Text', async ({ page }) => {
  const begun = page.waitForResponse((response) => response.request().method() === 'GET' && response.url().includes('/_api/headless_forms/1666'));
  await page.goto('/form-probes');
  const [intro, consent] = (await (await begun).json()).definition.elements as [HeadlessFormsStaticTextElement, HeadlessFormsCheckboxElement];
  const form = page.locator('tca-form[data-uid="1666"]');
  const text = form.locator('.static-text');
  await expect(text.getByRole('heading', { name: intro.label })).toBeVisible();

  const label = form.locator('label', { has: page.getByText(textBlocks(consent.richLabel)[0].children[0].text) });
  for (const [container, blocks] of [[text, textBlocks(intro.text)], [label, textBlocks(consent.richLabel)]] as const) {
    const shown = await container.innerText();
    const spans = blocks.flatMap((block) => block.children.map((span) => ({ ...span, link: block.markDefs.find((link) => span.marks.includes(link._key)) })));
    for (const line of spans.flatMap((span) => span.text.split('\n'))) {
      expect(shown).toContain(line.trim());
    }
    for (const span of spans.filter((span) => span.link !== undefined)) {
      await expect(container.getByRole('link', { name: span.text })).toHaveAttribute('href', span.link?.href ?? '');
    }
    await expect(container.locator('a')).toHaveCount(spans.filter((span) => span.link !== undefined).length);
    await expect(container.locator('strong')).toHaveCount(spans.filter((span) => span.marks.includes('strong')).length);
    await expect(container.locator('em')).toHaveCount(spans.filter((span) => span.marks.includes('em')).length);
  }
  await expect(text.locator('ul ul li')).toHaveCount(textBlocks(intro.text).filter((block) => block.level === 2).length);
  await expect(form.locator('script, img')).toHaveCount(0);
  expect(await page.evaluate(() => 'injected' in window)).toBe(false);

  await form.getByRole('checkbox', { name: `${consent.label} *` }).check();
  await form.getByRole('button', { name: 'Submit' }).click();
  await expect(form.locator('.completed')).toHaveText('You are subscribed.');
});

// The callback request form (tt_content 1668): its ContentElement elements and
// its confirmation show content elements, built from their composed content;
// one the visitor may not see shows nothing.
test('shows the content elements of a form and its confirmation', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1668"]');
  const privacy = form.locator('.content-element', { has: page.getByRole('heading', { name: 'Privacy', exact: true }) });
  await expect(privacy).toContainText('We keep your data safe.');
  await expect(privacy.locator('strong')).toHaveText('safe');
  await expect(form.getByText('Not shown.')).toHaveCount(0);

  await form.getByLabel('Name').fill('Jane');
  await form.getByRole('button', { name: 'Submit' }).click();
  await expect(form.locator('.completed')).toHaveText('Request received.');
  await expect(form.locator('.content-element')).toHaveText(['ThanksThanks, we will call you back.']);
});

// The delivery form (tt_content 1684): the AcmeAddress element of the forms
// fixture, served by its element adapter, renders as one input per part; an
// error of a part sits at that input. Its CRM finisher answers a reference.
test('sends an address of an element adapter and shows the result of a finisher adapter', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1684"]');
  await form.getByLabel('Name').fill('Jane');
  await form.getByLabel('Street').fill('Hauptstraße 1');
  await form.getByLabel('Postal code').fill('1099');
  await form.getByLabel('City').fill('Dresden');
  await form.getByLabel('Country').selectOption('DE');
  // The first submission never arrives: the address survives the recovery.
  await arm('request');
  await form.getByRole('button', { name: 'next Page' }).click();
  await expect(form.locator('.notice')).toBeVisible();
  await expect(form.getByLabel('Street')).toHaveValue('Hauptstraße 1');
  await expect(form.getByLabel('Country')).toHaveValue('DE');

  await form.getByRole('button', { name: 'next Page' }).click();
  await expect(form.getByLabel('Postal code')).toBeFocused();
  await expect(form.locator('.error')).toHaveText('Enter a postal code of five digits.');

  await form.getByLabel('Postal code').fill('01099');
  await form.getByRole('button', { name: 'next Page' }).click();
  await expect(form.locator('.summary dd').nth(1)).toContainText('01099');
  await form.getByRole('button', { name: 'Submit' }).click();
  await expect(form.locator('.completed')).toHaveText('Shipping to Dresden');
  await expect(form.locator('.reference')).toHaveText('AcmeCrm: ACME-DRESDEN');
});

// The flash message form (tt_content 1720) answers its FlashMessage finisher's
// message; the rich confirmation form (1721) its messages as Portable Text.
test('shows flash messages and rich confirmation messages', async ({ page }) => {
  await page.goto('/form-probes');
  const flash = page.locator('tca-form[data-uid="1720"]');
  await flash.getByLabel('Name').fill('Jane');
  await flash.getByRole('button', { name: 'Submit' }).click();
  await expect(flash.locator('.completed')).toHaveText('Request received.');
  await expect(flash.locator('.flash-message.warning h4')).toHaveText('Saved for Jane');
  await expect(flash.locator('.flash-message.warning p')).toHaveText('Thanks, Jane.');

  const rich = page.locator('tca-form[data-uid="1721"]');
  await rich.getByLabel('Name').fill('Jane');
  const response = page.waitForResponse((candidate) => candidate.request().method() === 'POST' && candidate.url().includes('/_api/headless_forms'));
  await rich.getByRole('button', { name: 'Submit' }).click();
  const answer = await (await response).json();
  await expect(rich.locator('.completed p').last()).toHaveText('See you soon.', { useInnerText: true });
  // TYPO3 13 sends the message as plain text: the expectation follows the answer.
  if (JSON.stringify(answer.completion.message).includes('"strong"')) {
    await expect(rich.locator('.completed strong')).toHaveText('Jane');
    await expect(rich.getByRole('link', { name: 'contact' })).toHaveAttribute('href', /\/contact$/);
  }
  await expect(rich.locator('script')).toHaveCount(0);
});

// The upload form (tt_content 1696): new files go as parts of a multipart
// request, a file the field holds is shown by name and kept.
test('sends files and keeps those the field holds', async ({ page }) => {
  await page.goto('/form-probes');
  const form = page.locator('tca-form[data-uid="1696"]');
  await expect(form.getByLabel('Document *')).toHaveAttribute('accept', 'text/plain,application/pdf');

  await form.getByLabel('Document *').setInputFiles({ name: 'note.txt', mimeType: 'text/plain', buffer: Buffer.from('A text file.\n') });
  await form.getByRole('button', { name: 'Submit' }).click();
  await expect(form.getByLabel('Name *')).toBeFocused();
  await expect(form.locator('.uploads')).toHaveText('note.txt');

  // A replacement too large for the site leaves the held file in place.
  await form.getByLabel('Document *').setInputFiles({ name: 'large.txt', mimeType: 'text/plain', buffer: Buffer.alloc(10 * 1024 * 1024 + 1, 'a') });
  await form.getByRole('button', { name: 'Submit' }).click();
  await expect(form.locator('.notice')).toContainText('The file is too large');
  await expect(form.locator('.uploads')).toHaveText('note.txt');

  await form.getByLabel('Name *').fill('Jane');
  await form.getByRole('button', { name: 'Submit' }).click();
  await expect(form.locator('.completed')).toHaveText('Thanks Jane.');
});

// In free mode the French page lists its own form content element (1693):
// the form begins in the language of the page.
test('begins the form of a page in a free-mode language', async ({ page }) => {
  await page.goto('/fr/briques-de-formulaire');
  const form = page.locator('tca-form[data-uid="1693"]');

  await expect(form.locator('h3.step')).toHaveText('Feedback');
  await expect(form.getByLabel('Name')).toBeVisible();
  await expect(form.getByRole('button')).toHaveText(['Submit']);
});
