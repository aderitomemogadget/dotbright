// Isolated browser fixtures. No live DB, cart, uploads or server writes.
// Set PLAYWRIGHT_PATH to an installed playwright-core package and run with Node.
const fs = require('fs'), path = require('path'), assert = require('assert/strict');
const { chromium } = require(process.env.PLAYWRIGHT_PATH || 'playwright');
const root = path.resolve(__dirname, '..');
const read = p => fs.readFileSync(path.join(root, p), 'utf8');
const output = process.env.CATALOG_SCREENSHOTS;
function check(test, label) { assert.ok(test, label); console.log('PASS ' + label); }
(async () => {
 const browser = await chromium.launch({channel: 'msedge', headless: true});
 try {
 const page = await browser.newPage({viewport: {width: 1440, height: 1000}});
 const errors = []; page.on('pageerror', e => errors.push(e.message));
 await page.route('**/*', route => route.abort()); // Fixtures must never contact the live site.
 const filterSource = read('external_api/site/filtros/filter.js');
 const setup = filterSource.slice(0, filterSource.indexOf('function constroi_filtros()'));
 const renderer = filterSource.slice(filterSource.indexOf('function setProducts()'), filterSource.indexOf('function show_img('));
 await page.setContent(`<style>body{margin:24px;background:#f6f7f8;font-family:Arial}.cat_wrap{display:flex;gap:24px}.left-col{width:260px;flex-shrink:0}.right-col{flex:1;min-width:0}#product_show{list-style:none;padding:0}.prd_d{position:relative}select,input{padding:10px}@media(max-width:1080px){body{margin:12px}.cat_wrap{display:block}.left-col{width:100%}}</style>
 <main><h1>Seminovos — pré-visualização local</h1><p>Dados de demonstração; ações simuladas.</p>
 <input id="search_box" placeholder="Pesquisar"><select id="product_sort"><option value="price">Preço</option></select><select id="f_visualizacao"><option value="12">12</option></select><select id="f_stock"><option value="0">Todos</option></select>
 <div class="cat_wrap"><aside class="left-col" id="filtros_left"><div class="filtros_wrapper"><div class="filtro-caracteristicas"><ul id="c_l"></ul></div><div class="filtro-preco"><div id="range"></div></div></div></aside><div class="right-col catprod_wrap"><div class="paginacao"></div><span class="product_results"></span><div id="product_show"></div></div></div></main>`);
 await page.addStyleTag({path:path.join(root,'layout/dotbright/css/catalog-cards.css')});
 await page.addStyleTag({path:path.join(root,'layout/dotbright/css/catalog-filters.css')});
 await page.addScriptTag({path:path.join(root,'external_api/jquery-1.12.3.min.js')});
 await page.addScriptTag({content:setup + renderer});
 await page.addScriptTag({path:path.join(root,'layout/dotbright/js/bloco_produto.js')});
 await page.addScriptTag({path:path.join(root,'layout/dotbright/js/catalog-filters.js')});
 await page.evaluate(() => {
  Object.assign(window, {SITE_HTTP_URL:'/',SITE_HTTP_AJAX_URL:'/fixture/',TEM_ENC_SEM_STOCK:0,HOME:'0',produto_ativo:'',currentpage:1,rowsPerPage:12,sortOrder:2,minPrice2:0,maxPrice2:9999});
  window.readCookie=()=>null; window.numberformat=n=>Number(n).toFixed(2)+' €';
  window.displayFilters2=window.setPagination=window.show_proms=window.markrow=()=>{};
  $.cookies={set:()=>{},get:()=>null}; $.ajax=options=>options.success([]);
  window.fixtureActions={cart:0,wish:0}; window.adicionarCarrinhoProduto=(id,q)=>{fixtureActions.cart+=q};window.addProductWishList=()=>fixtureActions.wish++;
  const filter=(group,id,name,value)=>({c_id:group+'_'+id,cat_name:name,cat:value,cat_order:group,value_order:id});
  window.products=Array.from({length:10},(_,i)=>({id:i+1,a1:i+1,ord:i,title:'(SEMINOVO) IPHONE '+(12+i)+' 128GB BLACK GRAU: '+(i%2?'B':'A+')+' BAT: 90%',ref:'PHONE'+i,price:200+i*50,price_riscado:0,stock:1,carrinho:1,fl:0,caminho:'#product-'+i,image:'data:image/svg+xml,'+encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="80" height="140"><rect x="8" y="4" width="64" height="130" rx="12" fill="#d5dce2" stroke="#555"/><rect x="14" y="10" width="52" height="115" rx="8" fill="#b1c6d6"/></svg>'),c:[filter(3,i+1,'Modelo','Modelo '+i),filter(4,i%2+1,'Grau',i%2?'B':'A+'),filter(5,i%3+1,'Capacidade',['128 GB','256 GB','512 GB'][i%3])],f:[]}));
  setProducts();
 });
 // Use the real delegated site.js cart-handler body, bound once in the fixture.
 const site = read('layout/dotbright/js/site.js');
 const start=site.indexOf('$(".prodby").live('),end=site.indexOf('\n\t});',start);
 check(start>=0&&end>start,'existing delegated cart handler found');
 await page.addScriptTag({content:site.slice(start,end+6).replace('$(".prodby").live(', '$(document).on(\'click\', \'.prodby\', ').replace("'click', function()", 'function()')});
 check(await page.locator('.db-catalog-card').count()===10,'actual legacy renderer displays the new cards');
 await page.locator('#product_show .prodby').first().click();
 check(await page.evaluate(()=>fixtureActions.cart)===1,'one click adds exactly one unit');
 await page.locator('.db-card-wish').first().click();
 check(await page.evaluate(()=>fixtureActions.wish)===1,'favorites action is retained');
 await page.evaluate(()=>{setProducts();setProducts();});
 await page.locator('#product_show .prodby').first().click();
 check(await page.evaluate(()=>fixtureActions.cart)===2,'repeated renders do not duplicate the cart handler');
 check(await page.locator('.db-filter-section').count()===3,'arbitrary DB groups appear once');
 await page.locator('input[value="4_1"]').check();
 check(await page.locator('.db-catalog-card').count()===5,'one grade filters the catalogue');
 await page.locator('input[value="4_2"]').check();
 check(await page.locator('.db-catalog-card').count()===10,'values in the same group use OR');
 await page.locator('input[value="5_1"]').check();
 check(await page.locator('.db-catalog-card').count()===4,'different groups use AND');
 await page.locator('.db-filter-reset').click();
 await page.locator('.db-filter-more').click();
 check(await page.locator('.db-filter-section').first().getAttribute('class').then(x=>x.includes('db-filter-expanded')),'show all expands additional values');
 await page.locator('#search_box').fill('IPHONE 21'); await page.evaluate(()=>{currentpage=1;setProducts();});
 check(await page.locator('.db-catalog-card').count()===1,'search remains functional');
 await page.locator('#search_box').fill('missing'); await page.evaluate(()=>setProducts());
 check(await page.locator('#product_show').innerText().then(x=>x.includes('Não foram encontrados')),'empty results render safely');
 await page.locator('#search_box').fill(''); await page.evaluate(()=>{minPrice2=300;maxPrice2=400;setProducts();});
 check(await page.locator('.db-catalog-card').count()===3,'price interval is preserved');
 await page.evaluate(()=>{minPrice2=0;maxPrice2=9999;rowsPerPage=3;currentpage=2;setProducts();});
 check(await page.locator('.db-catalog-card').count()===3 && await page.locator('.product_button_next').count()===1,'pagination limits the cards and keeps next control');
 await page.evaluate(()=>{rowsPerPage=12;currentpage=1;sortOrder=3;setProducts();});
 check(await page.locator('.db-catalog-card').first().getAttribute('id')==='prd_d_10','price sorting remains functional');
 for(const [name,width] of [['desktop',1440],['tablet',900],['mobile',390]]){
  await page.setViewportSize({width,height:1100});
  check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'catalogue has no horizontal overflow at '+width+'px');
  if(output){fs.mkdirSync(output,{recursive:true});await page.screenshot({path:path.join(output,'catalog-'+name+'.png'),fullPage:true});}
 }
 await page.evaluate(()=>{DotbrightCatalogFilters={prepare:()=>{throw Error('fixture failure')},apply:()=>{throw Error('fixture failure')}};setProducts();});
 check(await page.locator('.db-catalog-card').count()===10,'optional filter failure cannot block the product listing');
 await page.evaluate(()=>{DotbrightCatalogFilters={};setProducts();});
 check(await page.locator('.db-catalog-card').count()===10,'an old filter module remains compatible');
 await page.evaluate(()=>{
  const out=catalogProductCard({...products[0],stock:0});document.querySelector('#product_show').innerHTML=out;
 });
 check(await page.locator('.fancy_stock').count()===1 && await page.locator('#product_show .prodby').count()===0,'out of stock cards retain the alert action');
 await page.setViewportSize({width:1200,height:950});
 await page.setContent(`<style>body{margin:20px;font-family:Arial}table{width:100%}#content{max-width:1000px}input,select,textarea{box-sizing:border-box;max-width:100%}</style><div id="content"><form class="db-family-editor"><div class="panel-heading">Categoria</div><input type="hidden" name="m_lang" value="pt"><div id="masterdiv"><table><tr>${[1,5,2,4].map((id,i)=>'<td id="pinta'+id+'" onclick="showTab('+id+')">'+['Categoria','Site','Imagens','Margens'][i]+'</td>').join('')}</tr></table>
 <div class="submenu" id="sub1" style="display:block"><table class="border1 db-family-fields"><tr><td></td><td>Nome</td><td><input name="cabecalho" value="SEMINOVOS"></td><td></td></tr><tr><td></td><td>Ativar</td><td><input type="checkbox" name="visivel" value="1" checked></td><td></td></tr><tr><td></td><td>Texto legado</td><td><textarea name="texto">Texto preservado</textarea></td><td></td></tr></table></div>
 <div class="submenu" id="sub5" style="display:none"><fieldset class="db-family-catalog-header"><legend>Cabeçalho do catálogo</legend><input name="catalogo_header_present" type="hidden" value="1"><label>Título</label><input class="form-control" name="catalogo_titulo" value="Seminovos"><label>Texto de apresentação</label><textarea class="form-control" name="catalogo_texto">Equipamentos 100% funcionais</textarea><label>Banner</label><img class="db-family-banner-preview" alt="Banner" width="1600" height="480" src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='1600' height='480'%3E%3Crect width='1600' height='480' fill='%23ff951a'/%3E%3C/svg%3E"><input type="file" name="catalogo_banner"><label><input type="checkbox" name="catalogo_banner_apagar" value="1">Remover banner</label></fieldset></div>
 <div class="submenu" id="sub2" style="display:none"><table class="border1"><tr><td><input type="file" name="img_peq1"><label><input name="Apagar_img1" type="checkbox" value="1">Apagar imagem</label></td></tr></table></div>
 <div class="submenu" id="sub4" style="display:none"><table class="border1"><tr><td></td><td>Margem</td><td><input name="Margem_formula" value="12"></td><td></td></tr></table></div></div><button type="submit">Gravar</button></form></div><script>function showTab(id){document.querySelectorAll('.submenu').forEach(n=>n.style.display=n.id==='sub'+id?'block':'none')}</script>`);
 const originalFields=await page.evaluate(()=>Array.from(document.querySelector('form').elements).map(n=>n.name).sort());
 await page.addStyleTag({path:path.join(root,'admin/products/products-families-layout.css')});
 await page.addStyleTag({path:path.join(root,'admin/layout/admin-ui-polish.css')});
 await page.addScriptTag({path:path.join(root,'admin/products/products-families-layout.js')});
 check(await page.locator('.dbf-ready').count()===1,'BO layout enhances the existing form');
 assert.deepEqual(await page.evaluate(()=>Array.from(document.querySelector('form').elements).map(n=>n.name).sort()),originalFields);
 console.log('PASS BO layout preserves every control and form owner');
 await page.locator('#pinta5').click();
 check(await page.locator('#sub5').isVisible(),'dedicated Site tab is accessible');
 for(const [name,width] of [['desktop',1200],['mobile',390]]){
  await page.setViewportSize({width,height:950});
  check(await page.locator('.db-family-banner-preview').evaluate(n=>n.getBoundingClientRect().width<=640 && n.getBoundingClientRect().height<=180),'BO banner preview stays bounded at '+width+'px');
  check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'BO fixture has no horizontal overflow at '+width+'px');
  if(output)await page.screenshot({path:path.join(output,'bo-site-'+name+'.png'),fullPage:true});
 }
 await page.locator('input[name="catalogo_banner_apagar"]').check();
 check(await page.evaluate(()=>new FormData(document.querySelector('form')).get('catalogo_banner_apagar')==='1'),'explicit banner removal remains in the submitted form');
 await page.locator('#pinta4').click();
 check(await page.locator('[name="Margem_formula"]').inputValue()==='12','Margens tab retains its existing values');
 await page.locator('#pinta2').click();
 check(await page.locator('[name="img_peq1"]').isVisible(),'Imagens tab retains its upload control');
 // Minimal product markup with the actual PHP presentation wrapper and actual JS/CSS.
 const cp=require('child_process');
 const productMarkup=`<div id="part1"><div class="product-single"><div class="left"><div class="product-gallery-block"><ul class="product-gallery"><li><a href="#photo"><img class="zoom" alt="Equipamento" src="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='220' height='360'%3E%3Crect x='25' y='10' width='170' height='340' rx='25' fill='%23adc4d5' stroke='%23555'/%3E%3C/svg%3E"></a></li></ul></div></div><div class="right"><div class="product-info"><div class="product-info-header"><h1>Equipamento</h1></div><div id="prod_info_dt">Dados antigos</div><div class="product-purchase-container"><div class="our_price_display"><span>PVP:</span><span>499,00 €</span></div><div class="db-payment-options">Opções de pagamento existentes</div><form class="product-form"><input id="quantity" value="1"><button type="button" onclick="adicionarCarrinhoProdutoOpcoes(1,1)"><span>Comprar</span></button></form></div></div></div></div><div class="horizontalTab"><div class="resp-tabs-container"><div>Ficha técnica preservada</div></div></div></div>`;
 const php=process.env.PHP_BINARY || 'C:/xampp/php/php.exe';
 const phpFile=path.join(root,'layout/dotbright/code/seminovo_detail.php').replaceAll('\\','/');
 const fixtureProduct={fam_id:163,prod_id:1,prod_nome:'(SEMINOVO) IPHONE 15 128GB BLACK',prod_estado:'A+',prod_bateria:'86',prod_garantia:'Garantia específica de demonstração',prod_tempo_entrega:'Prazo definido no produto',prod_precos:{STOCK:1}};
 const wrapper=cp.execFileSync(php,['-r',`require '${phpFile}'; $GLOBALS['site_http_url']=''; $p=json_decode(base64_decode('${Buffer.from(JSON.stringify(fixtureProduct)).toString('base64')}'),true); echo dotbright_seminovo_detail($p,base64_decode('${Buffer.from(productMarkup).toString('base64')}'));`],{encoding:'utf8'});
 await page.setContent('<style>body{margin:20px;font-family:Arial}.product-single{display:flex;gap:24px}.left,.right{min-width:0;width:50%}img{max-width:100%}@media(max-width:767px){.product-single{display:block}.left,.right{width:100%}}</style>'+wrapper.replace(/<script[^>]+src=[^>]+><\/script>/g,''));
 await page.addStyleTag({path:path.join(root,'layout/dotbright/css/seminovo-product.css')});
 await page.addStyleTag({path:path.join(root,'layout/dotbright/css/catalog-cards.css')});
 await page.addScriptTag({path:path.join(root,'layout/dotbright/js/bloco_produto.js')});
 await page.addScriptTag({content:'window.semiCart=0;window.adicionarCarrinhoProdutoOpcoes=()=>semiCart++;window.addProductWishList=()=>{};'});
 await page.addScriptTag({path:path.join(root,'layout/dotbright/js/seminovo-product.js')});
 check(await page.locator('.db-semi-ready').count()===1,'seminovo JS enhances the PHP presentation wrapper');
 check(await page.locator('.db-semi-battery').innerText().then(x=>x.includes('86%')),'seminovo battery comes from product data');
 check(await page.locator('.db-semi-warranty').innerText().then(x=>x.includes('Garantia específica')),'seminovo warranty comes from product data');
 check(await page.locator('.db-payment-options').innerText()==='Opções de pagamento existentes','existing payment markup survives the presentation');
 await page.locator('.db-semi-cart').click();
 check(await page.evaluate(()=>semiCart)===1,'seminovo retains its original purchase action');
 await page.getByRole('tab',{name:'Características técnicas'}).click();
 check(await page.getByRole('tabpanel').filter({visible:true}).innerText().then(x=>x.includes('Ficha técnica preservada')),'technical content survives the tab layout');
 for(const [name,width] of [['desktop',1440],['tablet',900],['mobile',390]]){
  await page.setViewportSize({width,height:1100});
  check(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth),'seminovo fixture has no horizontal overflow at '+width+'px');
  if(output)await page.screenshot({path:path.join(output,'seminovo-'+name+'.png'),fullPage:true});
 }
 check(errors.length===0,'browser fixtures have no uncaught JavaScript errors: '+errors.join('; '));
 } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
