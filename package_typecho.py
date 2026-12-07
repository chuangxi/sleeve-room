#!/usr/bin/env python3
"""Build the Typecho plugin and its matching live music.html deployment."""
import json
import hashlib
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
    shutil.copytree(public / 'music-assets' / 'static', destination / 'music-assets' / 'static')
    # Uploads belong to the site owner. Bundle examples only inside the plugin,
    # so extracting this same archive again cannot overwrite uploaded images.
    uploads = destination / 'music-assets' / 'covers'
    uploads.mkdir()
    for name in ['collection.js', 'artist-portraits.js', 'artist-portraits.json']:
        file = destination / 'music-assets' / 'static' / name
        file.write_text(file.read_text().replace(
            'music-assets/covers/', 'usr/plugins/SleeveRoom/seed/covers/'))
    page = (public / 'music.html').read_text()
    page = page.replace('window.SHELF_STATIC_ONLY = true;', 'window.SHELF_STATIC_ONLY = false; window.SHELF_API_URL = "index.php/action/sleeve-room?op=list";')
    assert 'window.SHELF_API_URL' in page
    def version_public_asset(match):
        relative = match.group(2)
        digest = hashlib.sha256((destination / relative).read_bytes()).hexdigest()[:12]
        return match.group(1) + relative + '?v=' + digest + '"'
    page = re.sub(r'((?:href|src)=")(music-assets/static/[^"?]+)(?:\?[^"\s]*)?"', version_public_asset, page)
    (destination / 'music.html').write_text(page)
    plugin = destination / 'usr' / 'plugins' / 'SleeveRoom'
    shutil.copytree(root / 'typecho' / 'SleeveRoom', plugin)
    assets = plugin / 'assets'
    assets.mkdir()
    for name in ['theme.css', 'background.png', 'favicon.svg']:
        shutil.copy2(root / 'static' / name, assets / name)
    shutil.copy2(destination / 'music-assets' / 'static' / 'artist-portraits.json', assets / 'artist-portraits.json')
    shutil.copytree(root / 'static' / 'fonts', assets / 'fonts')
    for name in ['editor.js', 'editor.css']:
        shutil.move(plugin / name, assets / name)
    for name in ['sortable.min.js','sortable.LICENSE']:
        shutil.move(plugin / 'vendor' / name, assets / name)
    (plugin / 'vendor').rmdir()
    shutil.move(plugin / 'editor-base.css', assets / 'admin.css')
    editor = (plugin / 'editor.html').read_text()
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
        bundle.write(uploads, 'music-assets/covers/')
        for file in sorted(destination.rglob('*')):
            if file.is_file():
                bundle.write(file, file.relative_to(destination))
    for obsolete in (root / 'deployment').glob('SleeveRoom-*-update.zip'):
        obsolete.unlink()
    print(f'Typecho installation and update package: {archive}')
    return root / 'deployment', archive


if __name__ == '__main__':
    package_typecho()
