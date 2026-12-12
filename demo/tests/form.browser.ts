import { expect, test } from '@playwright/test';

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
