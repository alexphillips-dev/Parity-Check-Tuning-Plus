const assert = require('node:assert/strict');

// Called on a fresh English Assistant fixture, before any real submit listeners run.
module.exports = async function inspectAssistantRange(page) {
  const form = page.locator('#parityProblemPlusPage');
  const field = key => form.locator('[name="parityProblemPlus' + key + '"]');
  const mode = type => field('Type').selectOption(type);
  const values = () => form.evaluate(el => pctRangeValues(el));
  const request = () => form.evaluate(el => pctRangeRequest(el));
  const error = form.locator('.pct-range-error');
  const size = await page.evaluate(() => totalSectors);
  try {
    assert.equal(size,2000);
    assert.equal(await field('EndPercent').inputValue(),'5', 'Initialize alternate units from the active saved pair');
    await field('StartSector').fill('56');
    await field('EndSector').fill('72');
    const original = await request();
    assert.deepEqual(original,{
      parityProblemPlusType:'sector',parityProblemPlusStartSector:'56',parityProblemPlusEndSector:'72',
      parityProblemPlusStartPercent:'2.8',parityProblemPlusEndPercent:'3.6',parityProblemPlusCorrect:'0'
    });
    // Recomputing these endpoints in floating point produces 55 and 73.
    for (const unit of ['percent','sector','percent']) {
      await mode(unit);
      assert.deepEqual(await request(),original);
      assert.deepEqual(await values(),{start:56,end:72,aligned:56,correct:false});
    }
    await field('Correct').selectOption('1');
    await field('EndPercent').fill('5');
    assert.deepEqual(await values(),{start:56,end:100,aligned:56,correct:true});
    assert.equal((await request()).parityProblemPlusType,'sector','One edit must not shift the untouched sector');
    await field('StartPercent').fill('10.04');
    assert.ok(await error.isVisible());
    assert.equal(await values(),null);
    assert.equal(await request(),null);
    assert.ok(await form.locator('#Apply').isDisabled());
    assert.equal(await field('EndPercent').getAttribute('aria-invalid'),'true');
    assert.equal(await field('EndPercent').getAttribute('aria-describedby'),await error.getAttribute('id'));
    await field('EndPercent').fill('10.05');
    assert.ok(await error.isHidden());
    assert.equal(await field('EndPercent').getAttribute('aria-invalid'),'false');
    assert.deepEqual(await values(),{start:200,end:201,aligned:200,correct:true});
    const percentages = await request();
    assert.equal(percentages.parityProblemPlusType,'percent');
    await mode('sector');
    assert.deepEqual(await request(),percentages);
    assert.equal(await field('EndSector').inputValue(),'201');
    await field('EndSector').fill('201.5');
    assert.equal(await request(),null);
    assert.equal(await form.evaluate(el => checkStartEnd(el,true)),false);
    assert.ok(await field('EndSector').evaluate(el => document.activeElement === el));
    await mode('percent');
    assert.equal(await request(),null,'Switching units must not restore a stale valid endpoint');
    await mode('sector');
    assert.equal(await field('EndSector').inputValue(),'201.5');

    await page.evaluate(() => {totalSectors=4000000000000;});
    await field('StartSector').fill('1');
    await field('EndSector').fill('2');
    await mode('percent');
    assert.equal(await field('StartPercent').inputValue(),'0.000000000025');
    assert.equal(await field('EndPercent').inputValue(),'0.00000000005');
    assert.deepEqual(await values(),{start:1,end:2,aligned:0,correct:true});

    await mode('sector');
    await page.evaluate(() => {totalSectors=Number.MAX_SAFE_INTEGER-1;});
    await field('StartSector').fill(String(Number.MAX_SAFE_INTEGER-2));
    await field('EndSector').fill(String(Number.MAX_SAFE_INTEGER-1));
    await mode('percent');
    assert.match(await field('StartPercent').inputValue(),/^99\.9+\d+$/);
    assert.equal(await field('EndPercent').inputValue(),'100');
    assert.equal((await request()).parityProblemPlusStartSector,String(Number.MAX_SAFE_INTEGER-2));

    await form.evaluate((el,size) => {
      totalSectors=size;
      el.parityProblemPlusStartPercent.value='.05';
      el.parityProblemPlusEndPercent.value='1.';
      setProblemType(el);
    },size);
    assert.equal(await field('StartSector').inputValue(),'1');
    assert.equal(await field('EndSector').inputValue(),'20');
    assert.equal((await request()).parityProblemPlusType,'percent');
  } finally {
    await form.evaluate((el,size) => {
      totalSectors=size;
      el.reset();
      delete el.pctRangeState;
      setProblemType(el);
    },size);
  }
};
