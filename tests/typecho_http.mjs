import {pathToFileURL} from 'node:url';
const modules=process.env.PHP_WASM_MODULES||'/tmp/sleeve-room-qa/node_modules';
const {PHP,PHPRequestHandler,FileLockManagerInMemory,setPhpIniEntries}=await import(pathToFileURL(`${modules}/@php-wasm/universal/index.js`));
const {loadNodeRuntime,createNodeFsMountHandler}=await import(pathToFileURL(`${modules}/@php-wasm/node/index.js`));
import fs from 'node:fs';
import assert from 'node:assert/strict';
import http from 'node:http';
const root=fs.realpathSync(process.argv[2]||'/tmp/sleeve-room-qa/typecho-1.3.0');
assert.ok(root.startsWith('/tmp/')||root.startsWith('/private/tmp/'),'Use only a disposable installation under /tmp');
const php = new PHP(await loadNodeRuntime('7.4',{emscriptenOptions:{processId:1},fileLockManager:new FileLockManagerInMemory()}));
await php.mount('/var/www',createNodeFsMountHandler(root));
if(process.env.NETEASE_LIVE==='1'||fs.existsSync(root+'/qa-ca.pem'))await setPhpIniEntries(php,{'curl.cainfo':'/var/www/qa-ca.pem'});
const handler=new PHPRequestHandler({php,documentRoot:'/var/www',absoluteUrl:'http://127.0.0.1:8781',cookieStore:false});
const endpoint='/index.php/action/sleeve-room';
const seedCount=JSON.parse(fs.readFileSync(new URL('../scrobble_shelf.json',import.meta.url),'utf8')).length;
const jars={};
async function request(url, options={}, client='guest'){
 const jar=jars[client]??={};
 const headers={...options.headers};
 if(Object.keys(jar).length)headers.Cookie=Object.entries(jar).map(([k,v])=>`${k}=${v}`).join('; ');
 const body=typeof options.body==='string'?new TextEncoder().encode(options.body):options.body;
 const response=await handler.request({url,...options,headers,body});
 for(const entry of response.headers['set-cookie']??[]){const [pair]=entry.split(';');const index=pair.indexOf('=');jar[pair.slice(0,index)]=pair.slice(index+1);}
 if(response.errors)console.error('PHP:',response.errors);
 return response;
}
function json(response,code=200){assert.equal(response.httpStatusCode,code,response.text.slice(0,800));try{return JSON.parse(response.text);}catch{throw new Error(response.text.slice(0,1500));}}
if(process.env.PREVIEW_ONLY!=='1'){
let publicData=json(await request(`${endpoint}?op=list`));assert.equal(publicData.albums.length,seedCount);assert.ok(!('backups'in publicData));
for(const [op,method]of[['manage','GET'],['export','GET'],['upload','POST'],['save','POST'],['fetch-portrait','POST'],['reorder','POST']])json(await request(`${endpoint}?op=${op}`,{method}),401);
async function login(client){
 const page=await request('/admin/login.php',{},client);assert.equal(page.httpStatusCode,200,page.text.slice(0,500));
 const action=page.text.match(/<form action="([^"]+)"/)[1].replaceAll('&amp;','&');
 const result=await request(action,{method:'POST',headers:{Referer:'http://127.0.0.1:8781/admin/login.php','Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({name:client,password:'qa-test-password'}).toString()},client);
 assert.equal(result.httpStatusCode,302,result.text.slice(0,500));
}
await login('administrator');
const panel=await request('/admin/extending.php?panel=SleeveRoom%2Fpanel.php',{},'administrator');assert.equal(panel.httpStatusCode,200,JSON.stringify({location:panel.headers.location,body:panel.text.slice(0,800)}));
const config=JSON.parse(panel.text.match(/window.MUSIC_SHELF = (.*?);<\/script>/)[1]);assert.ok(config.token);assert.ok(!panel.text.includes('{{'));
const privateData=json(await request(`${endpoint}?op=manage`,{},'administrator'));assert.equal(privateData.albums.length,seedCount);
for(const album of privateData.albums)assert.ok(album.artistImage.startsWith('http://127.0.0.1:8781/music-assets/covers/artist-'));
json(await request(`${endpoint}?op=fetch-portrait`,{method:'POST',headers:{'X-Music-Shelf-Token':config.token,'Content-Type':'application/json'},body:JSON.stringify({artistUrl:'https://127.0.0.1/artist?id=1'})},'administrator'),400);
if(process.env.NETEASE_LIVE==='1'){
 const portrait=json(await request(`${endpoint}?op=fetch-portrait`,{method:'POST',headers:{'X-Music-Shelf-Token':config.token,'Content-Type':'application/json'},body:JSON.stringify({artistUrl:'1132243',artist:''})},'administrator'));
 assert.equal(new URL(portrait.url).pathname,'/music-assets/covers/artist-1132243.webp');
 assert.ok(new URL(portrait.url).searchParams.get('v'));
 assert.equal(portrait.artist,'Men I Trust');assert.equal(portrait.artistId,'1132243');assert.equal(portrait.artistUrl,'https://music.163.com/#/artist?id=1132243');
 const oasis=json(await request(`${endpoint}?op=fetch-portrait`,{method:'POST',headers:{'X-Music-Shelf-Token':config.token,'Content-Type':'application/json'},body:JSON.stringify({artistUrl:'https://music.163.com/#/artist?id=98110',artist:'Oasis'})},'administrator'));
 assert.equal(oasis.artist,'Oasis');assert.equal(new URL(oasis.url).pathname,'/music-assets/covers/artist-98110.webp');
 assert.ok(fs.existsSync(root+'/music-assets/covers/artist-98110.webp'));
 console.log('PASS: live NetEase fetch through authenticated HTTP endpoint, saved as a local server image.');
}
json(await request(`${endpoint}?op=save`,{method:'POST',headers:{'X-Music-Shelf-Token':'wrong','Content-Type':'application/json'},body:'{}'},'administrator'),403);
const file=fs.readFileSync(root+'/usr/plugins/SleeveRoom/seed/covers/32.webp');
const uploaded=json(await request(`${endpoint}?op=upload`,{method:'POST',headers:{'X-Music-Shelf-Token':config.token},body:{title:'HTTP upload test',image:new File([file],'malicious.php',{type:'application/x-php'})}},'administrator'));
assert.ok(uploaded.url.endsWith('.webp'));assert.ok(uploaded.url.includes('/music-assets/covers/'));
const onDisk=fs.readFileSync(root+decodeURIComponent(new URL(uploaded.url).pathname));assert.deepEqual(onDisk,file);
json(await request(`${endpoint}?op=upload`,{method:'POST',headers:{'X-Music-Shelf-Token':config.token},body:{image:new File(['<?php echo 123;'],'fake.png',{type:'image/png'})}},'administrator'),400);
const album={...privateData.albums[0],album:'HTTP saved album',coverArt:uploaded.url};delete album.id;
const save=json(await request(`${endpoint}?op=save`,{method:'POST',headers:{'Content-Type':'application/json','X-Music-Shelf-Token':config.token},body:JSON.stringify({album,position:1,revision:privateData.revision})},'administrator'));
assert.equal(save.albums.length,seedCount+1);
const refreshed=json(await request(`${endpoint}?op=list`));assert.equal(refreshed.albums[0].album,'HTTP saved album');
json(await request(`${endpoint}?op=delete`,{method:'POST',headers:{'Content-Type':'application/json','X-Music-Shelf-Token':config.token},body:JSON.stringify({id:save.savedId,revision:privateData.revision})},'administrator'),409);
const ids=refreshed.albums.map(album=>album.id).reverse();
json(await request(`${endpoint}?op=reorder`,{method:'POST',headers:{'Content-Type':'application/json','X-Music-Shelf-Token':'wrong'},body:JSON.stringify({ids,revision:refreshed.revision})},'administrator'),403);
const reorder=json(await request(`${endpoint}?op=reorder`,{method:'POST',headers:{'Content-Type':'application/json','X-Music-Shelf-Token':config.token},body:JSON.stringify({ids,revision:refreshed.revision})},'administrator'));
assert.deepEqual(reorder.albums.map(album=>album.id),ids);
assert.deepEqual(json(await request(`${endpoint}?op=list`)).albums.map(album=>album.id),ids);
json(await request(`${endpoint}?op=reorder`,{method:'POST',headers:{'Content-Type':'application/json','X-Music-Shelf-Token':config.token},body:JSON.stringify({ids,revision:refreshed.revision})},'administrator'),409);
const exported=await request(`${endpoint}?op=export`,{},'administrator');assert.ok(exported.headers['content-disposition']);assert.equal(json(exported).albums.length,seedCount+1);
await login('subscriber');json(await request(`${endpoint}?op=manage`,{},'subscriber'),401);json(await request(`${endpoint}?op=upload`,{method:'POST'},'subscriber'),401);
console.log('PASS: real Typecho login, subscriber denial, CSRF, multipart upload, content validation, saved image bytes, CRUD, stale-write rejection, public refresh, export, admin HTML.');
}
if(process.env.SERVE==='1'){
 const server=http.createServer(async(req,res)=>{
  try{const chunks=[];for await(const chunk of req)chunks.push(chunk);const response=await handler.request({url:req.url,method:req.method,headers:req.headers,body:chunks.length?new Uint8Array(Buffer.concat(chunks)):undefined});if(response.errors)console.error('PHP response:',response.errors);console.log('HTTP',req.method,req.url.split('?')[0],response.httpStatusCode);res.writeHead(response.httpStatusCode,response.headers);res.end(Buffer.from(response.bytes));}catch(error){console.error(error);res.writeHead(500);res.end('Test server error');}
 });
 server.listen(8781,'127.0.0.1',()=>console.log('Temporary Typecho preview: http://127.0.0.1:8781/admin/login.php'));
}else process.exit(0);
