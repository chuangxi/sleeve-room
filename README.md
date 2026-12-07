# SleeveRoom

A framed home for your music collection. Rounded artwork, a large listening title, and a quiet neutral background. Four columns on desktop; three on mobile.

![Scroll through the SleeveRoom gallery](docs/media/gallery-24-albums-v1.0.1.gif)

## Features

| Feature | Behavior |
| --- | --- |
| My Albums | Browse albums in your own order. Optional cover links open NetEase Music. |
| Artists | Browse portraits alphabetically. Click a portrait to filter collected albums, or a name to open the artist's NetEase page. |
| Interaction | Hover details, rounded covers, touch support, arrow-key navigation, Enter to open, and Escape to dismiss focus. |
| Responsive layout | Four columns on wide screens, three on tablets and phones. Phones use a frameless layout; tested at 393 × 852. |
| Local assets | Host artwork, fonts, scripts and styles on your own server. |

The included example has **24 real albums and 18 artists**.

<details>
<summary>Desktop, artists and phone screenshots</summary>

![Desktop album gallery](docs/media/gallery-desktop.png)

![Artist gallery](docs/media/artists.png)

Mobile view

<table>
  <tr><th>Albums on iPhone</th><th>Artists on iPhone</th></tr>
  <tr>
    <td><img src="docs/media/gallery-mobile.webp" width="360" alt="Albums on iPhone"></td>
    <td><img src="docs/media/artists-mobile.webp" width="360" alt="Artists on iPhone"></td>
  </tr>
</table>
</details>

## Preview locally

Use Python 3.9+ to preview and build:

```sh
git clone https://github.com/chuangxi/sleeve-room.git
cd sleeve-room
python3 -m http.server 8767 --bind 127.0.0.1
```

Open [http://127.0.0.1:8767/](http://127.0.0.1:8767/).

## Deploy a static gallery

Download **`sleeve-room.zip`** from the [latest release](https://github.com/chuangxi/sleeve-room/releases/latest), or build it from source:

```sh
python3 -B package_music.py
```

Extract `deployment/sleeve-room.zip` into your website's document root:

```text
website-root/
├── music.html
└── music-assets/
    ├── covers/
    └── static/
```

Visit `https://example.com/music.html`, replacing the domain with your own. The deployed gallery needs only static file hosting.

For a standalone site with `index.html`, run `python3 -B export_public.py` and upload the contents of `public/` instead.

## Add your collection

1. Put artwork in `covers/`. JPG, PNG, WebP and GIF are supported.
2. Edit `scrobble_shelf.json` in your preferred display order.
3. Rebuild with `python3 -B package_music.py` and upload the new archive.

Find and download album cover artwork at [CoverBox](https://coverbox.henry-hu.com/), then add the image to `covers/`.

An album record:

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

Keep IDs unique and indices starting at zero. Use `null` for an unavailable album link. `artistImage` is optional when a matching portrait exists in the bundled lookup.

Builders regenerate the output data. To preview your updated collection before uploading, run `python3 -m http.server 8767 --bind 127.0.0.1 --directory public` after building.

## Customize

Edit the source files below, then rebuild and upload the generated package.

| Change | Source file |
| --- | --- |
| Title text, description and footer | `index.html` |
| Frame, outer gap, shadow and palette | `static/theme.css` |
| Columns, card gaps, navigation and phone layout | `static/collection.css` |
| Main title size and cover corners | `static/scrobble-shelf.css` |
| Background and favicon | `static/background.png`, `static/favicon.svg` |

<details>
<summary>Adjust the frame and shadow</summary>

Find `:root` in `static/theme.css` and change the variables. For example:

```css
:root {
    --frame-width: 32px;
    --frame-gap: 3vw;
    --content-pad: 40px;
}
```

| Parameter | Effect |
| --- | --- |
| `--frame-width` | Frame thickness. Increase it for a heavier border. |
| `--frame-gap` | Space outside the frame. `1vw` equals 1% of the viewport width. |
| `--content-pad` | Space between the frame and the page content. |

To change the shadow, edit `box-shadow` inside `.record-frame`. This example uses two layers:

```css
box-shadow:
    0 24px 48px -12px rgb(0 0 0 / 45%),
    0 6px 16px rgb(0 0 0 / 25%);
```

Each layer specifies horizontal offset, vertical offset, blur, optional spread, and color. Increase the color opacity for a darker shadow or the blur for a softer edge. Frame color is the color in `.record-frame`'s `border`; its `background` controls the inner page color.

Responsive rules later in the file override these values on smaller screens. Adjust the matching media query to change tablet or phone behavior.

</details>

<details>
<summary>Change columns and spacing</summary>

Find `#scrobble-shelf` in `static/collection.css`. The number in `repeat()` controls the columns; `gap` controls both row and column spacing. For example:

```css
#scrobble-shelf {
    grid-template-columns: repeat(5, minmax(0, 1fr));
    gap: 28px;
}
```

To change only the phone layout, edit the existing rule inside `@media (max-width: 600px)`, for example:

```css
#scrobble-shelf {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
}
```

The `1100px` and `830px` media queries also adjust spacing or columns. Check those rules when changing intermediate screen sizes.

</details>

<details>
<summary>Change typography, rounded corners and images</summary>

| Setting | Where to edit |
| --- | --- |
| Main title size | `#title-header` → `font-size` in `static/scrobble-shelf.css`; smaller-screen overrides also exist in `static/collection.css`. |
| MY ALBUMS / ARTISTS size | `.collection-nav > a` → `font-size` in `static/collection.css`, including its media queries. |
| Cover corner radius | `.shelf-item` → `border-radius` in `static/scrobble-shelf.css`. A larger value creates rounder corners. |
| Background image | Replace `static/background.png` with a PNG of the same filename. Adjust the body's `background-size` in `static/theme.css` to change its display scale. |
| Browser icon | Replace `static/favicon.svg` with your own SVG using the same filename. |

</details>

The values above are editing examples. After making changes, run `python3 -B package_music.py` for the static site, or `python3 -B package_typecho.py` for the Typecho version, then upload the generated files.

## Optional: manage with Typecho

If your website uses **Typecho**, the included plugin makes it easier to add albums, upload artwork and reorder your collection from the dashboard. Plugin source is included in `typecho/SleeveRoom/`.

See the [Typecho collection editor guide](docs/TYPECHO.md) for features, a drag-and-drop demo and installation instructions.

## Credits and license

Visual inspiration: [scrobble-shelf](https://github.com/david-cako/scrobble-shelf). Original code uses the [MIT license](LICENSE); fonts and bundled dependencies retain their own licenses, listed in [third-party notices](THIRD_PARTY_NOTICES.md). Example artwork belongs to its respective rights holders and is not covered by the code's MIT license.
