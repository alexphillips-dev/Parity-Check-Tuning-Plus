const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const {chromium} = require('playwright');

// Exercise the actual host grid, rather than the simplified translation fixture CSS.
async function inspect(page, desktop) {
  return page.locator('#parityTuningPlusPage,#parityProblemPlusPage').evaluate((form, desktop) => {
    const errors = [];
    const visible = el => el.getClientRects().length && getComputedStyle(el).visibility !== 'hidden';
    let column;
    for (const dl of form.querySelectorAll('dl')) {
      const children = [...dl.children];
      if (children.some((el, i) => el.tagName !== (i % 2 ? 'DD' : 'DT')) || children.length % 2) {
        errors.push('Unpaired setting label/control: ' + dl.textContent.trim().slice(0, 70));
      }
      if (dl.querySelector('[data-pct-help]')) errors.push('Help was parsed into a setting row');
      for (const dd of dl.querySelectorAll(':scope > dd')) {
        const control = [...dd.querySelectorAll('input:not([type="hidden"]),select')].find(visible);
        if (!control || !visible(dd)) continue;
        const dt = dd.previousElementSibling;
        if (!dt || dt.tagName !== 'DT') continue;
        const field = dd.getBoundingClientRect();
        const label = dt.getBoundingClientRect();
        if (desktop) {
          column ??= field.left;
          if (Math.abs(field.left - column) > 1.5) errors.push(control.name + ': inconsistent control column');
          if (Math.abs(field.top - label.top) > Math.max(16, label.height)) errors.push(control.name + ': label/control on different rows');
        } else if (field.top + 1 < label.bottom) {
          errors.push(control.name + ': mobile label/control overlap');
        }
      }
    }
    if (document.documentElement.scrollWidth > innerWidth + 2) errors.push('Horizontal overflow');
    return errors;
  }, desktop);
}

