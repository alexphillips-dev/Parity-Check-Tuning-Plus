const assert = require('node:assert/strict');

module.exports = async function inspectAssistantPreview(page) {
  const value = id => page.locator('#pa-'+id).innerText();
  assert.equal(await value('span'),'51.2 kB / 10 TB');
  assert.equal(await value('coverage'),'<0.001%');
  assert.equal(await value('speed'),'134.5 MB/s');
  assert.equal(await value('estimate'),'Under 1 second');
  assert.equal(await value('precise'),'0.381 ms');
  assert.match(await value('source'),/Checks used · 3 .*Correction mode unknown/);
  assert.equal(await value('grade'),'Very small range');
  assert.ok(await page.locator('#pa-legacy').isVisible());
  const technical = page.getByRole('region',{name:'Technical sector information'});
  assert.ok(await technical.locator('#pm-map').isVisible());
  assert.ok(await technical.evaluate(el=>!el.closest('details') && !el.querySelector('summary')));
  assert.match(await technical.locator('.pct-range-preview').innerText(),/Aligned start sector: 0 .*Requested end sector: 100/);
  assert.ok(await page.locator('#pa-slow-time').isHidden());
  await require('./assistant-map.cjs')(page);
  assert.equal(await value('fast-time'),'≈ 1 sec');
  assert.equal(await value('fast-total'),'134.6 MB');
  assert.equal(await value('fast-extra'),'+ 134.5 MB');
  await page.locator('#pa-advanced summary').click();
  assert.equal(await value('slow-time'),'≈ 1 min');
  assert.equal(await value('slow-total'),'8.07 GB');
  assert.equal(await value('slow-extra'),'+ 8.07 GB');
  assert.ok(await page.locator('#pa-short').isVisible());
  await page.locator('#pa-calculation summary').click();
  assert.equal(await page.locator('#pa-samples div').count(),3);
  assert.match(await value('samples'),/2024-11-02.*10:00:00/s);
  assert.match(await value('samples'),/134.5 MB\/s/);
  const themes = new Set();
  const size = page.viewportSize();
  try {
    for (const theme of ['black','white','gray','azure']) {
      const styles = await page.evaluate(theme=>{
        document.documentElement.className='Theme--'+theme;
        const style = selector=>getComputedStyle(document.querySelector(selector));
        return {
          panel:style('#pa-draft').backgroundColor,
          live:style('#pa-live').backgroundColor,
          scheme:style('#pct-workbench').colorScheme,
          dialogs:[...document.querySelectorAll('.pct-assist-dialog')].map(el=>getComputedStyle(el).colorScheme),
          outside:style('body').colorScheme
        };
      },theme);
      const scheme = ['black','gray'].includes(theme) ? 'dark' : 'light';
      assert.equal(styles.scheme,scheme);
      assert.deepEqual(styles.dialogs,[scheme,scheme,scheme,scheme]);
      assert.equal(styles.outside,'normal');
      assert.equal(styles.panel,styles.live);
      themes.add(styles.panel);
      for (const width of [1280,390]) {
        await page.setViewportSize({width,height:800});
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2),theme+' overflow');
      }
    }
    assert.equal(themes.size,4);
    const field = part=>page.locator(part.endsWith('Capacity') ? '#pa-'+part : '[name="parityProblemPlus'+part+'"]');
    const mode = unit=>field('Type').selectOption(unit);
    const request = ()=>page.evaluate(()=>pctRangeRequest(document.forms[0]));
    const original = await request();
    await page.locator('#pa-recommend').click();
    assert.equal(await field('EndCapacity').inputValue(),'10');
    assert.equal(await field('Correct').inputValue(),'0');
    assert.equal(await value('span'),'10 GiB / 10 TB');
    assert.equal(await value('coverage'),'0.107%');
    assert.equal(await value('grade'),'Recommended range');
    assert.equal(await value('estimate'),'1 min 20 sec');
    assert.equal(await value('fast-time'),'1 min 20 sec – 1 min 21 sec');
    assert.equal(await value('fast-total'),'10.13 GiB');
    assert.ok(await page.locator('#pa-advice').isHidden());
    assert.ok(await page.locator('#pa-precise').isHidden());
    assert.equal(await page.locator('[name="#arg[2]"]').inputValue(),'');
    await mode('sector');
    await field('EndSector').fill('0');
    assert.ok(await page.locator('#pa-technical').isHidden());
    await field('EndSector').fill('100');
    assert.ok(await technical.locator('.pm-tile').first().isVisible());
    assert.equal(await technical.locator('.pm-tile.pm-on').count(),100);
    for (const [unit,end] of [['MB',1954],['GB',1953125],['TB',1953125000],['MiB',2048],['GiB',2097152],['TiB',2147483648]]) {
      await mode(unit);
      assert.deepEqual(await request(),original);
      await field('EndCapacity').fill('1');
      assert.equal((await request()).parityProblemPlusEndSector,String(end));
      assert.equal((await request()).parityProblemPlusType,'sector');
      await mode('sector');
      await field('EndSector').fill('100');
    }
    await mode('GB');
    await field('StartCapacity').fill('0.000001');
    await field('EndCapacity').fill('0.0000011');
    assert.equal((await request()).parityProblemPlusStartSector,'1');
    assert.equal((await request()).parityProblemPlusEndSector,'3');
    for (const bad of ['0.000001','0.00000099','1e3','-1','20000','1,2','']) {
      await field('EndCapacity').fill(bad);
      assert.equal(await request(),null,bad);
      assert.ok(await page.locator('#Apply').isDisabled());
    }
    await mode('sector');
    await field('StartSector').fill('83');
    await field('EndSector').fill('199');
    for (const n of [1,10,50,100]) {
      await field('Correct').selectOption('1');
      await page.locator('[data-gib="'+n+'"]').click();
      const req = await request();
      assert.equal(req.parityProblemPlusStartSector,'83');
      assert.equal(req.parityProblemPlusEndSector,String(83+n*2097152));
      assert.equal(req.parityProblemPlusCorrect,'0');
      assert.equal(await field('Type').inputValue(),'GiB');
      assert.equal(await value('grade'),n===1?'Short range':n===10?'Recommended range':'Extended range');
    }
    assert.equal(await page.locator('[name="#arg[2]"]').inputValue(),'');
    await mode('sector');
    await field('StartSector').fill('19532699997');
    await page.locator('[name="parityProblemPlusEndSector"]').fill('19532699999');
    assert.equal(await page.locator('[data-gib]:disabled').count(),4);
    assert.match(await value('fast-extra'),/512 B/);
    assert.ok(await page.locator('#pa-recommend').isHidden());
    assert.equal(await value('fast-total'),'4.096 kB');
    const last = await request();
    for (const unit of ['TB','TiB','GB','GiB','MiB','MB','percent','sector']) {
      await mode(unit);
      assert.deepEqual(await request(),last,unit);
    }
    await field('StartSector').fill('0');
    assert.equal(await value('coverage'),'>99.999%');
    assert.ok(await page.locator('#pm-map').isVisible());
    assert.ok(await page.locator('.pm-tile').count()<=320);
    await page.locator('[name="parityProblemPlusEndSector"]').fill('19532700000');
    assert.equal(await value('coverage'),'100%');
    assert.equal(await value('estimate'),'20 hr 39 min 15 sec');
    assert.ok(await page.locator('#pa-short').isHidden());
    assert.match(await value('fast-extra'),/0 B/);
  } finally {
    await page.evaluate(()=>document.documentElement.className='');
    await page.setViewportSize(size);
  }
};
