const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');

module.exports = async function historyDialog(page, dir, jquery) {
  const css = fs.readFileSync(path.join(__dirname, 'fixtures/unraid/default-base.css'), 'utf8');
  await page.setViewportSize({width:1280,height:900});
  await page.setContent('<!doctype html><head><style>'+css+
    'html{font-size:10px;--background-color:white;--border-color:#ddd}</style>'+
    '<script>'+jquery+'</script></head><body><button id="other">Native</button>'+
    '<div class="sweet-alert nchan"><h2>History</h2><p></p></div></body>');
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
  assert.equal(await stat('total'),'16');
  assert.equal(await stat('success'),'2');
  assert.equal(await stat('average'),'1.86 MB/s');
  assert.equal(await page.locator('th').first().evaluate(el=>getComputedStyle(el).position),'sticky');
  await page.click('[data-next]');
  assert.equal(await visible(),6);
  await page.click('[data-prev]');
  await page.selectOption('[data-limit]','25');
  assert.equal(await visible(),16);
  await page.click('[data-sort="errors"]');
  assert.equal(await page.locator('[data-record]').first().getAttribute('data-pct-outcome'),'canceled');
  await page.click('[data-sort="errors"]');
  assert.equal(await page.locator('[data-record]').first().getAttribute('data-pct-outcome'),'errors');
  await pick('result','errors');
  assert.equal(await stat('errors'),'13');
  assert.match(await page.locator('.ph-result').first().innerText(),/Completed with errors/);
  await page.selectOption('[data-limit]','10');
  assert.equal((await download('[data-csv=matches]')).trim().split('\n').length,14);
  assert.equal((await download('[data-csv=all]')).trim().split('\n').length,17);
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
  for (const metric of ['runtimeSeconds','elapsedSeconds','bytesPerSecond','increments','errors']) {
    await page.selectOption('[data-metric]',metric);
    assert.equal(await page.locator('.ph-plot circle').count(),2);
  }
  assert.match(await page.locator('[data-change]').innerText(),/\+2/);
  await page.selectOption('[data-size]','2000');
  assert.equal(await page.locator('.ph-plot circle').count(),12);
  await page.selectOption('[data-point]','0');
  assert.equal(await page.locator('circle').first().getAttribute('r'),'6');
  await pick('result','passed');
  const expand=page.locator('[data-record] .ph-open').last();
  await expand.press('Enter');
  assert.equal(await expand.getAttribute('aria-expanded'),'true');
  const data=JSON.parse(await download('[data-json]:visible'));
  assert.deepEqual(data.waitSeconds,{mover:30,backup:120});
  assert.equal(data.inactiveSeconds,3600);
  assert.equal(data.operation,'paritycheck');
  assert.equal(data.result,'passed');
  assert.deepEqual(Object.keys(data).sort(),['bytesPerSecond','date','elapsedSeconds','errors','fullCheck',
    'inactiveSeconds','increments','mode','operation','result','runtimeSeconds','sizeKiB','status','trigger','waitSeconds']);
  for (const locale of ['en_US','de_DE','ar_AR','ja_JA']) {
    await open(locale);
    assert.equal(await visible(),4);
    assert.equal(await page.locator('section').getAttribute('dir'),locale==='ar_AR'?'rtl':'ltr');
    await page.click('[data-filters]');
    await page.click('.ph-trends summary');
    await page.locator('.ph-open').last().click();
    await page.click('.ph-detail:visible summary');
    await pick('period','custom');
    for (const width of [1050,640,350,290]) {
      await page.locator('.sweet-alert').evaluate((el,w)=>{
        el.style.width=w+'px';
        el.style.setProperty('--background-color',w===640?'#222':'white');
        el.style.color=w===640?'white':'black';
      },width);
      const layout=await page.evaluate(()=>{
        const container=document.querySelector('#swalbody'), row=container.querySelector('[data-record]');
        return [container.scrollWidth-container.clientWidth,getComputedStyle(row).display];
      });
      assert.ok(layout[0]<=2,locale+' overflow at '+width+': '+layout[0]);
      assert.equal(layout[1],width===1050?'table-row':'grid');
    }
    await page.selectOption('[data-order]','errors');
    await page.selectOption('[data-direction]','asc');
    assert.equal(await page.locator('th[aria-sort=ascending] button').getAttribute('data-sort'),'errors');
  }
  assert.equal(await page.locator('#other').evaluate(el=>el.offsetWidth),nativeWidth);
  console.log('PASS: History injection, reopen, 16 dialog layouts, keyboard, outcomes, filters, paging, charts and downloads.');
};
