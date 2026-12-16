// Browser-only fixtures: every request is intercepted. No live site, DB or SMTP.
const fs = require('fs');
const path = require('path');
const assert = require('assert');
const {chromium} = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const root = path.resolve(__dirname, '..');
const html = '<!doctype html><html lang="pt"><meta charset="utf-8"><main class="db-rre-page"><div class="product-info"><form id="form_repara"><input id="prod_id" name="prod_id" value="115852"><input name="r_nome" value="Cliente teste"><input id="m_termos" name="m_termos" type="checkbox" checked><input id="m_termos1" name="m_termos1" type="checkbox" checked><label><input type="radio" name="r_payment_choice" value="later" checked>Pagar após a reparação</label><label><input type="radio" name="r_payment_choice" value="now">Pagar agora</label><section id="passo3"><button type="button" onclick="passo4()">Solicitar recolha</button></section></form></div></main></html>';
const registered = {ok:true, state:'registered', id:17, reference:'REP-17', message:'O seu pedido ficou registado.', mail:{staff:'accepted',copy:'accepted',customer:'pending'}};
(async () => {
    const browser = await chromium.launch({headless:true, channel:"msedge"});
    try {
        for (const mode of ['success','lost_response','validation','unconfirmed','reload','pay_now','pay_now_reload','pay_now_lost']) {
            const payNow=mode.startsWith('pay_now'), reloading=mode==='reload'||mode==='pay_now_reload';
            const page = await browser.newPage({viewport:{width:1280,height:900}});
            let calls = [], resolveSubmit;
            await page.route('https://repair.example.test/**', async route => {
                const req = route.request();
                if (req.url().endsWith('/ajax/repair_checkout.php')) {
                    const input = new URLSearchParams(req.postData());
                    assert.equal(req.method(),'POST');
                    assert.equal(input.get('token'),reloading?'a'.repeat(64):calls.find(c=>c.action==='submit').token);
                    await route.fulfill({contentType:'text/html',body:'<!doctype html><title>Checkout existente</title><p>Checkout de teste</p>'});return;
                }
                if (req.method() !== 'POST') { await route.fulfill({contentType:'text/html',body:html}); return; }
                const input = new URLSearchParams(req.postData());
                const action = input.get('r_action'); if(payNow && action==='submit') assert.equal(input.get('r_payment_choice'),'now'); calls.push({action,token:input.get('r_submission_token')});
                if (action==='submit') {
                    await new Promise(resolve => {resolveSubmit=resolve;});
                    if (mode==='validation') {await route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({ok:false,state:'validation_error',message:'Preencha a morada.'})});return;}
                    if (mode==='lost_response' || mode==='unconfirmed' || mode==='pay_now_lost') {await route.fulfill({status:504,body:'Gateway timeout'});return;}
                }
                // Notification failure cannot change a registered success panel.
                if (action==='notify') {await route.fulfill({status:504,body:'Gateway timeout'});return;}
                await route.fulfill({contentType:'application/json',body:JSON.stringify(mode==='unconfirmed'?{ok:false,state:'not_found'}:{...registered,state:payNow?'checkout_pending':'registered',payment_choice:payNow?'now':'later'})});
            });
            async function scripts() {
                await page.addScriptTag({content:fs.readFileSync(path.join(root,'layout/dotbright/css/css_external/jquery-1.11.0.min.js'),'utf8')});
                await page.addStyleTag({content:fs.readFileSync(path.join(root,'layout/dotbright/css/repair-customer-panel.css'),'utf8')});
                await page.addScriptTag({content:fs.readFileSync(path.join(root,'layout/dotbright/js/repair-submission.js'),'utf8')});
            }
            await page.goto('https://repair.example.test/product');
            if(reloading)await page.evaluate(()=>sessionStorage.setItem('dotbright-repair-submission-115852',JSON.stringify({token:'a'.repeat(64)})));
            await scripts();
            if (!reloading) {
                if(payNow) await page.check('[name=r_payment_choice][value=now]');
                await page.evaluate(()=>{window.passo4();window.passo4();});
                await page.waitForFunction(()=>document.querySelector('.db-repair-result').dataset.state==='loading');
                assert.equal(await page.locator('#form_repara').isVisible(),false);
                await page.waitForFunction(()=>document.querySelector('.db-repair-result').getAttribute('aria-busy')==='true');
                while(!resolveSubmit)await new Promise(r=>setTimeout(r,10));
                assert.equal(calls.filter(c=>c.action==='submit').length,1);
                resolveSubmit();
            }
            if(payNow) {
                await page.waitForURL('https://repair.example.test/ajax/repair_checkout.php');
                assert.equal(calls.filter(c=>c.action==='submit').length,reloading?0:1);
                assert.equal(calls.filter(c=>c.action==='notify').length,0);
                await page.close();continue;
            }
            const expected=mode==='validation'?'error':mode==='unconfirmed'?'unconfirmed':'success';
            await page.waitForFunction(expected=>document.querySelector('.db-repair-result').dataset.state===expected,expected);
            if(expected==='success') {
                assert.equal(await page.locator('.db-repair-result-reference').innerText(),'REP-17');
                await page.evaluate(()=>window.passo4());
                assert.equal(calls.filter(c=>c.action==='submit').length,mode==='reload'?0:1);
                if(mode==='success') {
                    await page.screenshot({path:path.join(process.env.TEMP,'dotbright-repair-success-desktop.png')});
                    await page.setViewportSize({width:390,height:844});
                    assert(await page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth));
                    await page.screenshot({path:path.join(process.env.TEMP,'dotbright-repair-success-mobile.png')});
                }
            }
            if(mode==='unconfirmed') {
                await page.getByRole('button',{name:'Repetir envio com segurança'}).click();
                while(calls.filter(c=>c.action==='submit').length<2)await new Promise(r=>setTimeout(r,10));
                assert.equal(calls[0].token,calls[calls.length-1].token);
                resolveSubmit();
            }
            if(mode==='validation') {
                await page.getByRole('button',{name:'Voltar e corrigir'}).click();
                assert(await page.locator('#form_repara').isVisible());
            }
            await page.close();
        }
        console.log('PASS: dedicated loading/success/error panels, duplicate click blocking, 504 recovery, notification isolation, safe retry token, reload recovery and mobile layout. All HTTP requests mocked.');
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
