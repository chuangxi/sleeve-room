#!/usr/bin/env python3
"""Build the Typecho plugin and its matching live music.html deployment."""
import json
import re
import shutil
import zipfile
from tempfile import TemporaryDirectory
from pathlib import Path
from package_music import package_music

ROOT = Path(__file__).resolve().parent


def package_typecho(root=ROOT):
    root = Path(root).resolve()
    with TemporaryDirectory(prefix='sleeve-room-build-') as temporary:
        return build_typecho(root, Path(temporary))


def build_typecho(root, workspace):
    public, _ = package_music(root, workspace=workspace, write_archive=False)
    destination = workspace / 'sleeve-room-typecho'
    if destination.is_symlink():
        raise ValueError('Deployment directory must not be a symlink')
    if destination.exists():
        shutil.rmtree(destination)
    destination.mkdir(parents=True)
    shutil.copytree(public / 'music-assets', destination / 'music-assets')
    page = (public / 'music.html').read_text()
    page = page.replace('window.SHELF_STATIC_ONLY = true;', 'window.SHELF_STATIC_ONLY = false; window.SHELF_API_URL = "index.php/action/sleeve-room?op=list";')
    assert 'window.SHELF_API_URL' in page
    (destination / 'music.html').write_text(page)
    plugin = destination / 'usr' / 'plugins' / 'SleeveRoom'
    shutil.copytree(root / 'typecho' / 'SleeveRoom', plugin)
    assets = plugin / 'assets'
    assets.mkdir()
    for name in ['theme.css', 'background.png', 'artist-portraits.json', 'favicon.svg']:
        shutil.copy2(root / 'static' / name, assets / name)
    shutil.copytree(root / 'static' / 'fonts', assets / 'fonts')
    for name in ['editor.js', 'editor.css']:
        shutil.move(plugin / name, assets / name)
    for name in ['sortable.min.js','sortable.LICENSE']:
        shutil.move(plugin / 'vendor' / name, assets / name)
    (plugin / 'vendor').rmdir()
    shutil.move(plugin / 'editor-base.css', assets / 'admin.css')
    editor = (plugin / 'editor.html').read_text()
    import hashlib
    def version_editor_asset(match):
        name = match.group(2)
        digest = hashlib.sha256((assets / name).read_bytes()).hexdigest()[:12]
        return match.group(1) + '{{ASSETS}}' + name + '?v=' + digest + '"'
    editor = re.sub(r'((?:href|src)=")\{\{ASSETS\}\}([^"?]+)"', version_editor_asset, editor)
    (plugin / 'editor.html').write_text(editor)
    seed = plugin / 'seed'
    (seed / 'covers').mkdir(parents=True)
    albums = json.loads((root / 'scrobble_shelf.json').read_text())
    portraits = json.loads((root / 'static' / 'artist-portraits.json').read_text())
    for album in albums:
        match = re.search(r'[?&]id=(\d+)', album.get('artistUrl') or '')
        if not album.get('artistImage') and match:
            album['artistImage'] = portraits.get(match[1], {}).get('avatar')
        for value in [album['coverArt'],album.get('artistImage')]:
            if value and value.startswith('covers/'):
                cover=Path(value)
                source = (root / cover).resolve()
                if not source.is_relative_to(root / 'covers') or cover.parent != Path('covers'):
                    raise ValueError('Initial collection must contain only safe local covers')
                shutil.copy2(source, seed / cover)
    (seed / 'albums.json').write_text(json.dumps(albums, ensure_ascii=False, indent=2))
    shutil.copy2(root / 'typecho' / 'INSTALL.md', destination / 'INSTALL.md')
    for notice in ['LICENSE', 'THIRD_PARTY_NOTICES.md']:
        shutil.copy2(root / notice, destination / notice)
    (root / 'deployment').mkdir(exist_ok=True)
    archive = root / 'deployment' / 'sleeve-room-typecho.zip'
    with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED) as bundle:
        for file in sorted(destination.rglob('*')):
            if file.is_file():
                bundle.write(file, file.relative_to(destination))
    print(f'Typecho plugin and public page: {archive}')
    # Existing installations need only updated code. Never overwrite uploaded artwork or seed data.
    version=re.search(r'@version\s+([0-9.]+)',(plugin/'Plugin.php').read_text()).group(1)
    update = root / 'deployment' / f'SleeveRoom-{version}-update.zip'
    with zipfile.ZipFile(update, 'w', zipfile.ZIP_DEFLATED) as bundle:
        for file in sorted(destination.rglob('*')):
            if not file.is_file():continue
            relative=file.relative_to(destination)
            if relative.as_posix() in ['music.html','INSTALL.md','LICENSE','THIRD_PARTY_NOTICES.md'] or (
                relative.parts[:2] == ('music-assets','static') and relative.name not in ['collection.js','artist-portraits.js','artist-portraits.json']
            ) or (
                relative.parts[:3] == ('usr','plugins','SleeveRoom') and 'seed' not in relative.parts
            ):
                bundle.write(file,relative)
    print(f'Update without artwork or initial data: {update}')
    return root / 'deployment', archive


if __name__ == '__main__':
    package_typecho()
