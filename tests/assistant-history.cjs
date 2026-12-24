const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

module.exports = async function inspectAssistantHistory(page,dir) {
  const history = page.locator('#pa-history');
  const row = history.locator('[data-record]');
  const action = key => history.locator('[data-action="'+key+'"]');
  const dialog = page.locator('#pa-history-confirm');
  const status = history.locator('[role=status]');
  const id = await row.getAttribute('data-record');
  assert.match(id,/^[0-9a-f]{32}$/);
  const viewport=page.viewportSize();
  await page.evaluate(()=>{
    window.assistantFixture={fetch:window.fetch,token:window.csrf_token,calls:[],mode:'fail'};
    window.csrf_token='history-fixture';
    window.fetch=async (url,options)=>{
      const {body,headers}=options;
      assistantFixture.calls.push({
        url,action:body.get('action'),id:body.get('id'),token:body.get('csrf_token'),
        header:headers['X-PCT-Token'],method:options.method,credentials:options.credentials,
        cache:options.cache,redirect:options.redirect
      });
      if (assistantFixture.mode==='fail') return new Response('{"ok":false}',{status:409});
      if (assistantFixture.mode==='invalid') return new Response('Login',{headers:{'Content-Type':'text/html'}});
      if (body.get('action')==='pdf') return new Response('%PDF-1.4\nfixture\n%%EOF',{headers:{'Content-Type':'application/pdf'}});
      return new Response('{"ok":true}',{headers:{'Content-Type':'application/json'}});
    };
  });
  const calls=()=>page.evaluate(()=>assistantFixture.calls);
  const mode=value=>page.evaluate(value=>{assistantFixture.mode=value;},value);
  const settled=()=>page.waitForFunction(()=>!document.querySelector('#pa-history [data-action=clear]').disabled,null,{timeout:3000});
  try {
    await row.locator('summary').click();
    assert.match(await row.innerText(),/Last observed sector:\s*104/);
    assert.match(await row.innerText(),/Plus stop confirmed/);
    await page.locator('[name="parityProblemPlusCorrect"]').selectOption('1');
    await action('repeat').click();
    assert.deepEqual(await page.evaluate(()=>pctRangeValues(document.getElementById('parityProblemPlusPage'))),
      {start:8,aligned:8,end:100,correct:false});
    assert.equal(await page.locator('[name="#arg[2]"]').inputValue(),'');
    await action('delete').click();
    assert.ok(await dialog.locator('[data-close]').evaluate(el=>el===document.activeElement));
    await page.keyboard.press('Escape');
    assert.ok(await action('delete').evaluate(el=>el===document.activeElement));
    assert.deepEqual(await calls(),[]);
    await action('delete').click();
    await dialog.locator('[data-confirm]').click();
    await settled();
    assert.match(await status.innerText(),/Request failed/);
    assert.equal(await row.count(),1);
    await mode('invalid');
    await action('pdf').click();
    await settled();
    assert.match(await status.innerText(),/Request failed/);
    await mode('ok');
    const [download]=await Promise.all([page.waitForEvent('download',{timeout:4000}), action('pdf').click()]);
    assert.equal(download.suggestedFilename(),'assistant-8-100.pdf');
    const parts=[];
    for await (const chunk of await download.createReadStream()) parts.push(chunk);
    assert.equal(Buffer.concat(parts).toString(),'%PDF-1.4\nfixture\n%%EOF');
    await download.delete();
    await page.setViewportSize({width:320,height:640});
    await history.evaluate(el=>{el.dir='rtl';});
    await dialog.evaluate(el=>{
      el.dir='rtl';
      el.showModal=undefined;
      el.style.setProperty('--background-color','#101820');
      el.style.setProperty('--text-color','#edf4ff');
    });
    assert.ok(await history.evaluate(el=>el.scrollWidth<=el.clientWidth+1));
    await action('clear').click();
    assert.ok(await dialog.evaluate(el=>el.classList.contains('pct-legacy') && el.scrollWidth<=el.clientWidth+1));
    assert.deepEqual(await dialog.evaluate(el=>[getComputedStyle(el).direction,getComputedStyle(el).backgroundColor,
      getComputedStyle(el.querySelector('p')).color]),['rtl','rgb(16, 24, 32)','rgb(237, 244, 255)']);
    await dialog.locator('[data-close]').click();
    assert.equal((await calls()).length,3);
    await action('clear').click();
    await dialog.locator('[data-confirm]').click();
    await settled();
    assert.equal(await row.count(),0);
    assert.ok(await action('clear').isHidden());
    assert.match(await status.innerText(),/No saved Assistant checks/);
    assert.deepEqual(await calls(),['delete','pdf','pdf','clear'].map(action=>({
      url:'/plugins/parity.check.tuning.plus/parity.check.tuning.plus.assistant.export.php',
      action,id,token:'history-fixture',header:'history-fixture',method:'POST',
      credentials:'same-origin',cache:'no-store',redirect:'error'
    })));

    // Keep the mocked transport while replacing the legacy page with a real archive.
    const html=fs.readFileSync(path.join(dir,'en_US-assistant-history.html'),'utf8');
    const jquery=fs.readFileSync(require.resolve('jquery/dist/jquery.min.js'),'utf8');
    await page.setContent(html.replace('<head>','<head><script>'+jquery+'</script>'),{waitUntil:'domcontentloaded'});
    await page.evaluate(()=>new Promise(resolve=>$(resolve)));
    assert.equal(await row.count(),3);
    assert.equal(await page.locator('#pa-draft .pa-prior').count(),1);
    await row.first().locator('summary').click();
    assert.match(await row.first().innerText(),/3 → 0/);
    assert.match(await row.first().innerText(),/00:03:20 → 00:01:40/);
    assert.match(await row.first().innerText(),/16, 24/);
    await row.first().locator('[data-action=repeat]').click();
    assert.equal(await page.locator('[name=parityProblemPlusStartSector]').inputValue(),'9');
    await page.locator('#pa-technical summary').click();
    await page.locator('#pm-grid .pm-past').first().waitFor();
    assert.equal(await page.locator('#pm-grid .pm-past').count(),92);
    assert.equal(await page.locator('#pm-grid .pm-aligned').count(),1);
    await history.locator('[data-earlier] > summary').click();
    await row.last().locator('summary').click();
    assert.ok(await row.last().locator('[data-action=repeat]').isDisabled(),'Different disk size blocks range reuse');
    await row.first().locator('[data-action=delete]').click();
    await dialog.locator('[data-confirm]').click();
    await settled();
    assert.equal(await row.count(),2);
    assert.equal(await page.locator('#pa-draft .pa-prior').count(),1);
    assert.match(await page.locator('#pa-previous').textContent(),/8 – 100/);
    assert.equal(await page.locator('#pm-grid .pm-past').count(),92);
    assert.equal(await row.first().getAttribute('data-record'),'b'.repeat(32));
    assert.equal(await row.first().locator('[data-heading]').innerText(),'Last Assistant result');
    assert.equal(await history.locator('[data-count]').innerText(),'1');
    await action('clear').click();
    await dialog.locator('[data-confirm]').click();
    await settled();
    assert.equal(await row.count(),0);
    assert.equal(await page.locator('#pa-draft .pa-prior').count(),0);
    assert.equal(await page.locator('#pm-grid .pm-past').count(),0);
    assert.deepEqual((await calls()).slice(-2).map(call=>[call.action,call.id]),
      [['delete','a'.repeat(32)],['clear','b'.repeat(32)]]);
  } finally {
    await page.setViewportSize(viewport);
    await page.evaluate(()=>{
      window.fetch=assistantFixture.fetch;
      window.csrf_token=assistantFixture.token;
      delete window.assistantFixture;
    });
  }
};
