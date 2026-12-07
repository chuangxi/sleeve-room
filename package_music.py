#!/usr/bin/env python3
"""Package a collision-free music.html for an existing site's document root."""
import json
import hashlib
import re
from pathlib import Path
import shutil
import zipfile
from export_public import export_public
ROOT=Path(__file__).resolve().parent

def package_music(root=ROOT, workspace=None, write_archive=True):
    root=Path(root).resolve()
    public=export_public(root,Path(workspace)/'public' if workspace is not None else None)
    destination=(Path(workspace) if workspace is not None else root/'deployment')/'sleeve-room'
    if destination.is_symlink():raise ValueError('Deployment directory must not be a symlink')
    if destination.exists():shutil.rmtree(destination)
    assets=destination/'music-assets';assets.mkdir(parents=True)
    for folder in ['static','covers']:shutil.copytree(public/folder,assets/folder)
    page=(public/'index.html').read_text().replace('href="static/','href="music-assets/static/').replace('src="static/','src="music-assets/static/')
    albums=json.loads((root/'scrobble_shelf.json').read_text())
    for album in albums:
        for field in ['coverArt','artistImage']:
            if isinstance(album.get(field),str) and album[field].startswith('covers/'):
                album[field]='music-assets/'+album[field]
    (assets/'static/collection.js').write_text('window.SHELF_COLLECTION = '+json.dumps(albums,ensure_ascii=False,indent=2)+';\n')
    portraits=json.loads((root/'static/artist-portraits.json').read_text())
    for portrait in portraits.values():
        if portrait.get('avatar','').startswith('covers/'):portrait['avatar']='music-assets/'+portrait['avatar']
    portrait_text=json.dumps(portraits,ensure_ascii=False,indent=2)
    (assets/'static/artist-portraits.json').write_text(portrait_text+'\n')
    (assets/'static/artist-portraits.js').write_text('window.ARTIST_PORTRAITS = '+portrait_text+';\n')
    # Asset versions prevent a newly uploaded HTML page from using an older cached stylesheet.
    def version_asset(match):
        relative=match.group(2)
        digest=hashlib.sha256((destination/relative).read_bytes()).hexdigest()[:12]
        return match.group(1)+relative+'?v='+digest+'"'
    page=re.sub(r'((?:href|src)=")(music-assets/static/[^"?]+)(?:\?[^"\s]*)?"',version_asset,page)
    (destination/'music.html').write_text(page)
    for notice in ['LICENSE', 'THIRD_PARTY_NOTICES.md']:
        shutil.copy2(root/notice,destination/notice)
    archive=root/'deployment'/'sleeve-room.zip' if write_archive else None
    if archive is not None:
        with zipfile.ZipFile(archive,'w',zipfile.ZIP_DEFLATED) as bundle:
            for file in sorted(destination.rglob('*')):
                if file.is_file():bundle.write(file,file.relative_to(destination))
    print(f'Upload folder: {destination}')
    if archive is not None:print(f'Upload archive: {archive}')
    print('Destination URL: https://example.com/music.html')
    return destination,archive
if __name__=='__main__':package_music()