async function inspectReportDialog(page, legacy) {
  const dialog = page.locator('#pct-report-dialog');
  const trigger = page.locator('#pct-mail [data-preview]');
  await page.evaluate(legacy => {
    const popup = document.querySelector('#pct-report-dialog');
    if (legacy) popup.showModal = undefined;
    const svg = '<svg xmlns="http://www.w3.org/2000/svg" width="595" height="842"/>';
    window.fetch = async (url, request) => {
      const data = request.body;
      if (data.get('action') !== 'preview' || ['username','password','host','from','to'].some(key => data.has(key)))
        throw new Error('Unexpected preview request');
      return {ok:true, json:async () => ({result:'preview',html:'<p>Message</p><div style="height:3000px"></div>',
        ...(data.get('pdf') === 'off' ? {} : {pdf:btoa('%PDF-1.4'),pages:[svg,svg]})})};
    };
  }, legacy);
  await trigger.click();
  await dialog.waitFor({state:'visible',timeout:3000});
  assert.ok(await dialog.evaluate(el => !el.closest('form') && el.dir === document.querySelector('#pct-mail').dir));
  assert.equal(await page.evaluate(() => document.activeElement.id),'pct-tab-email');
  assert.ok(await dialog.locator('.pct-page-tools').isHidden());
  assert.equal(await dialog.locator('iframe').getAttribute('sandbox'),'');
  await page.keyboard.press('ArrowRight');
  const sheet = dialog.locator('#pct-pdf-panel img');
  await sheet.evaluate(el => el.decode());
  assert.ok(await sheet.isVisible());
  assert.ok(await dialog.locator('iframe').isHidden());
  assert.ok(await dialog.locator('[data-step="-1"]').isDisabled());
  await dialog.locator('[data-step="1"]').click();
  assert.equal(await dialog.locator('.pct-page-tools span').innerText(),'2 / 2');
  assert.ok(await dialog.locator('[data-step="1"]').isDisabled());
  assert.ok(await dialog.evaluate(el => {
    const card = el.querySelector('.pct-report-card');
    const rect = card.getBoundingClientRect();
    return rect.left >= -1 && rect.right <= innerWidth+1 && rect.bottom <= innerHeight+1 &&
      card.scrollWidth <= card.clientWidth+1 && el.querySelector('#pct-pdf-panel').clientHeight > 100;
  }), 'Modal and page controls fit the viewport');
  await dialog.locator('[data-zoom]').click();
  assert.ok(await sheet.evaluate(el => el.clientWidth > el.parentElement.clientWidth));
  await page.keyboard.press('Escape');
  assert.ok(await dialog.isHidden());
  assert.ok(await trigger.evaluate(el => el === document.activeElement));
  assert.equal(await dialog.locator('[srcdoc],img[src],a[href]').count(),0);
  assert.ok(await page.evaluate(() => !document.documentElement.classList.contains('pct-report-open')));
  await page.locator('#pct-mail-options select[name=pdf]').selectOption('off');
  await trigger.click();
  await dialog.waitFor({state:'visible',timeout:3000});
  assert.ok(await dialog.locator('#pct-mail-download').isHidden());
  assert.ok(await dialog.locator('#pct-tab-pdf').isHidden());
  assert.ok(await dialog.locator('.pct-page-tools').isHidden());
  const message = page.frameLocator('#pct-mail-preview').locator('p');
  const waitForScroll = async () => {
    // The sandbox disables scripts, including timers and animation callbacks.
    for (let attempt=0; attempt<50; attempt++) {
      if (await message.evaluate(el => el.ownerDocument.scrollingElement.scrollTop > 0)) return;
      await new Promise(resolve => setTimeout(resolve,40));
    }
    assert.fail('Email content did not scroll');
  };
  await message.click();
  await page.waitForFunction(() => document.activeElement.id === 'pct-tab-email');
  await dialog.locator('iframe').hover();
  await page.mouse.wheel(0,300);
  await waitForScroll();
  await page.keyboard.press('Escape');
  assert.ok(await dialog.isHidden(), 'Clicking and scrolling in the email must not swallow Escape');
  assert.ok(await trigger.evaluate(el => el === document.activeElement));
  await trigger.click();
  await message.waitFor({state:'visible',timeout:3000});
  await page.keyboard.press('Tab');
  await page.keyboard.press('PageDown');
  await waitForScroll();
  await page.keyboard.press('Shift+Tab');
  assert.equal(await page.evaluate(() => document.activeElement.id),'pct-tab-email');
  await dialog.locator('[data-close]').click();
  assert.ok(await dialog.isHidden());
  await page.locator('#pct-mail-options select[name=pdf]').selectOption('detailed');
  // A delayed response can arrive after cancellation. Reopening the disclosure
  // must not revive the obsolete preview, even when the transport ignores abort.
  await page.evaluate(() => {
    const original=window.fetch;
    window.fetch=(url,request)=>new Promise(resolve=>{
      window.finishPreview=()=>resolve(original(url,request));
      window.pendingSignal=request.signal;
    });
  });
  await trigger.click();
  const summary = page.locator('#pct-mail > summary');
  await summary.click();
  await page.waitForFunction(() => window.pendingSignal.aborted, null, {timeout:3000});
  await summary.click();
  await page.evaluate(() => window.finishPreview());
  await page.waitForFunction(() => !document.querySelector('#pct-mail [data-preview]').disabled);
  assert.ok(await dialog.isHidden());
  assert.ok(await summary.evaluate(el => el === document.activeElement));
  assert.equal(await dialog.locator('[srcdoc],img[src],a[href]').count(),0);
  assert.ok(await page.evaluate(() => !document.documentElement.classList.contains('pct-report-open')));
  await dialog.evaluate(el => { delete el.showModal; });
}

