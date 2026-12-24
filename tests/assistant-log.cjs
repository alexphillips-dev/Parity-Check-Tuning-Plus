const assert = require('node:assert/strict');

module.exports = async function inspectAssistantLog(page) {
  const trigger = page.locator('#showErrorSector');
  const panel = page.locator('#pct-assistant-log');
  const lines = panel.locator('[data-lines]');
  const status = panel.locator('[role=status]');
  const size = page.viewportSize();
  const originalTotal = await page.evaluate(()=>totalSectors);
  const originalDirection = await panel.getAttribute('dir');
  await page.evaluate(() => {
    window.logCapture=e=>{window.logNumbers=e.detail;};
    document.addEventListener('pct-sectors',window.logCapture);
    window.clipboardProperty=Object.getOwnPropertyDescriptor(navigator,'clipboard');
    Object.defineProperty(navigator,'clipboard',{configurable:true,value:{writeText:async n=>{window.sectorCopy=n;}}});
    window.originalLogFetch = window.fetch;
    window.fetch = async (url, options) => {
      if (!url.endsWith('/parity.check.tuning.plus.entries.php?format=json') || options.cache !== 'no-store' ||
          options.credentials !== 'same-origin' || options.redirect !== 'error') throw Error('Unexpected request');
      if (window.logFixture === 'deferred') {
        window.logSignal = options.signal;
        return new Promise(resolve => {
          window.finishLog = () => resolve({ok:true,json:async()=>({available:true,entries:['obsolete']})});
        });
      }
      return {ok:true,json:async()=>window.logFixture};
    };
  });
  const use = data => page.evaluate(data => {window.logFixture=data;},data);
  try {
    for (const legacy of [false,true]) {
      await panel.evaluate((el,legacy) => {
        if (legacy) {el.showModal=undefined; el.dir='rtl';}
      },legacy);
      if (legacy) await page.setViewportSize({width:320,height:640});
      const literal = 'kernel: md: recovery thread: P incorrect, sector=432 <script>bad()</script>';
      await use({available:true,limited:true,entries:[literal,'x'.repeat(900)]});
      await trigger.click();
      await panel.waitFor({state:'visible',timeout:3000});
      assert.ok(await panel.locator('[data-close]').evaluate(el=>el===document.activeElement));
      assert.equal(await lines.locator('div').first().textContent(),literal);
      assert.equal(await lines.locator('script').count(),0);
      assert.match(await status.innerText(),/Only recent/);
      assert.ok(await panel.evaluate(el=>el.scrollWidth<=el.clientWidth+1 && el.getBoundingClientRect().right<=innerWidth+1));
      assert.equal(await lines.getAttribute('dir'),'ltr');
      assert.deepEqual(await page.evaluate(()=>window.logNumbers),[432]);
      assert.ok(await panel.locator('details').evaluate(el=>!el.open));
      await panel.locator('summary').click();
      assert.ok(await lines.isVisible());
      await panel.locator('[data-grid] input').check();
      assert.match(await panel.locator('[data-summary]').innerText(),/0 – 2000/);
      await use({available:true,entries:[]});
      await panel.locator('[data-refresh]').click();
      assert.match(await status.innerText(),/No parity check entries/);
      await use({available:false,entries:[]});
      await panel.locator('[data-refresh]').click();
      assert.match(await status.innerText(),/Syslog is unavailable/);
      assert.deepEqual(await page.evaluate(()=>window.logNumbers),[]);
      await use('deferred');
      await panel.locator('[data-refresh]').click();
      await page.keyboard.press('Escape');
      assert.ok(await panel.isHidden());
      assert.ok(await trigger.evaluate(el=>el===document.activeElement));
      assert.ok(await page.evaluate(()=>window.logSignal.aborted));
      await use({available:true,entries:['current']});
      await trigger.click();
      await page.evaluate(()=>window.finishLog());
      assert.equal(await lines.textContent(),'current');
      await panel.locator('[data-close]').click();
      assert.equal(await lines.textContent(),'');
    }
    await page.evaluate(()=>{
      totalSectors=40000000;
      document.forms.parityProblemPlusPage.parityProblemPlusCorrect.value='1';
    });
    const prefix='Nov 3 10:11:12 kernel: md: recovery thread: ';
    await use({available:true,entries:[
      'P incorrect, sector=500003','Q corrected, sector=501000','P incorrect, sector=500003',
      'Q incorrect, sector=3000000','P incorrect, sector=40000000','Q corrected, sector=7.5',
      'P incorrect, sector=-1','check P Q','Q incorrect, sector=9007199254740993'
    ].map(message=>prefix+message)});
    await trigger.click();
    const control = key => panel.locator('[data-'+key+']');
    const boxes = control('grid').locator('input');
    const ids = () => boxes.evaluateAll(list=>list.map(el=>Number(el.value)));
    assert.deepEqual(await page.evaluate(()=>window.logNumbers),[500003,501000,3000000]);
    assert.deepEqual(await ids(),[40000000,3000000,500003,501000]);
    assert.ok(await boxes.first().isDisabled());
    assert.match(await control('grid').innerText(),/Nov 3 10:11:12/);
    assert.match(await control('grid').innerText(),/Occurrences ×2/);
    await control('order').selectOption('asc');
    assert.deepEqual(await ids(),[500003,501000,3000000,40000000]);
    await control('disk').selectOption('Q');
    assert.deepEqual(await ids(),[501000,3000000]);
    await control('state').selectOption('corrected');
    assert.deepEqual(await ids(),[501000]);
    await control('search').fill('500003');
    assert.deepEqual(await ids(),[]);
    await control('search').fill('');
    await control('state').selectOption('');
    await control('disk').selectOption('');
    await panel.locator('[data-copy="500003"]').click();
    assert.equal(await page.evaluate(()=>window.sectorCopy),'500003');
    await control('all').click();
    assert.equal(await panel.locator(':checked[type=checkbox]').count(),3);
    await control('clear').click();
    assert.ok(await control('use').isDisabled());
    await panel.locator('[data-group="500003"]').click();
    assert.equal(await panel.locator(':checked[type=checkbox]').count(),2);
    await control('margin').selectOption('custom');
    await control('custom').fill('0');
    assert.ok(await control('use').isDisabled());
    await control('custom').fill('1');
    assert.match(await control('summary').innerText(),/497952 – 503048/);
    await control('use').click();
    assert.ok(await panel.isHidden());
    assert.deepEqual(await page.evaluate(()=>pctRangeValues(document.forms.parityProblemPlusPage)),
      {start:497952,aligned:497952,end:503048,correct:false});
    assert.equal(await page.locator('[name="#arg[2]"]').inputValue(),'');
    await page.locator('#pa-technical summary').click();
    const logged=page.locator('#pm-grid .pm-tile:has(em)');
    await logged.first().waitFor();
    assert.equal(await logged.count(),2);
    assert.match(await logged.first().getAttribute('title'),/Historical log entries ×2.*P Incorrect.*500,003/);
    assert.match(await logged.last().getAttribute('title'),/Q Corrected.*501,000/);
    assert.equal(await logged.last().innerText(),'✓');
    await page.locator('#pm-full').click();
    assert.equal(await page.locator('#pm-grid .pm-both').count(),1);
    assert.match(await page.locator('#pm-grid .pm-both').locator('..').getAttribute('title'),/P Incorrect.*Q Corrected/);
    await page.locator('#pm-next').click();
    assert.match(await page.locator('#pm-info').innerText(),/500,003.*P Incorrect/s);
    await page.locator('#pm-prev').click();
    assert.match(await page.locator('#pm-info').innerText(),/3,000,000.*Q Incorrect/s);
    await page.locator('#pm-margin').selectOption('0');
    await page.locator('#pm-prepare').click();
    assert.deepEqual(await page.evaluate(()=>pctRangeValues(document.forms.parityProblemPlusPage)),
      {start:3000000,end:3000001,aligned:3000000,correct:false});
    assert.ok(!(await page.locator('#pm-map').innerHTML()).includes('kernel:'));
    await page.locator('#pa-technical summary').click();
    await page.evaluate(()=>{pctProblemActive=true;});
    await trigger.click();
    assert.ok(await boxes.evaluateAll(list=>list.length>0 && list.every(el=>el.disabled)));
    assert.ok(await control('use').isDisabled());
    await panel.locator('[data-close]').click();
  } finally {
    await page.setViewportSize(size);
    await page.evaluate(total=>{
      totalSectors=total;
      pctProblemActive=false;
      document.removeEventListener('pct-sectors',window.logCapture);
      document.dispatchEvent(new CustomEvent('pct-sectors',{detail:[]}));
      const form=document.forms.parityProblemPlusPage;
      form.reset();
      delete form.pctRangeState;
      setProblemType(form);
      if (window.clipboardProperty) Object.defineProperty(navigator,'clipboard',window.clipboardProperty);
      else delete navigator.clipboard;
      for (const key of ['clipboardProperty','sectorCopy','logNumbers','logCapture']) delete window[key];
    },originalTotal);
    await panel.evaluate((el,dir) => {
      el.dir=dir;
      delete el.showModal;
      el.classList.remove('pct-legacy');
      window.fetch=window.originalLogFetch;
      for (const key of ['originalLogFetch','logFixture','finishLog','logSignal']) delete window[key];
    },originalDirection);
  }
};
