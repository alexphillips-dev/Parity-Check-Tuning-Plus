const assert = require('node:assert/strict');

module.exports = async function inspectAssistantPreview(page) {
  const value = id => page.locator('#pa-'+id).innerText();
  assert.equal(await value('span'),'51.2 kB');
  assert.equal(await value('coverage'),'<0.001%');
  assert.equal(await value('speed'),'166.7 MB/s');
  assert.equal(await value('estimate'),'Less than a second');
  assert.match(await value('source'),/Checks used · 1 .*Correction mode unknown/);
  assert.equal(await value('right'),'200');
  assert.deepEqual(await page.locator('.pa-scale').allTextContents(),['Full array','Zoomed sector range']);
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
      assert.deepEqual(styles.dialogs,[scheme,scheme,scheme]);
      assert.equal(styles.outside,'normal');
      assert.equal(styles.panel,styles.live);
      themes.add(styles.panel);
      for (const width of [1280,390]) {
        await page.setViewportSize({width,height:800});
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2),theme+' overflow');
      }
    }
    assert.equal(themes.size,4);
    await page.locator('[name="parityProblemPlusEndSector"]').fill('19532699999');
    assert.equal(await value('coverage'),'>99.999%');
    assert.equal(await page.locator('#pa-zoom').isVisible(),false);
    await page.locator('[name="parityProblemPlusEndSector"]').fill('19532700000');
    assert.equal(await value('coverage'),'100%');
    assert.equal(await value('estimate'),'16:40:00');
  } finally {
    await page.evaluate(()=>document.documentElement.className='');
    await page.setViewportSize(size);
  }
};
