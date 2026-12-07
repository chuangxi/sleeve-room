# SleeveRoom

A framed home for your music collection. Browse album artwork, explore artists, and manage everything from your existing Typecho dashboard.

![Scroll through the SleeveRoom gallery](docs/media/gallery-scroll.gif)

**Four columns on desktop. Three on mobile. Your artwork, hosted on your server.**

## Gallery

SleeveRoom pairs a large “what I'm listening to” title with rounded artwork, a black picture frame and a quiet neutral background. The frame follows the document as you scroll; phones use a clean, frameless layout.

| Feature | Behavior |
| --- | --- |
| My Albums | Display albums in your own order, with hover details and optional NetEase Music links. |
| Artists | Show local artist portraits in alphabetical order. Click a portrait to filter collected albums; click the name to open the artist's NetEase page. |
| Responsive layout | Four columns on wide screens, three on tablets and phones. Tested at 393 × 852. |
| Interaction | Rounded covers, hover lift, touch details, arrow-key navigation, Enter to open, and Escape to dismiss focus. |
| Local assets | Serve artwork, fonts, scripts and styles from your own site without a frontend CDN. |
| Flexible hosting | Use the gallery alone as a static site, or add the Typecho editor for live management. |

![Desktop album gallery](docs/media/gallery-desktop.png)

<details>
<summary>Artists and phone screenshots</summary>

![Alphabetical artist gallery](docs/media/artists.png)

<img src="docs/media/gallery-mobile.png" width="393" alt="SleeveRoom on a 393 by 852 phone viewport">

</details>

## Collection editor

The editor is a Typecho plugin. It uses your existing **administrator login** and appears under **Manage → Sleeve Room**. Visitors see the gallery; editing requires Typecho authentication.

![Reorder albums by dragging in the Typecho editor](docs/media/editor-reorder.gif)

- Add, edit and delete albums. Search the collection while editing.
- Drag handles to reorder albums; dropping saves automatically. Up/down buttons, keyboard arrows on a handle and a numeric Position field are also available.
- Keep your unsaved form intact while changing the album order. Clear search before reordering.
- Upload album covers and artist portraits as **JPG, PNG, WebP or GIF**. Existing JPG files work directly.
- Fetch an artist portrait from a NetEase artist ID or URL. The editor fills an empty Artist field, preserves a name you entered, and keeps previously saved artist information when adding another album.
- Request portraits at **600 × 600**, save them to your server and reuse them across albums from the same artist. With GD, downloaded portraits are resized to 600 × 600 and converted to WebP when supported.
- Save fetched portraits as `artist-1132243.webp`, using the NetEase ID. Refetching replaces the same file atomically; a `?v=` query refreshes browser caches.
- Export/import JSON metadata and restore automatic collection backups. Uploaded images remain on disk.
- Detect conflicting edits from another window before overwriting saved changes. An expired session temporarily preserves the unsaved form in browser session storage.

![Collection editor](docs/media/editor.png)

## Quick start: static gallery

Only Python 3.9+ is needed to preview or build the gallery; the deployed static site needs no Python, PHP or Node.js service.

```sh
git clone https://github.com/chuangxi/sleeve-room.git
cd sleeve-room
python3 -m http.server 8767 --bind 127.0.0.1
```

Open **http://127.0.0.1:8767/**. The included example collection has 37 real albums and 21 artists, with local artwork. No Last.fm account or API key is required.

To create a standalone upload package:

```sh
python3 -B package_music.py
```

Extract `deployment/sleeve-room.zip` into your site's document root. It contains `music.html` and `music-assets/`, so the gallery can live alongside an existing website at `https://example.com/music.html`.

For a standalone site with `index.html` instead, run `python3 -B export_public.py` and upload the contents of `public/`. Both commands generate visitor-facing files only.

## Deploy with Typecho

### Requirements

