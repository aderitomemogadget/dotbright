// Render the actual BO views with CLI-only, in-memory fixtures. All network requests are blocked.
const fs=require('fs'),path=require('path'),os=require('os'),cp=require('child_process'),assert=require('assert/strict');
const {chromium}=require(process.env.PLAYWRIGHT_PATH||'playwright');
const root=path.resolve(__dirname,'..'),php=process.env.PHP_BINARY||'C:/xampp/php/php.exe',phpArgs=JSON.parse(process.env.PHP_FIXTURE_ARGS||'[]');
const temporary=fs.mkdtempSync(path.join(os.tmpdir(),'dotbright-bo-ui-'));
const output=process.env.REPAIR_BO_SCREENSHOTS;
function render(test,file){cp.execFileSync(php,[...phpArgs,'-d','short_open_tag=1',path.join(__dirname,test),'--render',path.join(temporary,file)],{cwd:root,stdio:'pipe'});return fs.readFileSync(path.join(temporary,file),'utf8');}
(async()=>{
 const detail=render('repair_bo.php','detail.html'),policy=render('repair_time_rules.php','policy.html'),settings=render('repair_product_settings.php','settings.html');
 const browser=await chromium.launch({channel:'msedge',headless:true});
 try{
  for(const width of [1440,390]){
   const page=await browser.newPage({viewport:{width,height:1000}}),errors=[];
   page.on('pageerror',e=>errors.push(e.message));await page.route('**/*',r=>r.abort());
   await page.setContent(detail);
   await page.addStyleTag({path:path.join(root,'admin/reparacoes/reparacoes.css')});
   await page.addScriptTag({path:path.join(root,'admin/reparacoes/reparacoes.js')});
   const tabs=page.locator('.ro-detail-tabs [role=tab]');assert.equal(await tabs.count(),7);
   for(let i=0;i<7;i++){
    await tabs.nth(i).click();assert.equal(await tabs.nth(i).getAttribute('aria-selected'),'true');
    const active=await tabs.nth(i).getAttribute('aria-controls');assert.ok(await page.locator('#'+active).isVisible());
    assert.equal(await page.locator('.ro-detail-panel').evaluateAll(ns=>ns.filter(n=>!n.hidden).length),1);
   }
   await tabs.first().focus();await page.keyboard.press('ArrowRight');assert.equal(await tabs.nth(1).getAttribute('aria-selected'),'true');
   await tabs.last().click();await page.locator('.ro-payment-actions > summary').click();
   await page.locator('.ro-payment-form select[name=action]').selectOption('record_refund');
   assert.ok(await page.locator('.ro-payment-form [name=money_reference]').isVisible());
   await page.locator('.ro-payment-form select[name=action]').selectOption('revise_total');
   assert.ok(await page.locator('.ro-payment-form [name=money_reference]').isDisabled());
   assert.ok(await page.locator('.ro-payment-form [name=money_amount]').isVisible());
   assert.equal(await page.locator('[name=action][value=send_to_rma], [name=action][value=fix_rma_origin], a[href*="/rmas/"]').count(),0);
   await tabs.first().click();
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
   if(output){fs.mkdirSync(output,{recursive:true});await page.screenshot({path:path.join(output,'bo-reparacoes-'+width+'.png'),fullPage:true});}
   console.log('PASS detail '+width+'px: seven tabs, keyboard, one panel, finance fields, RMA actions absent, no overflow');
   await page.setContent(policy);await page.addStyleTag({path:path.join(root,'admin/reparacoes/reparacoes.css')});await page.addStyleTag({path:path.join(root,'admin/reparacoes/prazos.css')});
   assert.ok(await page.locator('input[name=_csrf]').count()>0);assert.ok(await page.locator('input[name=revision]').count()>0);
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));
   if(output)await page.screenshot({path:path.join(output,'bo-prazos-'+width+'.png'),fullPage:true});
   console.log('PASS policy '+width+'px: actual preview view, CSRF/revision, no overflow');
   await page.setContent(settings);
   assert.equal(await page.locator('[name="repair_settings_present"]').count(),1);
   await page.locator('[name="repair_settings[warranty_months]"]').fill('24');
   assert.equal(await page.locator('[name="repair_settings[warranty_months]"]').inputValue(),'24');
   assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth));assert.deepEqual(errors,[]);
   if(output)await page.screenshot({path:path.join(output,'bo-artigo-reparacao-'+width+'.png'),fullPage:true});
   console.log('PASS product tab '+width+'px: settings editable, no overflow; no uncaught JS errors');await page.close();
  }
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;}).finally(()=>{for(const n of fs.readdirSync(temporary))fs.unlinkSync(path.join(temporary,n));fs.rmdirSync(temporary);});
