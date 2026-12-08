import { chromium } from 'playwright';

const browser = await chromium.launch({ headless: true, args: ['--no-sandbox'] });
const page = await browser.newPage({ viewport: { width: 1440, height: 1600 } });
const pageErrors = [];
page.on('pageerror', error => pageErrors.push(error.message));

try {
  await page.goto('http://localhost:8888/wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await page.click('#wp-submit');
  await page.waitForURL('**/wp-admin/**');

  await page.goto('http://localhost:8888/wp-admin/admin.php?page=ua-forms');
  await page.locator('#uaf-fields').waitFor();
  const paletteTypes = await page.locator('.uaf-palette-item').evaluateAll(items => items.map(item => item.dataset.type));
  if (!paletteTypes.includes('pagebreak')) throw new Error('The free page break field is missing from the palette.');
  if (paletteTypes[paletteTypes.length - 1] !== 'subscription') throw new Error('The subscription field is not last in the palette.');
  await page.locator('.uaf-palette-item[data-type="heading"] .uaf-palette-help').waitFor();
  await page.locator('.uaf-palette-item[data-type="divider"] .uaf-palette-help').waitFor();
  await page.locator('.uaf-block').first().locator('.uaf-block-cells-count').selectOption('2');
  await page.locator('.uaf-palette-item[data-type="text"]').click();
  await page.locator('.uaf-palette-item[data-type="email"]').click();
  const firstCellCount = await page.locator('.uaf-block').first().locator('.uaf-cell-canvas[data-cell="0"] .uaf-field-card').count();
  const secondCellCount = await page.locator('.uaf-block').first().locator('.uaf-cell-canvas[data-cell="1"] .uaf-field-card').count();
  if (firstCellCount !== 1 || secondCellCount !== 1) {
    throw new Error('Clicked fields were not placed in the first free cells.');
  }

  const firstBlock = page.locator('.uaf-block').first();
  await firstBlock.locator('.uaf-block-cells-count').selectOption('4');
  if (await page.locator('.uaf-block').first().locator('.uaf-cell-canvas').count() !== 4) {
    throw new Error('A block did not render all four configured cells.');
  }
  await page.locator('.uaf-block').first().locator('.uaf-block-cells-count').selectOption('2');
  await page.locator('.uaf-block').first().locator('.uaf-block-ratio').selectOption('33/67');
  if (await page.locator('.uaf-block').first().locator('.uaf-block-ratio').inputValue() !== '33/67') {
    throw new Error('The two-cell 33/67 width ratio was not retained.');
  }

  await page.locator('.uaf-block').first().locator('.uaf-field-card').first().locator('.uaf-field-edit').click();
  await page.locator('#uaf-prop-label').fill('Full name');
  await page.locator('#uaf-prop-placeholder').fill('Enter full name');
  await page.locator('#uaf-prop-required').check();
  const emailCard = page.locator('.uaf-block').first().locator('.uaf-field-card').filter({ hasText: 'Email' }).first();
  await emailCard.locator('.uaf-field-duplicate').click();
  if (await page.locator('.uaf-block').first().locator('.uaf-field-card').count() !== 3) {
    throw new Error('Duplicating a field did not create a separate field.');
  }
  await page.locator('.uaf-block').first().locator('.uaf-field-card').last().locator('.uaf-field-delete').click();
  if (await page.locator('.uaf-block').first().locator('.uaf-field-card').count() !== 2) {
    throw new Error('Deleting a duplicated field did not remove only that field.');
  }

  await page.locator('#uaf-add-block').click();
  await page.locator('.uaf-block').nth(1).locator('.uaf-block-duplicate').click();
  const duplicateBlockId = await page.locator('.uaf-block').nth(2).getAttribute('data-block-id');
  await page.locator('.uaf-block[data-block-id="' + duplicateBlockId + '"] .uaf-block-up').click();
  const reorderedBlockIds = await page.locator('.uaf-block').evaluateAll(blocks => blocks.map(block => block.dataset.blockId));
  if (reorderedBlockIds[1] !== duplicateBlockId) {
    throw new Error('Moving a block up did not change the block order.');
  }
  await page.locator('.uaf-block[data-block-id="' + duplicateBlockId + '"] .uaf-block-delete').click();
  if (await page.locator('.uaf-block').count() !== 2) {
    throw new Error('Deleting a duplicated block did not restore the original block count.');
  }
  const blockIds = await page.locator('.uaf-block').evaluateAll(blocks => blocks.map(block => block.dataset.blockId));
  const firstBlockId = blockIds[0];
  const secondBlockId = blockIds[1];

  const dragPalette = async (source, target) => {
    await source.scrollIntoViewIfNeeded();
    await target.scrollIntoViewIfNeeded();
    await source.dragTo(target);
  };
  const dragField = async (source, target) => {
    await source.scrollIntoViewIfNeeded();
    await target.scrollIntoViewIfNeeded();
    const from = await source.boundingBox();
    const to = await target.boundingBox();
    if (!from || !to) throw new Error('Field drag source or target is not visible.');
    await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
    await page.mouse.down();
    await page.mouse.move(to.x + to.width / 2, to.y + to.height / 2, { steps: 16 });
    await page.mouse.up();
  };

  await dragPalette(
    page.locator('.uaf-palette-item[data-type="phone"]'),
    page.locator('.uaf-block[data-block-id="' + firstBlockId + '"] .uaf-cell-canvas[data-cell="1"]')
  );
  await page.locator('.uaf-field-card').nth(2).waitFor();

  await dragField(
    page.locator('.uaf-block[data-block-id="' + firstBlockId + '"] .uaf-field-handle').first(),
    page.locator('.uaf-block[data-block-id="' + secondBlockId + '"] .uaf-cell-canvas[data-cell="0"]')
  );
  await page.waitForTimeout(300);
  const dragDebug = await page.evaluate(({ firstId, secondId }) => ({
    debug: window.UAFDragDebug || null,
    first: document.querySelector('.uaf-block[data-block-id="' + firstId + '"]')?.querySelectorAll('.uaf-field-card').length,
    second: document.querySelector('.uaf-block[data-block-id="' + secondId + '"]')?.querySelectorAll('.uaf-field-card').length
  }), { firstId: firstBlockId, secondId: secondBlockId });
  console.log('Field drag diagnostic:', JSON.stringify(dragDebug));
  if (dragDebug.first !== 2 || dragDebug.second !== 1) {
    throw new Error('Field drag did not move the field: ' + JSON.stringify(dragDebug));
  }

  await page.fill('#uaf-title', 'UA Forms E2E Form');
  await page.locator('#uaf-setting-email').fill('forms@example.test');
  await page.locator('#uaf-setting-subject').fill('E2E request from {form_title}');
  await page.locator('#uaf-setting-submit').fill('Send inquiry');
  await page.locator('#uaf-setting-success').fill('Request received');
  const documentStartTime = await page.evaluate(() => performance.timeOrigin);
  await page.locator('#uaf-save').click();
  await page.waitForFunction(() => {
    const status = document.querySelector('#uaf-status');
    return status && /saved|збережено/i.test(status.textContent);
  });
  await page.locator('#uaf-forms-list').getByText('UA Forms E2E Form').waitFor();
  const documentEndTime = await page.evaluate(() => performance.timeOrigin);
  if (documentStartTime !== documentEndTime) throw new Error('Saving the form unexpectedly reloaded the page.');

  await page.reload();
  await page.locator('#uaf-title').waitFor();
  if (await page.locator('#uaf-setting-email').inputValue() !== 'forms@example.test'
    || await page.locator('#uaf-setting-subject').inputValue() !== 'E2E request from {form_title}'
    || await page.locator('#uaf-setting-submit').inputValue() !== 'Send inquiry'
    || await page.locator('#uaf-setting-success').inputValue() !== 'Request received') {
    throw new Error('Per-form email and success settings were not persisted after reload.');
  }

  const popupPromise = page.waitForEvent('popup');
  await page.locator('#uaf-preview').click();
  const preview = await popupPromise;
  await preview.locator('form.uaf-form').waitFor();
  if (!(await preview.locator('input[type="email"][name^="uaf_fields["').count())) {
    throw new Error('The saved form preview does not contain its email field.');
  }
  if ((await preview.locator('.uaf-submit').innerText()) !== 'Send inquiry'
    || (await preview.locator('form.uaf-form').getAttribute('data-success-message')) !== 'Request received') {
    throw new Error('The form preview does not use its saved submit label and success message.');
  }
  await preview.close();

  page.on('dialog', async dialog => {
    if (dialog.type() === 'prompt') await dialog.accept('UA Forms E2E Template');
    else await dialog.accept();
  });
  await page.locator('#uaf-save-template').click();
  await page.waitForTimeout(500);
  await page.goto('http://localhost:8888/wp-admin/admin.php?page=uaf-templates');
  await page.locator('.uaf-template-card').filter({ hasText: 'UA Forms E2E Template' }).waitFor();
  if (await page.locator('.uaf-template-card-preview').count() < 8) {
    throw new Error('Built-in and custom templates do not all have visual previews.');
  }

  const customTemplate = page.locator('.uaf-template-card').filter({ hasText: 'UA Forms E2E Template' });
  await customTemplate.getByRole('link', { name: 'Edit template' }).click();
  await page.waitForURL(url => url.searchParams.has('edit_template'));
  if (await page.locator('#uaf-setting-email').inputValue() !== 'forms@example.test'
    || await page.locator('#uaf-setting-submit').inputValue() !== 'Send inquiry') {
    throw new Error('Saving a custom template did not preserve its form settings.');
  }
  await page.locator('#uaf-title').fill('UA Forms E2E Template Edited');
  await page.locator('#uaf-save').click();
  await page.waitForFunction(() => /saved|збережено/i.test(document.querySelector('#uaf-status')?.textContent || ''));
  await page.goto('http://localhost:8888/wp-admin/admin.php?page=uaf-templates');
  const editedTemplate = page.locator('.uaf-template-card').filter({ hasText: 'UA Forms E2E Template Edited' });
  await editedTemplate.waitFor();
  await editedTemplate.locator('a.button-link-delete').click();
  await editedTemplate.waitFor({ state: 'detached' });

  const builtinTemplate = page.locator('.uaf-template-card').filter({ hasText: 'Basic contact form' });
  await builtinTemplate.getByRole('link', { name: 'Use template' }).click();
  await page.waitForURL(url => url.searchParams.has('form') && url.searchParams.has('uaf_created_from_template'));
  await page.locator('.uaf-field-card').nth(2).waitFor();
  if ((await page.locator('#uaf-title').inputValue()) !== 'Basic contact form') {
    throw new Error('Using a template did not immediately create a form with the template title.');
  }
  await page.locator('#uaf-forms-list').getByText('Basic contact form').waitFor();

  await page.goto('http://localhost:8888/wp-admin/admin.php?page=uaf-templates');
  const supportTemplate = page.locator('.uaf-template-card').filter({ hasText: 'Technical support request' });
  await supportTemplate.getByRole('link', { name: 'Use template' }).click();
  await page.waitForURL(url => url.searchParams.has('form') && url.searchParams.has('uaf_created_from_template'));
  await page.locator('#uaf-refresh-projects').waitFor();

  await page.goto('http://localhost:8888/wp-admin/admin.php?page=uaf-templates');
  const multiTemplate = page.locator('.uaf-template-card').filter({ hasText: 'Multi-page form — step-by-step request' });
  await multiTemplate.getByRole('link', { name: 'Use template' }).click();
  await page.waitForURL(url => url.searchParams.has('form') && url.searchParams.has('uaf_created_from_template'));
  const wizardPopupPromise = page.waitForEvent('popup');
  await page.locator('#uaf-preview').click();
  const wizard = await wizardPopupPromise;
  await wizard.locator('.uaf-page-count').waitFor();
  if (!(await wizard.locator('.uaf-page-count').innerText()).includes('Step 1 of 3')) {
    throw new Error('The multi-page template does not start at step 1 of 3.');
  }
  const phone = wizard.locator('input[data-uaf-phone]').first();
  await phone.fill('0671234567');
  if ((await phone.inputValue()) !== '+38 (067) 123-45-67') {
    throw new Error('The configurable phone mask did not format a pasted Ukrainian phone number.');
  }
  await phone.press('Backspace');
  await phone.fill('0671234567');
  await wizard.locator('.uaf-form-page').first().locator('input[type="text"]').first().fill('E2E Visitor');
  await wizard.locator('.uaf-form-page').first().locator('input[type="email"]').first().fill('e2e@example.test');
  await wizard.locator('.uaf-next').click();
  if (!(await wizard.locator('.uaf-page-count').innerText()).includes('Step 2 of 3')) {
    throw new Error('The multi-page form did not advance after valid contact details.');
  }
  await wizard.locator('.uaf-next').click();
  if (!(await wizard.locator('.uaf-page-count').innerText()).includes('Step 2 of 3')) {
    throw new Error('The wizard advanced without the required subject selection.');
  }
  const secondStep = wizard.locator('.uaf-form-page').nth(1);
  await secondStep.locator('select').first().selectOption({ index: 1 });
  await wizard.locator('.uaf-next').click();
  if (!(await wizard.locator('.uaf-page-count').innerText()).includes('Step 3 of 3')) {
    throw new Error('The multi-page form did not advance to its final step.');
  }
  const finalStep = wizard.locator('.uaf-form-page').nth(2);
  const requiredConsent = finalStep.locator('.uaf-choice-group[data-uaf-required="1"]');
  if (!(await requiredConsent.count()) || !(await requiredConsent.locator('input[type="checkbox"]').count())) {
    throw new Error('The final-step consent checkbox group is not marked as required.');
  }
  await wizard.locator('.uaf-captcha').waitFor();
  await wizard.close();

  if (pageErrors.length) throw new Error('Browser JavaScript errors: ' + pageErrors.join(' | '));
  console.log('UA Forms builder browser tests passed.');
} finally {
  await browser.close();
}
