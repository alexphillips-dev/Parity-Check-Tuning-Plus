const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

module.exports = async function historyDialog(page, dir, jquery) {
  const css = fs.readFileSync(path.join(__dirname, 'fixtures/unraid/default-base.css'), 'utf8');
  await page.setViewportSize({width:1280,height:900});
  // A routed origin provides real browser storage without making a network request.
  await page.route('https://history.test/', route=>route.fulfill({contentType:'text/html',body:'<!doctype html>'}));
  await page.goto('https://history.test/');
  const key='parity.check.tuning.plus.history.rows';
  await page.evaluate(k=>localStorage.setItem(k,'5000'),key);
  await page.setContent('<!doctype html><head><style>'+css+
    // Unraid 7.4.1 jquery.sweetalert.css adds this cap independently of default-base.css.
    '.sweet-alert.nchan{position:fixed;top:0;max-width:1200px} pre#swalbody{overflow:auto;min-height:0;flex:1}'+
    'html{font-size:10px;--background-color:white;--border-color:#ddd}</style>'+
    '<script>'+jquery+'</script></head><body><button id="other">Native</button>'+
    '<form id="neighbor" style="width:150px"><select><option>Native</option></select><input type="search"></form>'+
    '<div class="sweet-alert nchan"><h2>History</h2><p></p><div class="sa-button-container">'+
    '<button class="confirm">Done</button></div><a class="nchan-close" title="Close">X</a></div></body>');
  const nativeWidth = await page.locator('#other').evaluate(el=>el.offsetWidth);
  async function open(locale, extra=false) {
    const html = fs.readFileSync(path.join(dir,locale+'-history.html'),'utf8');
    // Unraid's openChanges uses jQuery to inject the returned fragment into this shared pre.
    await page.evaluate(({fragment,extra})=>{
      const template = document.createElement('template');
      template.innerHTML = fragment;
      if (extra) {
        const body = template.content.querySelector('tbody');
        const source = body.querySelector('[data-pct-outcome="errors"]');
        for(let i=0;i<12;i++){
          const row=source.cloneNode(true), detail=source.nextElementSibling.cloneNode(true);
          const record=JSON.parse(row.dataset.record);
          record.sizeKiB=2000;
          record.unraidVersions=i<6 ? ['7.2.0'] : ['7.1.0'];
          record.bytesPerSecond=2000000;
          record.date='2026-10-'+(30-i)+' 14:00:00';
          row.dataset.record=JSON.stringify(record);
          row.querySelector('time').textContent=record.date;
          row.cells[4].textContent='2 MB/s';
          detail.id='extra-'+i;
          row.querySelector('.ph-open').setAttribute('aria-controls',detail.id);
          body.append(row,detail);
        }
      }
      $('.sweet-alert > p').html('<pre id="swalbody"></pre>');
      $('#swalbody').html(template.innerHTML);
    }, {fragment:html.slice(html.indexOf('<section'),html.lastIndexOf('</section>')+10),extra});
    assert.equal(await page.locator('.pct-parity-history[data-ready]').count(),1);
  }
  async function download(selector) {
    const [file] = await Promise.all([page.waitForEvent('download'),page.locator(selector).click()]);
    return fs.readFileSync(await file.path(),'utf8');
  }
  const stat = key=>page.locator('[data-stat="'+key+'"]').innerText();
  const visible = ()=>page.locator('[data-record]:visible').count();
  const pick = (key,value)=>page.selectOption('[data-filter="'+key+'"]',value);
  const sheetWidth = ()=>page.locator('.sweet-alert.nchan').evaluate(el=>el.offsetWidth);
  const originalWidth = await sheetWidth();
  await open('en_US');
  assert.equal(await page.inputValue('[data-limit]'),'10');
  await page.click('.ph-import summary');
  assert.match(await page.locator('.ph-import').innerText(),/Unsupported format · 1/);
  await page.fill('[data-filter=search]','legacy');
  assert.equal(await visible(),1);
  assert.equal(await stat('average'),'—');
  await page.click('.ph-open');
  assert.match(await page.locator('.ph-detail:visible').innerText(),/Not recorded/);
  const legacy=JSON.parse(await download('[data-json]:visible'));
  assert.equal(legacy.result,'completed');
  assert.equal(legacy.errors,null);
  assert.equal(legacy.unraidVersions,null);
  assert.equal(legacy.fullCheck,false);
  assert.match(await download('[data-csv=matches]'),/2016-07-12 03:15:00/);
  assert.equal(await sheetWidth(),1152);
  assert.ok(await page.locator('.pct-parity-history').evaluate(el=>el.offsetWidth)>originalWidth);
  const [runtime,elapsed,speed] = await page.locator('thead th').evaluateAll(
    headers=>headers.slice(2,5).map(cell=>cell.offsetWidth));
  assert.ok(elapsed>runtime && runtime>speed);
  await page.setViewportSize({width:1920,height:900});
  assert.equal(await sheetWidth(),1440);
  await page.evaluate(()=>document.documentElement.style.setProperty('--nchan-sheet-width','970px'));
  assert.equal(await sheetWidth(),970);
  await page.setViewportSize({width:390,height:844});
  assert.equal(await sheetWidth(),390);
  await page.evaluate(()=>document.documentElement.style.removeProperty('--nchan-sheet-width'));
  await page.setViewportSize({width:1280,height:900});
  // Unraid reuses the same dialog for unrelated content.
  await page.evaluate(()=>$('#swalbody').text('Native log'));
  assert.equal(await sheetWidth(),originalWidth);
  await open('en_US',true);
  assert.equal(await visible(),10);
  assert.equal(await stat('total'),'17');
  assert.equal(await stat('success'),'3');
  assert.equal(await stat('average'),'1.86 MB/s');
  assert.equal(await page.locator('th').first().evaluate(el=>getComputedStyle(el).position),'sticky');
  for (const action of ['next','prev']) {
    await page.locator('[data-'+action+']').press('Enter');
    assert.equal(await visible(),action==='next'?7:10);
    assert.ok(await page.locator('.ph-scroll').evaluate(el=>el===document.activeElement));
    assert.ok(await page.locator('#swalbody').evaluate(el=>el.scrollTop>0));
    assert.equal(await page.locator('.sweet-alert').evaluate(el=>el.scrollTop),0);
    for (const selector of ['.nchan-close','button.confirm']) {
      assert.ok(await page.locator(selector).evaluate(el=>{
        const box=el.getBoundingClientRect();
        return el.contains(document.elementFromPoint(box.x+box.width/2,box.y+box.height/2));
      }),selector+' inaccessible after '+action);
    }
  }
  await page.selectOption('[data-limit]','25');
  await page.fill('[data-filter=search]','legacy');
  await open('en_US',true);
  assert.equal(await page.inputValue('[data-limit]'),'25');
  assert.equal(await visible(),17);
  await page.click('[data-sort="errors"]');
  assert.equal(await page.locator('[data-record]').first().getAttribute('data-pct-outcome'),'canceled');
  await page.click('[data-sort="errors"]');
  assert.equal(await page.locator('[data-record]').first().getAttribute('data-pct-outcome'),'errors');
  await pick('result','errors');
  assert.equal(await stat('errors'),'13');
  assert.match(await page.locator('.ph-result').first().innerText(),/Completed with errors/);
  await page.selectOption('[data-limit]','10');
  assert.equal((await download('[data-csv=matches]')).trim().split('\n').length,14);
  assert.equal((await download('[data-csv=all]')).trim().split('\n').length,18);
  await page.click('[data-reset]');
  await page.click('[data-filters]');
  await pick('operation','paritycheck');
  await pick('trigger','scheduled');
  await pick('mode','noncorrecting');
  await pick('increments','multiple');
  await pick('period','custom');
  await page.fill('[data-filter=from]','2026-11-03');
  await page.fill('[data-filter=to]','2026-11-02');
  assert.equal(await visible(),0);
  assert.ok(await page.isVisible('[role=alert]'));
  assert.ok(await page.isDisabled('[data-csv=matches]'));
  await page.fill('[data-filter=to]','2026-11-03');
  assert.equal(await visible(),3);
  await page.fill('[data-filter=search]','canceled');
  assert.equal(await visible(),1);
  assert.equal(await stat('average'),'—');
  await page.click('[data-reset]');
  await page.click('.ph-trends summary');
  await page.waitForSelector('.ph-plot svg');
  assert.equal(await page.inputValue('[data-size]'),'');
  assert.equal(await page.locator('.ph-plot circle').count(),14);
  assert.equal(await page.locator('[data-version-change]').count(),2);
  await page.selectOption('[data-point]','0');
  const selected = () => page.locator('[data-point] option:checked').innerText();
  const first = await selected();
  await page.uncheck('[data-markers]');
  assert.equal(await selected(),first);
  assert.equal(await page.locator('.ph-plot circle').first().getAttribute('r'),'6');
  for (let toggle=0;toggle<2;toggle++) {
    await page.click('[data-filters]');
    assert.equal(await selected(),first);
  }
  assert.equal(await page.locator('[data-version-change]').count(),0);
  await pick('size','null');
  assert.equal(await visible(),1);
  assert.equal(await stat('average'),'—');
  assert.ok(await page.isDisabled('[data-point]'));
  await pick('version','7.2.0');
  assert.equal(await visible(),0);
  await pick('size','1000');
  assert.equal(await visible(),1);
  assert.match(await page.locator('[data-point] option').innerText(),/Unraid 7\.2\.0 → 7\.3\.0/);
  await pick('version','7.3.0');
  assert.equal(await visible(),1);
  assert.match(await download('[data-csv=matches]'),/7\.2\.0 -> 7\.3\.0/);
  await pick('version','null');
  assert.equal(await visible(),3);
  await page.click('[data-reset]');
  assert.equal(await stat('total'),'17');
  assert.equal(await page.inputValue('[data-filter=version]'),'');
  assert.ok(await page.isChecked('[data-markers]'));
  await pick('size','1000');
  assert.equal(await stat('total'),'4');
  assert.equal(await stat('average'),'1 MB/s');
  for (const metric of ['runtimeSeconds','elapsedSeconds','bytesPerSecond','increments','errors']) {
    await page.selectOption('[data-metric]',metric);
    assert.equal(await page.locator('.ph-plot circle').count(),2);
  }
  assert.match(await page.locator('[data-change]').innerText(),/\+2/);
  await page.selectOption('[data-size]','2000');
  assert.equal(await page.locator('.ph-plot circle').count(),12);
  assert.equal(await page.inputValue('[data-point]'),'11');
  assert.equal(await stat('total'),'12');
  assert.equal(await stat('average'),'2 MB/s');
  assert.equal((await download('[data-csv=matches]')).trim().split('\n').length,13);
  assert.equal((await download('[data-csv=all]')).trim().split('\n').length,18);
  await page.click('[data-next]');
  assert.equal(await visible(),2);
  await pick('version','7.1.0');
  assert.equal(await visible(),6);
  assert.ok(await page.isDisabled('[data-prev]'));
  assert.equal(await page.locator('[data-version-change]').count(),0);
  await page.selectOption('[data-point]','0');
  assert.equal(await page.locator('circle').first().getAttribute('r'),'6');
  await page.click('[data-reset]');
  await pick('result','passed');
  const expand=page.locator('[data-record] .ph-open').last();
  await expand.press('Enter');
  assert.equal(await expand.getAttribute('aria-expanded'),'true');
  const data=JSON.parse(await download('[data-json]:visible'));
  assert.deepEqual(data.waitSeconds,{mover:30,backup:120});
  assert.deepEqual(data.unraidVersions,['7.2.0','7.3.0']);
  assert.match(await page.locator('.ph-detail:visible').innerText(),/7\.2\.0 → 7\.3\.0/);
  assert.equal(data.inactiveSeconds,3600);
  assert.equal(data.operation,'paritycheck');
  assert.equal(data.result,'passed');
  assert.deepEqual(Object.keys(data).sort(),['bytesPerSecond','date','elapsedSeconds','errors','fullCheck',
    'inactiveSeconds','increments','mode','operation','result','runtimeSeconds','sizeKiB','status','trigger','unraidVersions','waitSeconds']);
  const themes=['white','black','gray','azure'];
  const nativeSizes=theme=>page.evaluate(name=>{
    const sidebar=['gray','azure'].includes(name);
    document.documentElement.className='Theme--'+name+' Theme--'+(sidebar?'sidebar':'nav-top');
    const dialog=document.querySelector('.sweet-alert'), dark=['black','gray'].includes(name);
    dialog.style.setProperty('--background-color',dark?'#222':'white');
    dialog.style.color=dark?'white':'black';
    return [...document.querySelectorAll('#neighbor select,#neighbor input')].map(el=>[el.offsetWidth,getComputedStyle(el).minWidth]);
  },theme);
  await page.evaluate(()=>$('#swalbody').text('Native log'));
  const baseline={};
  for (const theme of themes) baseline[theme]=await nativeSizes(theme);
  assert.equal(baseline.gray[0][1],'188px');
  assert.equal(baseline.azure[0][1],'188px');
  let layouts=0;
  for (const locale of ['en_US','de_DE','ar_AR','ja_JA']) {
    await open(locale);
    assert.equal(await visible(),5);
    assert.equal(await page.locator('section').getAttribute('dir'),locale==='ar_AR'?'rtl':'ltr');
    await page.click('[data-filters]');
    await page.click('.ph-trends summary');
    await page.locator('[data-pct-outcome="passed"] .ph-open').last().click();
    await page.click('.ph-detail:visible summary');
    await pick('period','custom');
    for (const width of [1050,640,350,290]) {
      await page.setViewportSize({width:width<390?390:1280,height:900});
      await page.locator('.sweet-alert').evaluate((el,w)=>el.style.width=w+'px',width);
      for (const theme of themes) {
        const context=[theme,locale,width].join(' ');
        assert.deepEqual(await nativeSizes(theme),baseline[theme],context+' changed neighboring inputs');
        const layout=await page.evaluate(()=>{
          const container=document.querySelector('#swalbody'), row=container.querySelector('[data-record]');
          const outside=[];
          for (const el of container.querySelectorAll('.ph-flex input,.ph-flex select')) {
            if (!el.offsetWidth) continue;
            const label=el.closest('label').getBoundingClientRect(), box=el.getBoundingClientRect();
            if (box.left<label.left-1 || box.right>label.right+1) outside.push(el.dataset.filter||el.type);
          }
          return {outside,overflow:container.scrollWidth-container.clientWidth,display:getComputedStyle(row).display};
        });
        assert.deepEqual(layout.outside,[],context+' fields outside their labels');
        assert.ok(layout.overflow<=2,context+' overflow: '+layout.overflow);
        assert.equal(layout.display,width===1050?'table-row':'grid');
        layouts++;
      }
    }
    await page.selectOption('[data-order]','errors');
    await page.selectOption('[data-direction]','asc');
    assert.equal(await page.locator('th[aria-sort=ascending] button').getAttribute('data-sort'),'errors');
  }
  await page.setViewportSize({width:1280,height:900});
  await page.evaluate(()=>document.documentElement.className='');
  assert.equal(await page.locator('#other').evaluate(el=>el.offsetWidth),nativeWidth);
  await page.evaluate(()=>Object.defineProperty(window,'localStorage',{get(){throw new Error('blocked');}}));
  await open('en_US',true);
  assert.equal(await visible(),10);
  await page.selectOption('[data-limit]','50');
  assert.equal(await visible(),17);
  console.log('PASS: History injection, reopen, '+layouts+' themed dialog layouts, keyboard, outcomes, filters, paging, charts and downloads.');
};