async function main() {
  const root = path.resolve(__dirname, '..');
  const dir = path.join(root, 'build/ui-cases');
  const cases = JSON.parse(fs.readFileSync(path.join(dir, 'cases.json'), 'utf8'))
    .filter(item => ['settings', 'plugins', 'assistant'].includes(item.kind));
  const jquery = fs.readFileSync(require.resolve('jquery/dist/jquery.min.js'), 'utf8');
  const css = fs.readFileSync(path.join(__dirname, 'fixtures/unraid/default-base.css'), 'utf8');
  const browser = await chromium.launch({headless:true});
  const page = await browser.newPage();
  let checked = 0;
  try {
    for (const item of cases) {
      const html = fs.readFileSync(path.join(dir, item.file), 'utf8').replace('<head>',
        '<head><script>' + jquery + '</script><script>window.swal=()=>{};window.done=()=>{};window.caPluginUpdateCheck=()=>{};window.openChanges=()=>{};window.openBox=()=>{};</script>');
      await page.setContent(html, {waitUntil:'domcontentloaded'});
      await page.evaluate(() => new Promise(resolve => $(resolve)));
      await page.locator('head > style').first().evaluate(el => el.remove());
      await page.addStyleTag({content:css});
      if (item.kind === 'assistant') {
        for (const width of [1920,1280,390]) {
          await page.setViewportSize({width,height:900});
          assert.deepEqual(await inspect(page,width>768),[],`${item.locale}/assistant/${width}`);
          checked++;
        }
        continue;
      }
      assert.equal(await page.locator('[name="parityTuningPlusDocker"],[name="parityTuningPlusContainers"]').count(), 0, 'Retired Docker controls must not be rendered');
      const mail = page.locator('#pct-mail');
      const summary = mail.locator(':scope > summary');
      const checkHeading = async width => {
        const aligned = await summary.evaluate(el => {
          const button = document.getElementById('showHistory').getBoundingClientRect();
          const heading = el.getBoundingClientRect();
          const style = getComputedStyle(el);
          const start = style.direction === 'rtl' ? 'right' : 'left';
          return style.textAlign === 'start' && style.listStylePosition === 'inside' &&
            Math.abs(heading[start] - button[start]) <= 1;
        });
        assert.ok(aligned, item.locale+'/'+item.kind+' SMTP disclosure aligned with History at '+width);
      };
      const widths = item.locale === 'en_US' ? [1920, 1280, 1000, 810, 769, 768, 390, 320] : [1920, 1280, 390];
      for (const width of widths) {
        await page.setViewportSize({width, height:900});
        await checkHeading(width);
        await summary.focus();
        await summary.press('Enter');
        assert.ok(await mail.locator('form').isVisible(), 'Email settings open with the keyboard');
        await checkHeading(width);
        if (await mail.locator('#pct-mail-options:not([open])').count()) await mail.locator('#pct-mail-options summary').click();
        const errors = await mail.evaluate((panel, locale) => {
          const errors = [];
          const settings = document.getElementById('parityTuningPlusPage');
          const history = settings.querySelector('#showHistory');
          const summary = panel.querySelector('summary');
          const heading = summary.getBoundingClientRect();
          const column = history.closest('dd').getBoundingClientRect();
          if (heading.top < column.bottom || settings.contains(panel)) errors.push('Placement below History');
          if (panel.scrollWidth > panel.clientWidth + 1) errors.push('Horizontal overflow');
          const select = settings.querySelector('[name=parityTuningPlusLogging]');
          if (getComputedStyle(panel.querySelector('select')).appearance !== getComputedStyle(select).appearance)
            errors.push('Native dropdown appearance');
          for (const el of panel.querySelectorAll('input,select,button')) {
            const field = el.getBoundingClientRect();
            if (field.width <= 0 || field.height < 32) errors.push('Control size: ' + el.name);
            if (el.tagName === 'BUTTON') continue;
            const cell = el.closest('dd').getBoundingClientRect();
            if (Math.abs(cell.left - column.left) > 1 || Math.abs(cell.right - column.right) > 1)
              errors.push('History column: ' + el.name);
            const label = el.labels[0].closest('dt').getBoundingClientRect();
            if (innerWidth > 768 ? Math.abs(field.top - label.top) > 16 : field.top < label.bottom)
              errors.push('Label placement: ' + el.name);
          }
          const recipient = panel.querySelector('#pct-mail-to').getBoundingClientRect();
          const sender = panel.querySelector('#pct-mail-from').getBoundingClientRect();
          if (Math.abs(recipient.left - sender.left) > 1 || Math.abs(recipient.right - sender.right) > 1)
            errors.push('Recipient and sender fields misaligned');
          const center = (recipient.left + recipient.right) / 2;
          const lines = new Map();
          for (const button of panel.querySelectorAll('button')) {
            const box = button.getBoundingClientRect();
            if (box.top < recipient.bottom) errors.push('Action above recipient field');
            const line = lines.get(box.top) || [];
            line.push(box);
            lines.set(box.top, line);
          }
          if (locale === 'en_US' && innerWidth >= 1000 && lines.size !== 2)
            errors.push('English desktop actions wrapped');
          for (const line of lines.values()) {
            const left = Math.min(...line.map(box => box.left));
            const right = Math.max(...line.map(box => box.right));
            if (Math.abs((left + right) / 2 - center) > 1) errors.push('Action row off recipient center');
          }
          const status = panel.querySelector('[role=status]');
          status.textContent = 'HTTP 403';
          const bounds = status.getBoundingClientRect();
          if (getComputedStyle(status).textAlign !== 'center' || Math.abs((bounds.left + bounds.right) / 2 - center) > 1)
            errors.push('Feedback off recipient center');
          status.textContent = '';
          return errors;
        }, item.locale);
        assert.deepEqual(errors, [], item.locale+'/'+item.kind+' SMTP panel at '+width);
        if ((item.locale === 'en_US' && [1280,320].includes(width)) || (item.rtl && width === 390))
          await inspectReportDialog(page, item.kind === 'plugins');
        if (width === 768) {
          const offset = await mail.evaluate(panel => {
            document.body.classList.add('content--non-responsive');
            const field = panel.querySelector('#pct-mail-to').getBoundingClientRect();
            const footer = panel.querySelector('.buttons-spaced').getBoundingClientRect();
            document.body.classList.remove('content--non-responsive');
            return Math.abs((field.left + field.right - footer.left - footer.right) / 2);
          });
          assert.ok(offset <= 1, 'Fixed desktop layout on a narrow screen');
        }
        for (const frequency of ['0', '2', '1']) {
          await page.evaluate(frequency => {
            const form = document.getElementById('parityTuningPlusPage');
            form.parityTuningPlusScheduled.value = '1';
            form.parityTuningPlusFrequency.value = frequency;
            form.parityTuningPlusMover.value = '1';
            form.parityTuningPlusBackup.value = '1';
            form.parityTuningPlusHeat.value = '1';
            form.parityTuningPlusHeatShutdown.value = '1';
            form.parityTuningPlusLogging.value = '2';
            presetParityTuningPlus(form);
          }, frequency);
          assert.deepEqual(await inspect(page, width > 768), [], `${item.locale}/${item.kind}/${width}/${frequency}`);
          checked++;
        }
        await summary.press('Enter');
        assert.ok(await mail.locator('form').isHidden(), 'Email settings close with the keyboard');
      }
      assert.equal(await page.locator('#native-scheduler input').isDisabled(), true, 'Native Scheduler remains untouched');
      await page.evaluate(() => {
        const form = document.getElementById('parityTuningPlusPage');
        for (const field of ['Scheduled','Manual','Automatic','Recon','Clear','Mover','Backup','Heat','HeatShutdown']) form['parityTuningPlus' + field].value = '0';
        presetParityTuningPlus(form);
      });
      assert.ok(await page.locator('[name="parityTuningPlusBackground"]').isVisible(), 'Notices remain available without automatic pauses');
      for (const id of ['IncrementDisplay','HeatDisplay','CriticalDisplay']) {
        assert.equal(await page.locator('#parityTuningPlus' + id).isVisible(), false, 'Disabled conditional group: ' + id);
      }
      assert.deepEqual(await inspect(page, false), [], 'Disabled optional groups retain layout');
      if (item.locale === 'en_US' && item.kind === 'settings') {
        await page.setViewportSize({width:1920, height:900});
        await page.evaluate(() => {
          const form = document.getElementById('parityTuningPlusPage');
          form.parityTuningPlusScheduled.value = '1';
          presetParityTuningPlus(form);
          form.parityTuningPlusFrequency.value='1';
          form.parityTuningPlusResumeCustom.value='0 1 * * *'.padEnd(257);
          form.parityTuningPlusPauseCustom.value='0 3 * * *';
          if (checkCustomOptions(form,false)) throw Error('Oversized custom cron accepted');
          for (const mode of ['0','2']) {
            form.parityTuningPlusFrequency.value=mode;
            presetParityTuningPlus(form);
            if (!submitParityTuningPlus(form,null)) throw Error('Hidden cron blocked Apply');
            const saved=JSON.parse(form.elements['#arg[2]'].value);
            if ('parityTuningPlusResumeCustom' in saved || 'parityTuningPlusPauseCustom' in saved)
              throw Error('Hidden custom value submitted');
          }
          form.parityTuningPlusHeat.value='1';
          form.parityTuningPlusHeatHigh.value='3.1';
          form.parityTuningPlusHeatLow.value='4.10';
          if (!submitParityTuningPlus(form,null)) throw Error('Valid one-degree difference blocked');
          form.parityTuningPlusHeatLow.value='4.09999999999999999';
          if (submitParityTuningPlus(form,null)) throw Error('Sub-degree difference accepted');
          if (!submitParityTuningPlus(form,{submitter:document.getElementById('Defaults')}))
            throw Error('Invalid heat offsets blocked Defaults');
          const preview=parityTuningPlusSettings(form,true);
          if ('parityTuningPlusHeatLow' in preview || preview.parityTuningPlusFrequency!=='2')
            throw Error('Schedule preview included unrelated fields or omitted the frequency');
        });
        await page.addStyleTag({content:'.inline_help{display:block}'});
        assert.deepEqual(await inspect(page, true), [], 'Expanded help must not disrupt setting columns');
        // Recreate the original extra help DT and require the same checks to reject it.
        await page.evaluate(() => {
          const dd = document.querySelector('[name="parityTuningPlusNotify"]').closest('dd');
          const extra = document.createElement('dt');
          extra.innerHTML = '<div data-pct-help="negative-control"><blockquote class="inline_help">Help</blockquote></div>';
          dd.previousElementSibling.before(extra);
        });
        assert.ok((await inspect(page, true)).length > 0, 'Negative control must detect the original displaced row');
      }
    }
    console.log(`PASS: ${checked} native-grid layouts across Scheduler/Plugins/Assistant, all locales, daily/weekly/custom, conditional fields, desktop/mobile, expanded help and malformed-row negative control.`);
  } finally {await browser.close();}
}
main().catch(error => {console.error(error);process.exitCode = 1;});
