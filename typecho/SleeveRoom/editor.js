(() => {
  'use strict';
  const config = window.MUSIC_SHELF;
  const $ = selector => document.querySelector(selector);
  const fields = {album:$('#album-name'),artist:$('#artist-name'),url:$('#album-url'),artistUrl:$('#artist-url'),coverArt:$('#cover-url'),artistImage:$('#artist-image')};
  const draftKey = 'sleeve-room-typecho-draft';
  let albums = [], revision = '', backups = [], portraits = {}, selectedId = null, dirty = false, positionDirty = false, busy = false, initialized = false, timer, sorter;
  function status(message, error = false) { $('#form-status').textContent = message; $('#form-status').classList.toggle('error', error); }
  function toast(message) { $('#toast').textContent = message; $('#toast').classList.add('visible'); clearTimeout(timer); timer = setTimeout(() => $('#toast').classList.remove('visible'), 3000); }
  function setBusy(value) { busy = value; document.querySelectorAll('button,input,select').forEach(el => el.disabled = value); updateReorderControls(); }
  function canLeave() { return !dirty || window.confirm('You have unsaved changes. Discard them?'); }
  function notifyGallery() { try { localStorage.setItem('shelf-updated', String(Date.now())); } catch {} }
  function rememberDraft() {
    if (!dirty) return;
    try { sessionStorage.setItem(draftKey, JSON.stringify({selectedId, fields:Object.fromEntries(Object.entries(fields).map(([key,input])=>[key,input.value])),position:$('#album-position').value})); } catch {}
  }
  function endpoint(op) { const url = new URL(config.endpoint, location.href); url.searchParams.set('op', op); return url; }
  async function api(op, data, file) {
    const options = {credentials:'same-origin',cache:'no-store',headers:{'X-Music-Shelf-Token':config.token}};
    if (file) { options.method = 'POST'; options.body = file; }
    else if (data) { options.method = 'POST'; options.headers['Content-Type'] = 'application/json'; options.body = JSON.stringify({...data,revision}); }
    const response = await fetch(endpoint(op), options);
    let result;
    try { result = await response.json(); } catch { throw new Error('Cannot reach Sleeve Room. Check that the plugin is enabled and reload the editor.'); }
    if (!response.ok) {
      if (response.status === 401) rememberDraft();
      const error = new Error(result.error || 'The request failed. Please try again.'); error.status = response.status; throw error;
    }
    return result;
  }
  function snapshot(result) {
    albums = result.albums; revision = result.revision; initialized = result.initialized; backups = result.backups || [];
    $('#import-seed').hidden = initialized;
    $('#seed-note').hidden = initialized;
    renderList(); renderArtists(); renderBackups();
  }
  function renderArtists() {
    const list = $('#artist-names'); list.replaceChildren();
    [...new Set(albums.map(a => a.artist))].sort(new Intl.Collator('en',{sensitivity:'base',numeric:true}).compare).forEach(name => {const option=document.createElement('option');option.value=name;list.append(option);});
    $('#total').textContent = `${albums.length} albums · ${new Set(albums.map(a=>a.artist)).size} artists`;
    $('#album-position').max = albums.length + (selectedId ? 0 : 1);
  }
  function renderList() {
    if(sorter){sorter.destroy();sorter=null;}
    const query = $('#list-search').value.trim().toLocaleLowerCase();
    const visible = albums.filter(a => `${a.album} ${a.artist}`.toLocaleLowerCase().includes(query));
    const list = $('#album-list'); list.replaceChildren(); $('#no-results').hidden = visible.length > 0;
    visible.forEach(album => {
      const row=document.createElement('div');row.className='album-row'+(album.id===selectedId?' selected':'');row.dataset.id=album.id;
      const handle=document.createElement('button');handle.type='button';handle.className='drag-handle';
      handle.setAttribute('aria-label',`Reorder ${album.album}`);handle.setAttribute('aria-keyshortcuts','ArrowUp ArrowDown');handle.title='Drag to reorder, or use the arrow keys';
      handle.innerHTML='<svg viewBox="0 0 16 24" width="16" height="24" aria-hidden="true" fill="currentColor"><circle cx="5" cy="5" r="1.5"/><circle cx="11" cy="5" r="1.5"/><circle cx="5" cy="12" r="1.5"/><circle cx="11" cy="12" r="1.5"/><circle cx="5" cy="19" r="1.5"/><circle cx="11" cy="19" r="1.5"/></svg>';
      handle.addEventListener('keydown',event=>{if(event.key==='ArrowUp'||event.key==='ArrowDown'){event.preventDefault();moveAlbum(album.id,event.key==='ArrowUp'?-1:1);}});
      const editButton=document.createElement('button');editButton.type='button';editButton.className='album-edit';editButton.setAttribute('aria-label',`Edit ${album.album} — ${album.artist}`);
      const image=document.createElement('img');image.src=album.coverArt;image.alt='';image.loading='lazy';
      const info=document.createElement('span');info.className='row-info';
      const title=document.createElement('span');title.className='row-name';title.textContent=album.album;
      const artist=document.createElement('span');artist.className='row-artist';artist.textContent=album.artist;
      const edit=document.createElement('span');edit.className='edit-mark';edit.textContent='Edit';
      info.append(title,artist);editButton.append(image,info,edit);
      editButton.addEventListener('click',()=>{if(busy||!canLeave())return;fill(album);if(matchMedia('(max-width:900px)').matches)$('#editor-title').scrollIntoView({block:'start',behavior:'smooth'});});
      const moves=document.createElement('div');moves.className='album-moves';
      for(const [direction,label,symbol]of[[-1,'up','↑'],[1,'down','↓']]){
        const button=document.createElement('button');button.type='button';button.className='move-album';button.dataset.direction=direction;button.textContent=symbol;button.setAttribute('aria-label',`Move ${album.album} ${label}`);button.title=`Move ${label}`;button.addEventListener('click',()=>moveAlbum(album.id,direction));moves.append(button);
      }
      row.append(handle,editButton,moves);
      list.append(row);
    });
    if(window.Sortable){sorter=Sortable.create(list,{
      handle:'.drag-handle',draggable:'.album-row',dataIdAttr:'data-id',animation:matchMedia('(prefers-reduced-motion:reduce)').matches?0:180,
      forceFallback:true,fallbackOnBody:true,fallbackTolerance:4,
      delay:120,delayOnTouchOnly:true,touchStartThreshold:4,direction:'vertical',
      ghostClass:'album-drag-ghost',chosenClass:'album-drag-chosen',fallbackClass:'album-drag-fallback',
      scrollSensitivity:65,scrollSpeed:12,bubbleScroll:true,
      onStart:()=>document.body.classList.add('is-reordering'),
      onEnd:event=>{document.body.classList.remove('is-reordering');if(event.oldIndex!==event.newIndex)saveOrder([...list.children].map(row=>row.dataset.id),event.item.dataset.id);}
    });}
    updateReorderControls();
  }
  function updateReorderControls(){
    const filtered=!!$('#list-search').value.trim();
    if(sorter)sorter.option('disabled',busy||filtered||albums.length<2);
    $('#album-list').setAttribute('aria-busy',String(busy));
    document.querySelectorAll('.album-row').forEach(row=>{
      const index=albums.findIndex(album=>album.id===row.dataset.id);
      row.querySelector('.drag-handle').disabled=busy||filtered||albums.length<2;
      row.querySelectorAll('.move-album').forEach(button=>{button.disabled=busy||filtered||(Number(button.dataset.direction)<0?index<=0:index>=albums.length-1);});
    });
  }
  function orderStatus(message,error=false){$('#order-status').textContent=message;$('#order-status').classList.toggle('error',error);}
  function moveAlbum(id,direction){
    if(busy||$('#list-search').value.trim())return;
    const ids=albums.map(album=>album.id),from=ids.indexOf(id),to=from+direction;
    if(from<0||to<0||to>=ids.length)return;
    ids.splice(to,0,ids.splice(from,1)[0]);saveOrder(ids,id,true);
  }
  function saveOrder(ids,focusId,restoreFocus=false){
    if(busy){renderList();return;}
    task(async()=>{
      orderStatus('Saving order…');
      try{
        snapshot(await api('reorder',{ids}));
        if(!positionDirty){const index=albums.findIndex(album=>album.id===selectedId);$('#album-position').value=index<0?albums.length+1:index+1;}
        orderStatus('Order saved.');notifyGallery();toast('Album order saved');
        // Restore keyboard focus after saving has re-enabled the buttons.
        if(restoreFocus)requestAnimationFrame(()=>{const row=[...$('#album-list').children].find(row=>row.dataset.id===focusId);row?.querySelector('.drag-handle').focus({preventScroll:true});});
      }catch(error){renderList();orderStatus(error.message,true);throw error;}
    });
  }
  function renderBackups() {
    const select=$('#backup-version');select.replaceChildren();
    const placeholder=document.createElement('option');placeholder.value='';placeholder.textContent='Choose an automatic backup';select.append(placeholder);
    for(const backup of backups){const option=document.createElement('option');option.value=backup.id;option.textContent=`${new Date(backup.time*1000).toLocaleString('en-GB')} · ${backup.count} albums`;select.append(option);}
  }
  function portraitFor(artistUrl) { const id=(artistUrl||'').match(/[?&]id=(\d+)/);const source=id&&portraits[id[1]]?.avatar||'';return source?new URL(source.startsWith('covers/')?'music-assets/'+source:source,config.publicUrl).href:''; }
  function preview() {
    for(const [input,image,placeholder] of [[fields.coverArt,$('#preview'),$('#cover-placeholder')],[fields.artistImage,$('#portrait-preview'),$('#portrait-placeholder')]]){
      const source=input.value.trim()||(input===fields.artistImage?portraitFor(fields.artistUrl.value):'');
      image.hidden=!source;placeholder.hidden=!!source;if(source)image.src=source;else image.removeAttribute('src');
    }
  }
  function fill(album) {
    selectedId=album?.id||null;
    for(const [key,input] of Object.entries(fields))input.value=album?.[key]||'';
    $('#album-position').value=album?albums.findIndex(a=>a.id===album.id)+1:albums.length+1;
    $('#album-position').max=albums.length+(selectedId?0:1);
    $('#editor-title').textContent=selectedId?'Edit album':'Add an album';
    $('#save').textContent=selectedId?'Save changes':'Add to collection';
    $('#delete').hidden=!selectedId;$('#cancel').hidden=!selectedId;
    $('#cover-file').value='';$('#portrait-file').value='';dirty=false;positionDirty=false;status('');preview();renderList();
  }
  async function handleError(error) {
    status(error.message,true);
    if(error.status===401){const link=document.createElement('a');link.href=config.loginUrl;link.target='_blank';link.rel='noopener';link.textContent='Sign in to Typecho';$('#form-status').append(' ',link);}
    if(error.status===409){
      try{snapshot(await api('manage'));const reload=document.createElement('button');reload.type='button';reload.textContent='Load saved version';reload.addEventListener('click',()=>{if(canLeave())fill(albums.find(a=>a.id===selectedId)||null);});$('#form-status').append(document.createElement('br'),reload);}catch{}
    }
  }
  async function task(work) { if(busy)return;setBusy(true);try{await work();}catch(error){await handleError(error);}finally{setBusy(false);} }
  function newAlbum(){if(busy||!canLeave())return;fill(null);fields.album.focus();}
  $('#new').addEventListener('click',newAlbum);$('#cancel').addEventListener('click',newAlbum);
  $('#list-search').addEventListener('input',()=>{renderList();orderStatus($('#list-search').value.trim()?'Clear search to reorder.':'Drag the handle to reorder. Changes save automatically.');});
  $('#album-form').addEventListener('input',()=>{dirty=true;});
  $('#album-position').addEventListener('input',()=>{positionDirty=true;});
  fields.coverArt.addEventListener('input',preview);fields.artistImage.addEventListener('input',preview);fields.artistUrl.addEventListener('input',preview);
  function artistId(value){const text=(value||'').trim();return /^\d+$/.test(text)?text:text.match(/[?&]id=(\d+)/)?.[1]||'';}
  fields.artist.addEventListener('change',()=>{
    const known=albums.find(a=>a.artist===fields.artist.value.trim());
    if(known){
      const currentId=artistId(fields.artistUrl.value),knownId=artistId(known.artistUrl);
      const sameArtist=currentId&&knownId&&currentId===knownId;
      if(known.artistUrl&&(!fields.artistUrl.value.trim()||!sameArtist))fields.artistUrl.value=known.artistUrl;
      if(known.artistImage&&(!fields.artistImage.value.trim()||!sameArtist))fields.artistImage.value=known.artistImage;
    }
    // Typing a new name or renaming an artist must not erase a fetched/uploaded portrait.
    preview();
  });
  for(const [button,input,field,kind] of [['#upload-cover','#cover-file',fields.coverArt,'Cover'],['#upload-portrait','#portrait-file',fields.artistImage,'Portrait']]){
    $(button).addEventListener('click',()=>$(input).click());
    $(input).addEventListener('change',event=>{
      const file=event.target.files[0];if(!file)return;
      if(file.size>12*1024*1024){status('Choose an image up to 12 MB.',true);event.target.value='';return;}
      task(async()=>{status(`Uploading ${kind.toLowerCase()}…`);const data=new FormData();data.append('image',file);data.append('title',(kind==='Cover'?fields.album.value:fields.artist.value)||kind.toLowerCase());const result=await api('upload',null,data);field.value=result.url;dirty=true;preview();status(`${kind} uploaded to your server. Save the album to apply it.`);}).finally(()=>{event.target.value='';});
    });
  }
  $('#fetch-portrait').addEventListener('click',()=>task(async()=>{
    if(!fields.artistUrl.value.trim()){status('Enter a NetEase artist link or ID first.',true);return;}
    status('Fetching and saving the NetEase portrait…');
    const result=await api('fetch-portrait',{artistUrl:fields.artistUrl.value.trim(),artist:fields.artist.value.trim()});
    if(!fields.artist.value.trim()){
      const known=albums.find(album=>artistId(album.artistUrl)===result.artistId);
      fields.artist.value=known?.artist||result.artist;
    }
    fields.artistUrl.value=result.artistUrl;
    fields.artistImage.value=result.url;dirty=true;preview();status('Artist details and portrait are ready. Save the album to apply them.');
  }));
  $('#album-form').addEventListener('submit',event=>{
    event.preventDefault();if(busy||!$('#album-form').reportValidity())return;
    const data=Object.fromEntries(Object.entries(fields).map(([key,input])=>[key,input.value.trim()||null]));
    task(async()=>{status('Saving…');const result=await api('save',{id:selectedId,album:data,position:Number($('#album-position').value)});snapshot(result);fill(albums.find(a=>a.id===result.savedId));sessionStorage.removeItem(draftKey);notifyGallery();toast('Collection saved');status('Your collection is up to date.');});
  });
  $('#delete').addEventListener('click',()=>{const album=albums.find(a=>a.id===selectedId);if(!album)return;$('#delete-name').textContent=`${album.album} — ${album.artist}`;$('#delete-dialog').showModal();});
  $('#keep').addEventListener('click',()=>$('#delete-dialog').close());
  $('#confirm-delete').addEventListener('click',()=>task(async()=>{try{snapshot(await api('delete',{id:selectedId}));fill(null);notifyGallery();toast('Album deleted. A backup is available.');}finally{$('#delete-dialog').close();}}));
  $('#export-backup').addEventListener('click',()=>task(async()=>{
    const data=await api('export');const url=URL.createObjectURL(new Blob([JSON.stringify(data,null,2)],{type:'application/json'}));const link=document.createElement('a');link.href=url;link.download='sleeve-room-backup.json';link.click();setTimeout(()=>URL.revokeObjectURL(url),1000);
  }));
  $('#import-seed').addEventListener('click',()=>{if(!canLeave()||!window.confirm('Import the example collection and copy its sample artwork to your server?'))return;task(async()=>{status('Importing your collection…');snapshot(await api('seed',{}));fill(null);notifyGallery();toast('Initial collection imported');});});
  $('#import-json').addEventListener('click',()=>{if(canLeave())$('#import-file').click();});
  $('#import-file').addEventListener('change',event=>{
    const file=event.target.files[0];if(!file)return;
    if(file.size>512*1024){status('Choose a JSON backup up to 512 KB.',true);event.target.value='';return;}
    task(async()=>{let parsed;try{parsed=JSON.parse(await file.text());}catch{throw new Error('Choose a valid JSON backup.');}const rows=Array.isArray(parsed)?parsed:parsed.albums;if(!Array.isArray(rows))throw new Error('The backup does not contain an album list.');if(!window.confirm(`Replace your current collection with ${rows.length} imported albums? An automatic backup will be kept.`))return;snapshot(await api('import',{albums:rows}));fill(null);notifyGallery();toast('Backup imported');}).finally(()=>{event.target.value='';});
  });
  $('#restore-backup').addEventListener('click',()=>{const id=$('#backup-version').value;if(!id){status('Choose a backup to restore.',true);return;}if(!canLeave()||!window.confirm('Restore this collection? Your current collection will also be backed up.'))return;task(async()=>{snapshot(await api('restore',{backupId:id}));fill(null);notifyGallery();toast('Backup restored');});});
  window.addEventListener('beforeunload',event=>{if(dirty){event.preventDefault();event.returnValue='';}});
  window.addEventListener('pageshow',event=>{if(event.persisted)location.reload();});
  task(async()=>{
    try{const response=await fetch(config.portraitUrl,{credentials:'same-origin'});if(response.ok)portraits=await response.json();}catch{}
    snapshot(await api('manage'));fill(null);
    try{const saved=sessionStorage.getItem(draftKey);if(saved){const draft=JSON.parse(saved);fill(albums.find(a=>a.id===draft.selectedId)||null);for(const [key,value]of Object.entries(draft.fields||{})){if(fields[key]&&typeof value==='string')fields[key].value=value;}$('#album-position').value=draft.position||1;dirty=true;preview();status('Your unsaved draft has been restored.');sessionStorage.removeItem(draftKey);}}catch{}
  });
})();