- An existing **Typecho 1.3.x** installation. Integration tests use Typecho 1.3.0.
- **PHP 7.4+** and MySQL or SQLite supported by Typecho. For a new deployment, choose a maintained PHP release compatible with your Typecho version. The included compatibility tests use PHP 7.4.33 and SQLite; MySQL is supported by the storage implementation but is not exercised by that suite.
- PHP **cURL** with working HTTPS CA certificates for NetEase fetching. **GD** enables portrait resizing and optional WebP output; without it, downloaded images keep their detected format and source dimensions.
- A writable `music-assets/covers/` directory owned by the PHP worker account.

Python is used to build the ZIP locally. Node.js and the test tooling are optional development dependencies, never production services.

### 1. Build and upload

```sh
python3 -B package_typecho.py
```

This creates two archives:

| Archive | Use |
| --- | --- |
| `deployment/sleeve-room-typecho.zip` | First installation: public page, plugin and example artwork. |
| `deployment/SleeveRoom-1.1.2-update.zip` | Code update: public page, runtime assets and plugin, without uploaded artwork or seed collection. |

Extract the **first-installation ZIP into the Typecho website root**, for example `/www/wwwroot/example.com/` in BT/aaPanel:

```text
example.com/
├── index.php                     Your existing Typecho installation
├── music.html                    Public collection
├── music-assets/
│   ├── covers/                   Album covers and artist portraits
│   └── static/                   Gallery scripts, styles, fonts and icon
└── usr/plugins/SleeveRoom/
    ├── Plugin.php
    ├── Action.php
    ├── NetEase.php
    ├── Store.php
    ├── panel.php
    ├── editor.html
    ├── assets/
    └── seed/
```

The **plugin folder** goes inside `usr/plugins/`. The **whole ZIP** goes in the website root, because the gallery files belong outside the plugin directory. Existing Typecho files are not included in the archive.

### 2. Enable and add albums

1. Log in to Typecho as an administrator and enable **SleeveRoom** under **Console → Plugins**.
2. Open **Manage → Sleeve Room**.
3. Click **Import demo collection** once, or start with **Add album**.
4. Enter an album title and artist, then upload its cover. Album and artist links accept NetEase numeric IDs or HTTPS URLs; links are optional.
5. To fetch a portrait, enter the NetEase artist ID/link and click **Fetch from NetEase**. You can also upload a portrait manually.
6. Save, then open `https://example.com/music.html`. Refresh the gallery after editing; returning to its browser tab also checks for changes.

There is no separate password to set. The plugin uses Typecho's administrator permissions and CSRF protection. Read-only collection data is public; management operations require authentication.

### 3. Set upload limits

Uploads allow up to **12 MB** and **40 megapixels** per image. In BT/aaPanel or your server configuration, set PHP `upload_max_filesize` to at least `12M`, `post_max_size` to at least `16M`, and Nginx `client_max_body_size` to at least `16m`. Typical permissions are directories `755` and files `644`, with the correct PHP worker ownership.

See [the installation guide](typecho/INSTALL.md) for troubleshooting, updates and removal.

## Customize your shelf

For a static gallery, edit `scrobble_shelf.json`, put covers in `covers/`, and rebuild with `package_music.py` or `export_public.py`. Those builders generate `static/collection.js` in the output. The source preview also reads that JS file, so synchronize it when editing the source data:

```sh
python3 -c 'import json; from pathlib import Path; albums=json.loads(Path("scrobble_shelf.json").read_text()); Path("static/collection.js").write_text("window.SHELF_COLLECTION = "+json.dumps(albums, ensure_ascii=False, indent=2)+";\n")'
```

Albums are listed in JSON array order. An example record:

```json
{
  "id": "my-album-001",
  "index": 0,
  "album": "Equus Asinus",
  "artist": "Men I Trust",
  "coverArt": "covers/equus-asinus.jpg",
  "artistImage": "covers/artist-1132243.webp",
  "url": null,
  "artistUrl": "https://music.163.com/#/artist?id=1132243"
}
```

