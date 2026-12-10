// Run with Node; requires PHP_BINARY or the local XAMPP PHP executable.
const fs=require('fs'),path=require('path'),os=require('os'),cp=require('child_process'),assert=require('assert/strict'),net=require('net');
const root=path.resolve(__dirname,'..'),dir=fs.mkdtempSync(path.join(os.tmpdir(),'dotbright-upload-'));
const image=fs.readFileSync(path.join(root,'files/products_families/7_catalogo_pt_1b4bfdbed14b5fc0.png'));
const owned=()=>fs.readdirSync(path.join(root,'files/products_families')).filter(n=>/^999999999_catalogo_pt_[a-f0-9]{16}\.png$/.test(n));
function check(test,label){assert.ok(test,label);console.log('PASS '+label);}
(async()=>{
 check(owned().length===0,'upload fixture has no existing category files');
 const port=await new Promise(resolve=>{const s=net.createServer();s.listen(0,'127.0.0.1',()=>{const p=s.address().port;s.close(()=>resolve(p));});});
 const host='http://127.0.0.1:'+port,php=cp.spawn(process.env.PHP_BINARY||'C:/xampp/php/php.exe',['-d','upload_max_filesize=12M','-d','post_max_size=16M','-S','127.0.0.1:'+port,'-t',dir,path.join(__dirname,'catalog_upload.php')],{env:{...process.env,CATALOG_UPLOAD_STATE:path.join(dir,'state.json')},stdio:'ignore'});
 const send=async(file,fields={},query='')=>{const form=new FormData();for(const [k,v]of Object.entries({catalogo_header_present:'1',catalogo_titulo:'Título',catalogo_texto:'Texto',...fields}))form.set(k,v);if(file)form.set('catalogo_banner',new Blob([file],{type:'image/png'}),'upload.png');const response=await fetch(host+'/'+query,{method:'POST',body:form});return {status:response.status,...await response.json()};};
 try{
  for(let i=0;i<50;i++){try{await fetch(host);break;}catch{await new Promise(r=>setTimeout(r,100));}}
  let r=await send(image),first=r.state.catalogo_banner;
  check(r.ok&&owned().includes(first),'a real multipart PNG upload is saved with a generated name');
  r=await send(null);check(r.ok&&r.state.catalogo_banner===first,'saving text preserves the uploaded banner');
  r=await send(Buffer.from('<?php echo "not an image";'));check(r.status===400&&owned().length===1,'an image extension cannot disguise a script');
  r=await send(Buffer.alloc(8*1024*1024+1));check(r.status===400&&owned().length===1,'uploads above 8 MB are rejected');
  r=await send(image,{},'?fail=1');check(!r.ok&&owned().length===1&&r.state.catalogo_banner===first,'a failed database save removes the new upload and preserves the old banner');
  r=await send(image);check(r.ok&&r.state.catalogo_banner!==first&&!owned().includes(first)&&owned().length===1,'replacing a banner removes only the superseded category banner');
  r=await send(null,{catalogo_banner_apagar:'1'});check(r.ok&&r.state.catalogo_banner===''&&owned().length===0,'explicit removal clears the value and removes the owned file');
 }finally{php.kill();for(const name of owned())fs.unlinkSync(path.join(root,'files/products_families',name));for(const name of fs.readdirSync(dir))fs.unlinkSync(path.join(dir,name));fs.rmdirSync(dir);}
})().catch(error=>{console.error(error);process.exitCode=1;});
