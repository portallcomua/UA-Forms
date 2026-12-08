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
  await page.locator('#uaf-add-block').click();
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
  const documentStartTime = await page.evaluate(() => performance.timeOrigin);
  await page.locator('#uaf-save').click();
  await page.waitForFunction(() => {
    const status = document.querySelector('#uaf-status');
    return status && /saved|збережено/i.test(status.textContent);
  });
  await page.locator('#uaf-forms-list').getByText('UA Forms E2E Form').waitFor();
  const documentEndTime = await page.evaluate(() => performance.timeOrigin);
  if (documentStartTime !== documentEndTime) throw new Error('Saving the form unexpectedly reloaded the page.');

  const popupPromise = page.waitForEvent('popup');
  await page.locator('#uaf-preview').click();
  const preview = await popupPromise;
  await preview.locator('form.uaf-form').waitFor();
  if (!(await preview.locator('input[type="email"][name^="uaf_fields["]').count())) {
    throw new Error('The saved form preview does not contain its email field.');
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
  await wizard.close();

  if (pageErrors.length) throw new Error('Browser JavaScript errors: ' + pageErrors.join(' | '));
  console.log('UA Forms builder browser tests passed.');
} finally {
  await browser.close();
}
