# Install SleeveRoom on Typecho

Requires Typecho 1.3.x, PHP 7.4 or later, and MySQL 5.7+ or SQLite. For a new server, use a PHP version still supported by its vendor and compatible with your Typecho installation. PHP cURL is required for NetEase downloads; GD provides resizing and WebP compression. Python and Node.js are development tools, not production services.

## Download or build

Download **`sleeve-room-typecho.zip`** from the [latest release](https://github.com/chuangxi/sleeve-room/releases/latest) for both first installation and updates.

To build from source, run `python3 -B package_typecho.py` from the repository root. It creates `deployment/sleeve-room-typecho.zip`, the same package for first installation and updates. Existing collection data and uploaded images are preserved.

## Upload to your website

Extract `sleeve-room-typecho.zip` into the same document root as Typecho's `index.php`, for example `/www/wwwroot/example.com/` in a BT/aaPanel setup:

```
example.com/
├── index.php                     Existing Typecho entry point
├── music.html                    SleeveRoom public page
├── music-assets/
│   ├── covers/                   Public artwork
│   └── static/                   Public scripts, fonts and styles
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

Do not extract the complete archive inside `usr/plugins/`. The `SleeveRoom` folder itself belongs there; `music.html` and `music-assets/` belong in the website root.

## Enable and manage

1. Log in to Typecho as an administrator.
2. Enable **SleeveRoom** in **Console → Plugins**.
3. Open **Manage → Sleeve Room**.
4. Either click **Import demo collection** once, or start adding your own albums. The demo contains 24 real albums by 18 artists.
5. Visit `https://example.com/music.html`.

The plugin uses Typecho login and administrator permissions. The public page has no management link. After saving in the editor, refresh the gallery to load the current server data.

## Artwork and permissions

Images are stored locally in `music-assets/covers/`. Give your PHP worker account write access to this directory; a typical setup uses directories 755 and files 644 with the correct owner. Do not use world-writable permissions.

Uploads accept JPG, PNG, WebP and GIF, up to 12 MB and 40 megapixels. If uploads fail on size, check PHP `upload_max_filesize` (12M or higher), `post_max_size` (16M or higher), and Nginx `client_max_body_size` (16m or higher).

**Fetch from NetEase** accepts a numeric artist ID or an HTTPS artist URL. It downloads the official portrait to your server using `param=600y600`, fills an empty Artist field and normalizes the artist URL. A manually entered artist name is preserved. Smaller source images are resized to 600×600 with GD; resizing cannot restore missing source detail. WebP is used when supported. Fetched files use `artist-ID.webp` (or the actual image suffix without WebP support). Refetching updates that fixed filename atomically; `?v=` on the returned URL refreshes caches and is not part of the filename. Manual uploads use readable names plus unique suffixes.

## Ordering and backups

Drag the six-dot handle to reorder albums on desktop or touch screens. Dropping saves the order automatically. Up/down buttons and keyboard arrows on the handle provide small adjustments. Search must be cleared before reordering. Reordering preserves unsaved editor fields. Artists are always sorted A–Z independently of album order.

**Export backup** exports collection metadata as JSON. **Import JSON backup** replaces metadata after confirmation. Images are not embedded in JSON: back up `music-assets/covers/` as well. The database table `<your-prefix>music_shelf` stores the current collection and up to 30 previous versions, bounded to approximately 2 MB. **Automatic backups** restores prior metadata without deleting image files. The collection supports up to 500 albums.

## Updates and removal

Extract `sleeve-room-typecho.zip` into the website root, merging with the existing directories, then refresh the editor. Keep `music-assets/covers/` in place. The package includes its example artwork under the plugin’s `seed/` directory and does not overwrite uploaded images or the database. You do not need to re-import demo data. Disabling the plugin removes its routes and menu but preserves the collection table and uploads.

The public HTML includes a bundled demo fallback when the live endpoint is unavailable. If you disable the plugin, replace that fallback with an up-to-date static export if you want to continue publishing your actual library.

## Troubleshooting

- **Missing plugin:** verify `usr/plugins/SleeveRoom/Plugin.php`, including capitalization.
- **No menu:** use an administrator account; open `admin/extending.php?panel=SleeveRoom%2Fpanel.php`.
- **404 API:** enable the plugin and check `https://example.com/index.php/action/sleeve-room?op=list`. No extra rewrite rule is required for this explicit `index.php` route.
- **CSRF/session error:** log in through Typecho and reload the editor. A detected expired login temporarily preserves an unsaved form in browser session storage.
- **Edit conflict:** another window changed the collection. Your draft is preserved. Load the saved version or review the draft before saving again.
- **Stale UI:** refresh the editor and ensure your CDN respects `Cache-Control: no-store` for admin pages and `/index.php/action/sleeve-room`. Scripts and styles have content-versioned URLs.
- **Failed NetEase request:** the server needs outbound HTTPS, working CA certificates and cURL. Only the fixed NetEase API and approved image CDN hosts are fetched, with redirects disabled and size/time limits. Manual portrait upload remains available.