Use `null` for an unavailable album link. `artistImage` is optional; the bundled portrait map is used when there is a matching NetEase artist ID.

| Change | Source file |
| --- | --- |
| Title, description, footer | `index.html` |
| Desktop frame thickness, outer gap, shadow, palette | `static/theme.css` — `--frame-width: 42px`, `--frame-gap: 4vw` |
| Column count, card gaps, navigation, mobile layout | `static/collection.css` — `#scrobble-shelf` and media queries |
| Background and favicon | `static/background.png`, `static/favicon.svg` |
| Artist portrait lookup for the example/static collection | `static/artist-portraits.json` and `static/artist-portraits.js` |
| Editor layout and behavior | `typecho/SleeveRoom/editor.html`, `editor.css`, `editor.js` |

Make changes in the source files and rebuild the package. Live Typecho collection changes belong in the editor and database; rebuilding does not export the current production database. Replace `example.com` in documentation examples with your own domain. The plugin derives its site and asset URLs from Typecho at runtime.

## Data, backups and updates

- The Typecho database table `<prefix>music_shelf` holds collection metadata and version history. The collection limit is **500 albums**.
- Up to **30 previous versions** are kept, trimmed as the stored payload approaches 2 MB. This is metadata history, not an image backup.
- **Export backup** downloads JSON metadata. **Import JSON backup** accepts that export, or a plain album array, and replaces collection metadata after confirmation.
- Back up `music-assets/covers/` and your Typecho database as well. JSON does not embed images; image paths alone cannot restore missing files. Deleting an album leaves its artwork on disk.
- Update an existing installation with the versioned update ZIP. Your uploaded images and database are preserved. Disabling the plugin also preserves them.
- The public page includes a bundled example fallback when the live API is unavailable. To keep a static copy of your own library, export its data and build a matching static gallery before removing the plugin.

## Development and verification

The frontend is plain HTML, CSS and JavaScript. The plugin uses PHP and Typecho's own APIs; SortableJS is vendored locally. Build scripts use the Python standard library.

`tests/typecho_integration.php` initializes a **disposable copy** of official Typecho 1.3.0 under `/tmp`, creates test users, and checks storage, validation, authentication, ordering, backup restoration and portrait handling. It must never point at a production installation.

```sh
# Extract official Typecho 1.3.0 to /tmp/sleeve-room-qa/typecho-1.3.0,
# build the plugin, then extract sleeve-room-typecho.zip into that copy.
php tests/typecho_integration.php /tmp/sleeve-room-qa/typecho-1.3.0
```

The test creates `config.inc.php` and a SQLite fixture with explicitly disposable credentials. The production package contains neither of them. `tests/typecho_http.mjs` adds real HTTP login, upload, CSRF, stale-write, reordering and export checks using PHP-WASM 7.4:

```sh
npm install --prefix /tmp/sleeve-room-qa @php-wasm/cli@3.1.67
PHP_WASM_MODULES=/tmp/sleeve-room-qa/node_modules \
  node tests/typecho_http.mjs /tmp/sleeve-room-qa/typecho-1.3.0
```

To reproduce the screenshots and GIFs, see [docs/DEMO.md](docs/DEMO.md). They are captured from a running localhost gallery and disposable Typecho editor, including real drag-and-drop saves. The recording excludes login and credentials.

## Credits and license

Visual inspiration: [david-cako/scrobble-shelf](https://github.com/david-cako/scrobble-shelf). SleeveRoom implements its own gallery renderer and primitives and adds a Typecho-backed editor, local artwork handling and deployment tooling.

Original project code is available under the [MIT license](LICENSE). Bundled fonts and SortableJS retain their own licenses; see [third-party notices](THIRD_PARTY_NOTICES.md). The example uses real albums and artists. **Artwork belongs to its respective rights holders and is not covered by the code's MIT license.**
