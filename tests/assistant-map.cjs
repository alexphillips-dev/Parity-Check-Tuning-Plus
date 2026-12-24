const assert=require('node:assert/strict');

module.exports=async function inspectSectorMap(page) {
  const map=page.locator('#pm-map');
  const tiles=map.locator('.pm-tile');
  const value=id=>map.locator('#pm-'+id).innerText();
  await tiles.first().waitFor({state:'visible'});
  assert.equal(await value('window'),'0 – 199');
  assert.equal(await value('scale'),'1');
  assert.equal(await tiles.count(),200);
  const colors=await map.locator('.pm-key i').evaluateAll(icons=>icons.map(el=>getComputedStyle(el).background));
  assert.equal(new Set(colors.slice(0,4)).size,4);
  assert.equal(await map.locator('.pm-tile.pm-on').count(),100);
  assert.equal(await tiles.nth(100).getAttribute('class'),'pm-tile');
  await tiles.nth(83).hover();
  assert.match(await tiles.nth(83).getAttribute('title'),/Sector number 83.*42,496 B.*512 B.*80 – 87/s);
  await tiles.nth(99).click();
  await page.keyboard.press('ArrowRight');
  assert.match(await value('info'),/Sector number 100.*Outside selection/s);
  assert.equal(await tiles.evaluateAll(list=>list.filter(t=>t.tabIndex===0).length),1);
  const click=id=>map.locator('#pm-'+id).click();
  const request=()=>page.evaluate(()=>pctRangeValues(document.forms.parityProblemPlusPage));
  const original=await request();
  await click('reset');
  await page.evaluate(()=>document.forms.parityProblemPlusPage.pctMap.logs(
    [30,20,40,10,30].map((sector,i)=>({sector,disk:i===4?'Q':'P',state:'incorrect'}))));
  for (const [direction,sector] of [['prev',40],['next',10],['next',20],['prev',10],
                                    ['prev',40],['prev',30],['prev',20],['next',30],['next',40]]) {
    await click(direction);
    assert.equal(await map.locator('#pm-jump').inputValue(),String(sector));
    if (sector===30) assert.match(await value('info'),/Historical log entries ×2/);
  }
  await page.evaluate(()=>document.forms.parityProblemPlusPage.pctMap.logs(null));
  assert.ok(await map.locator('#pm-prev').isDisabled());
  await click('reset');
  await click('full');
  assert.ok(await tiles.count()<=320);
  assert.equal(await value('window'),'0 – 19,532,699,999');
  assert.ok(await map.locator('#pm-mixed').isVisible());
  const jump=map.locator('#pm-jump');
  await jump.fill('19532700000');
  await jump.press('Enter');
  assert.equal(await jump.getAttribute('aria-invalid'),'true');
  await click('reset');
  assert.equal(await jump.getAttribute('aria-invalid'),null);
  await jump.fill('19532699999');
  await jump.press('Enter');
  assert.match(await value('info'),/19,532,699,999/);
  await tiles.nth(70).hover();
  assert.match(await tiles.nth(70).getAttribute('title'),/19,532,699,910/);
  assert.match(await value('info'),/19,532,699,999/);
  await map.locator('#pm-in').hover();
  assert.match(await value('info'),/19,532,699,999/);
  const vp=page.viewportSize();
  await page.setViewportSize({width:320,height:640});
  await page.waitForFunction(()=>document.querySelector('#pm-grid').classList.contains('pm-narrow'));
  assert.ok((await tiles.last().boundingBox()).width>=24);
  assert.ok(await map.evaluate(el=>el.scrollWidth<=el.clientWidth+1));
  await page.setViewportSize(vp);
  await click('in');
  assert.equal(await tiles.count(),40);
  await click('out');
  assert.equal(await tiles.count(),160);
  await click('fit');
  assert.equal(await tiles.count(),100);
  await click('reset');
  assert.deepEqual(await request(),original);
  const dialog=page.locator('#pm-dialog');
  for (const legacy of [false,true]) {
    await dialog.evaluate((d,legacy)=>{if (legacy) d.showModal=undefined;},legacy);
    await click('expand');
    assert.ok(await dialog.isVisible());
    assert.equal(await dialog.locator('#pm-map').count(),1);
    assert.equal(await page.evaluate(()=>submitPartialCheck(document.forms.parityProblemPlusPage)),false);
    if (legacy) assert.equal(await page.evaluate(()=>document.elementFromPoint(1,1).style.zIndex),'99999');
    await page.keyboard.press('Escape');
    assert.ok(await dialog.isHidden());
    assert.ok(await map.locator('#pm-expand').evaluate(e=>document.activeElement===e));
  }
  await page.locator('[name=parityProblemPlusCorrect]').selectOption('1');
  async function drag(first,last) {
    const a=await first.boundingBox(), b=await last.boundingBox();
    await page.mouse.move(a.x+a.width/2,a.y+a.height/2);
    await page.mouse.down();
    await page.mouse.move(b.x+b.width/2,b.y+b.height/2,{steps:8});
    await page.mouse.up();
  }
  await tiles.first().scrollIntoViewIfNeeded();
  await drag(tiles.nth(16),tiles.nth(9));
  assert.deepEqual(await request(),{start:9,end:17,aligned:8,correct:false});
  await drag(map.locator('[data-edge=start]'),tiles.nth(6));
  assert.equal((await request()).start,6);
  await drag(map.locator('[data-edge=end]'),tiles.nth(25));
  assert.equal((await request()).end,26);
  await tiles.nth(12).click();
  await page.keyboard.press('Shift+ArrowRight');
  await page.keyboard.press('Shift+ArrowRight');
  assert.deepEqual(await request(),{start:12,end:15,aligned:8,correct:false});
  await tiles.nth(3).click();
  await click('start');
  await tiles.nth(10).click();
  await click('end');
  assert.deepEqual(await request(),{start:3,end:11,aligned:0,correct:false});
  await map.locator('#pm-margin').selectOption('1');
  await click('prepare');
  assert.deepEqual(await request(),{start:0,end:2059,aligned:0,correct:false});
  await page.locator('[name=parityProblemPlusEndSector]').fill('100');
  assert.deepEqual(await request(),original);
  assert.equal(await page.locator('[name="#arg[2]"]').inputValue(),'');
};

