#!/usr/bin/env python3
"""Export ONLY the visitor-facing shelf. No admin page, server, or write APIs."""
import json
from pathlib import Path
import shutil
ROOT=Path(__file__).resolve().parent

def export_public(root=ROOT, output=None):
    root=Path(root).resolve();out=Path(output).resolve() if output is not None else root/'public'
    # Rebuild this generated directory so older exports cannot retain removed private files.
    if out.is_symlink():raise ValueError('public must not be a symlink')
    if out.exists():shutil.rmtree(out)
    (out/'static').mkdir(parents=True);(out/'covers').mkdir()
    html=(root/'index.html').read_text()
    (out/'index.html').write_text(html)
    for name in ['scrobble-shelf.css','theme.css','collection.css','scrobble-shelf.js','artist-portraits.js','artist-portraits.json','background.png','favicon.svg']:
        shutil.copy2(root/'static'/name,out/'static'/name)
    shutil.copytree(root/'static/fonts',out/'static/fonts')
    albums=json.loads((root/'scrobble_shelf.json').read_text())
    (out/'static/collection.js').write_text('window.SHELF_COLLECTION = '+json.dumps(albums,ensure_ascii=False,indent=2)+';\n')
    for album in albums:
        for value in [album.get('coverArt'),album.get('artistImage')]:
            if value and value.startswith('covers/'):
                source=(root/value).resolve()
                if not source.is_relative_to(root/'covers') or not source.is_file():raise ValueError(f'Invalid cover: {value}')
                target=out/value;target.parent.mkdir(parents=True,exist_ok=True);shutil.copy2(source,target)
    portraits=json.loads((root/'static/artist-portraits.json').read_text())
    for portrait in portraits.values():
        value=portrait.get('avatar')
        if value and value.startswith('covers/'):
            source=(root/value).resolve()
            if not source.is_relative_to(root/'covers') or not source.is_file():raise ValueError(f'Invalid portrait: {value}')
            shutil.copy2(source,out/value)
    print(f'Public site: {out} ({len(albums)} albums; no admin or backend files)')
    return out

if __name__=='__main__':export_public()
