"""Verify that one deployment archive works for installation and updates."""
import hashlib
import json
from pathlib import Path
import re
import shutil
import sys
from tempfile import TemporaryDirectory
import unittest
from urllib.parse import unquote, urlsplit
from zipfile import ZipFile

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT))
from package_typecho import package_typecho


class UnifiedPackageTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.temporary = TemporaryDirectory(prefix='sleeve-room-package-test-')
        cls.project = Path(cls.temporary.name) / 'source'
        cls.project.mkdir()
        for folder in ['static', 'covers', 'typecho']:
            shutil.copytree(ROOT / folder, cls.project / folder)
        for name in ['index.html', 'scrobble_shelf.json', 'LICENSE', 'THIRD_PARTY_NOTICES.md']:
            shutil.copy2(ROOT / name, cls.project / name)
        deployment = cls.project / 'deployment'
        deployment.mkdir()
        (deployment / 'SleeveRoom-1.1.2-update.zip').write_bytes(b'Obsolete generated file')
        _, cls.archive = package_typecho(cls.project)

    @classmethod
    def tearDownClass(cls):
        cls.temporary.cleanup()

    def test_single_package_keeps_uploads_outside_the_archive(self):
        self.assertEqual([p.resolve() for p in (self.project / 'deployment').glob('*.zip')], [self.archive.resolve()])
        with ZipFile(self.archive) as bundle:
            self.assertIsNone(bundle.testzip())
            self.assertEqual([n for n in bundle.namelist() if n.startswith('music-assets/covers/')],
                             ['music-assets/covers/'])
            self.assertIn('usr/plugins/SleeveRoom/Plugin.php', bundle.namelist())
            self.assertFalse(any(n.endswith(('.db', '.sqlite', 'config.inc.php'))
                                 for n in bundle.namelist()))

    def test_example_and_portraits_are_available_before_import(self):
        with ZipFile(self.archive) as bundle:
            names = set(bundle.namelist())
            albums = json.loads(bundle.read('music-assets/static/collection.js')
                                .decode().removeprefix('window.SHELF_COLLECTION = ').rstrip(';\n'))
            expected = json.loads((self.project / 'scrobble_shelf.json').read_text())
            self.assertEqual(len(albums), len(expected))
            for album in albums:
                self.assertTrue(album['coverArt'].startswith('usr/plugins/SleeveRoom/seed/covers/'))
                self.assertIn(album['coverArt'], names)
            for file in ['music-assets/static/artist-portraits.json',
                         'usr/plugins/SleeveRoom/assets/artist-portraits.json']:
                for portrait in json.loads(bundle.read(file)).values():
                    self.assertIn(portrait['avatar'], names)
            for link in re.findall(r'(?:href|src)="([^"]+)"', bundle.read('music.html').decode()):
                parsed = urlsplit(link)
                if parsed.scheme or parsed.netloc or not parsed.path:
                    continue
                path = unquote(parsed.path)
                self.assertIn(path, names)
                self.assertEqual(parsed.query, 'v=' + hashlib.sha256(bundle.read(path)).hexdigest()[:12])

    def test_extracting_again_preserves_custom_artwork_and_configuration(self):
        site = Path(self.temporary.name) / 'existing-site'
        with ZipFile(self.archive) as bundle:
            bundle.extractall(site)
            # Include names that collide with the shipped demo to catch overwrites.
            changed = {
                'music-assets/covers/32.webp': b'My replacement album cover',
                'music-assets/covers/artist-59517341.webp': b'My replacement portrait',
                'music-assets/covers/custom.jpg': b'My uploaded image',
                'usr/site.sqlite': b'My existing collection database',
                'config.inc.php': b'My existing Typecho configuration',
            }
            for relative, content in changed.items():
                file = site / relative
                file.parent.mkdir(parents=True, exist_ok=True)
                file.write_bytes(content)
            bundle.extractall(site)
        for relative, content in changed.items():
            self.assertEqual((site / relative).read_bytes(), content, relative)


if __name__ == '__main__':
    unittest.main()