// Exercise the same polling callback used by active checks. This fixture has
// 2,000 sectors, so the last sector before the target is at 99.95 percent.
module.exports.live=async function inspectLiveMap(page) {
  const read=id=>page.locator('#pa-'+id).innerText();
  const refresh=(details, state='running', size=2000)=>page.evaluate(async ({details,state,size})=>{
    window.liveState={state,size,details:{...window.liveState.details,...details}};
    await document.forms.parityProblemPlusPage.pctMonitor();
  },{details,state,size});
  const capacity=await read('size');
  await refresh({id:2,start:0,end:2000,position:1999,requested:0,sectors:[70,20,20]});
  assert.match(await read('position'),/99\.9%$/);
  assert.equal(await page.locator('#pa-progress').evaluate(el=>el.value),99.9);
  await page.evaluate(()=>document.forms.parityProblemPlusPage.pctMap.logs(
    [20,55].map(sector=>({sector,disk:'P',state:'corrected'}))));
  const move=async (direction,sector)=>{
    await page.locator('#pm-'+direction).click();
    assert.equal(await page.locator('#pm-jump').inputValue(),String(sector));
  };
  await move('prev',70);
  await move('next',20);
  await refresh({position:2000,sectors:[20,35]},'reached');
  assert.match(await read('position'),/100\.0%$/);
  assert.equal(await page.locator('#pa-progress').evaluate(el=>el.value),100);
  await move('next',35);
  await move('next',55);
  await move('next',20);
  await refresh({end:1800,position:1900},'reached');
  assert.match(await read('position'),/100\.0%$/);
  assert.match(await page.locator('#pm-progress').innerText(),/Observed overrun 100 Sectors/);

  // Use deterministic elapsed samples to expose stale rate carryover.
  await page.evaluate(()=>{let at=10000;performance.now=()=>at+=2000;});
  try {
    await refresh({position:100});
    await refresh({position:200});
    assert.match(await read('rate'),/B\/s$/);
    await page.locator('#pm-expand').click();
    await refresh({end:3000,position:2100},'running',4000);
    assert.ok(await page.locator('#pm-dialog').isHidden());
    assert.ok(await page.locator('#pm-map').isHidden());
    assert.ok(await page.locator('#pa-metrics').isHidden());
    assert.equal(await read('size'),'Unavailable');
    assert.equal(await read('stage'),'Array state unavailable');
    assert.equal(await page.locator('#pa-rate').textContent(),'');
    assert.equal(await page.locator('#pa-progress').getAttribute('value'),null);
    await refresh({end:1800,position:300});
    assert.equal(await read('size'),capacity);
    assert.equal(await read('rate'),'Unavailable');
    assert.ok(await page.locator('#pa-metrics').isVisible());
    assert.ok(await page.locator('#pa-live #pm-map').isVisible());
    await refresh({position:400});
    assert.match(await read('rate'),/B\/s$/);
    for (const invalid of [{start:3},{position:2001},{id:0},{end:0},{correct:'1'}]) {
      await refresh({start:0,position:410,id:2,end:1800,correct:false,...invalid});
      assert.ok(await page.locator('#pm-map').isHidden());
      assert.ok(await page.locator('#pa-metrics').isHidden());
      assert.equal(await read('stage'),'Array state unavailable');
    }
  } finally {
    await page.evaluate(()=>{delete performance.now;});
  }
};
