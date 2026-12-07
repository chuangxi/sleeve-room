/* SleeveRoom gallery. Visual inspiration: david-cako/scrobble-shelf. */
(() => {
  'use strict';
  const shelf=document.querySelector('#scrobble-shelf');
  const collator=new Intl.Collator('en',{sensitivity:'base',numeric:true});
  let albums=window.SHELF_COLLECTION||[], keyboard=false, fetching=false;
  function element(tag,className,text){const node=document.createElement(tag);if(className)node.className=className;if(text!==undefined)node.textContent=text;return node;}
  function external(link,url,label){link.href=url;link.target='_blank';link.rel='noopener noreferrer';link.setAttribute('aria-label',label);return link;}
  function artists(){const groups=new Map();for(const album of albums){let group=groups.get(album.artist);if(!group){group={name:album.artist,url:null,image:null,albums:[]};groups.set(album.artist,group);}group.albums.push(album);group.url||=album.artistUrl;group.image||=album.artistImage;}return [...groups.values()].sort((a,b)=>collator.compare(a.name,b.name));}
  function view(){if(location.hash==='#artists')return {artists:true};try{return {artist:location.hash.startsWith('#artist=')?decodeURIComponent(location.hash.slice(8)):null};}catch{return {};}}
  function artwork(source,alt,fallback){const image=element('img');image.src=source;image.alt=alt;image.width=image.height=600;image.loading='lazy';image.decoding='async';image.referrerPolicy='no-referrer';image.addEventListener('error',()=>image.replaceWith(fallback()),{once:true});return image;}
  function placeholder(name){return element('div','portrait-placeholder',name.split(/\s+/).map(part=>part[0]).slice(0,2).join(''));}
  function card(data,isArtist){
    const name=isArtist?data.name:data.album,person=isArtist?data.name:data.artist;
    const node=element('article','shelf-item'+(isArtist?' artist-card':''));node.tabIndex=0;node.setAttribute('aria-label',isArtist?`Browse collected albums by ${name}`:`${name} — ${person}`);
    const destination=isArtist?'#artist='+encodeURIComponent(name):data.url;
    const link=element(destination?'a':'div','album-link');
    if(destination){link.href=destination;link.tabIndex=-1;if(!isArtist)external(link,destination,`Open album on NetEase Music: ${name}`);else link.setAttribute('aria-label',`View ${data.albums.length} collected albums by ${name}`);}
    const id=(data.url||'').match(/[?&]id=(\d+)/)?.[1];
    const source=isArtist?(data.image||(window.ARTIST_PORTRAITS||{})[id]?.avatar):data.coverArt;
    link.append(source?artwork(source,isArtist?`${name} artist portrait`:`${name} album cover`,()=>placeholder(name)):placeholder(name));
    const details=element('div','shelf-item-contents');
    if(isArtist){const label=element(data.url?'a':'span','shelf-artist',name);label.title=name;if(data.url)external(label,data.url,`Open artist on NetEase Music: ${name}`);details.append(label,element('span','artist-album-count',`${data.albums.length} album${data.albums.length===1?'':'s'}`));}
    else{const title=element('span','shelf-title',name);title.title=name;const label=element(data.artistUrl?'a':'span','shelf-artist',person);label.title=person;if(data.artistUrl)external(label,data.artistUrl,`Open artist on NetEase Music: ${person}`);details.append(title,label);}
    node.append(link,details);return node;
  }
  function reset(settle=false){for(const node of shelf.children){if(node.classList.contains('is-hovered')||node.classList.contains('is-keyboard-focused'))node.classList.toggle('is-settled',settle);node.classList.remove('is-hovered','is-keyboard-focused');}if(document.activeElement?.closest('.shelf-item'))document.activeElement.blur();}
  function render(){
    const current=view(),people=artists(),records=current.artist?albums.filter(album=>album.artist===current.artist):albums;
    shelf.replaceChildren(...(current.artists?people:records).map(record=>card(record,!!current.artists)));
    document.querySelector('#album-count').textContent=albums.length;document.querySelector('#artist-count').textContent=people.length;
    for(const [selector,active]of[['#albums-tab',!current.artists],['#artists-tab',current.artists]]){const link=document.querySelector(selector);if(active)link.setAttribute('aria-current','page');else link.removeAttribute('aria-current');}
    document.querySelector('#artist-context').hidden=!current.artist;document.querySelector('#selected-artist').textContent=current.artist||'';document.querySelector('#filtered-count').textContent=`${records.length} album${records.length===1?'':'s'}`;
    const count=current.artists?people.length:records.length;document.querySelector('#empty').hidden=count!==0;shelf.hidden=count===0;
    shelf.setAttribute('aria-label',current.artists?'Collected artists':current.artist?`Collected albums by ${current.artist}`:'My album collection');
    document.querySelector('#collection-status').textContent=current.artists?`${people.length} artists`:current.artist?`${records.length} albums · ${current.artist}`:`${albums.length} albums · ${people.length} artists`;
    document.title=`what I'm listening to — ${current.artists?'Artists':current.artist||'My Albums'}`;
  }
  shelf.addEventListener('pointerover',event=>{if(event.pointerType!=='mouse'&&event.pointerType!=='pen')return;const node=event.target.closest('.shelf-item');if(node){node.classList.remove('is-settled');node.classList.add('is-hovered');}});
  shelf.addEventListener('pointerout',event=>{const node=event.target.closest('.shelf-item');if(node&&!node.contains(event.relatedTarget)){node.classList.remove('is-hovered','is-settled');}});
  shelf.addEventListener('pointermove',event=>{if(event.pointerType==='mouse'){const node=event.target.closest('.shelf-item');if(node){node.classList.remove('is-settled');node.classList.add('is-hovered');}}});
  shelf.addEventListener('focusin',event=>{if(keyboard)event.target.closest('.shelf-item')?.classList.add('is-keyboard-focused');});
  shelf.addEventListener('focusout',event=>{const node=event.target.closest('.shelf-item');if(node&&!node.contains(event.relatedTarget))node.classList.remove('is-keyboard-focused');});
  shelf.addEventListener('click',event=>{if(event.target.closest('a'))reset(true);});
  document.addEventListener('pointerdown',event=>{keyboard=false;if(!event.target.closest('.shelf-item'))reset();},true);
  document.addEventListener('keydown',event=>{
    keyboard=true;if(event.target.closest('input,textarea,select,button,.shelf-artist')||event.metaKey||event.ctrlKey||event.altKey)return;
    const nodes=[...shelf.children];if(!nodes.length)return;const active=document.activeElement?.closest('.shelf-item'),index=nodes.indexOf(active);
    if(event.key==='Escape'){reset();return;}
    if(event.key==='Enter'&&active){active.querySelector('.album-link[href]')?.click();event.preventDefault();return;}
    if(!['ArrowLeft','ArrowRight','ArrowUp','ArrowDown'].includes(event.key))return;
    if(index<0&&event.target.closest('a'))return;
    const columns=getComputedStyle(shelf).gridTemplateColumns.split(' ').length;
    const delta={ArrowLeft:-1,ArrowRight:1,ArrowUp:-columns,ArrowDown:columns}[event.key];
    const target=nodes[index<0?0:Math.max(0,Math.min(nodes.length-1,index+delta))];reset();target.classList.add('is-keyboard-focused');target.focus({preventScroll:true});
    const bounds=target.getBoundingClientRect();if(bounds.top<24||bounds.bottom>innerHeight-24)target.scrollIntoView({block:'nearest',behavior:matchMedia('(prefers-reduced-motion:reduce)').matches?'instant':'smooth'});event.preventDefault();
  });
  async function refresh(){if(fetching||location.protocol==='file:'||(window.SHELF_STATIC_ONLY&&!window.SHELF_API_URL))return;fetching=true;try{const response=await fetch(window.SHELF_API_URL||'/api/albums',{cache:'no-store'});if(!response.ok)return;const data=await response.json();if(data.initialized===false||!Array.isArray(data.albums)||JSON.stringify(data.albums)===JSON.stringify(albums))return;albums=data.albums;render();}catch{/* The bundled demo remains available when the API is offline. */}finally{fetching=false;}}
  window.addEventListener('hashchange',()=>{render();window.scrollTo({top:0,behavior:'instant'});});
  for(const event of ['blur','pagehide','pageshow'])window.addEventListener(event,()=>reset(true));
  window.addEventListener('focus',()=>{reset(true);refresh();});document.addEventListener('visibilitychange',()=>{reset(true);if(!document.hidden)refresh();});window.addEventListener('storage',event=>{if(event.key==='shelf-updated')refresh();});
  render();refresh();
})();
