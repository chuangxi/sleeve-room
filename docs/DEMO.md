# Reproduce the demo media

All committed screenshots and GIFs are captures of the real application on localhost. They use the included example collection, not a production account or database.

## Prepare a disposable Typecho installation

1. Download official Typecho 1.3.0 and extract it into `/tmp/sleeve-room-qa/typecho-1.3.0`.
2. Run `python3 -B package_typecho.py` and extract `deployment/sleeve-room-typecho.zip` into that disposable directory.
3. Install the test runtime:

```sh
npm install --prefix /tmp/sleeve-room-qa @php-wasm/cli@3.1.67
```

4. Initialize and test the fixture. On macOS, use the real `/private/tmp` path because PHP-WASM mounts native files through that path:

```sh
PHP=7.4 /tmp/sleeve-room-qa/node_modules/.bin/php-wasm-cli \
  tests/typecho_integration.php /private/tmp/sleeve-room-qa/typecho-1.3.0
```

On Linux, use `/tmp/sleeve-room-qa/typecho-1.3.0`. The fixture creates two local test accounts and demo data. Never run this against an existing website; the test replaces its disposable SQLite database and configuration.

5. In a separate terminal, serve the editor fixture:

```sh
PHP_WASM_MODULES=/tmp/sleeve-room-qa/node_modules SERVE=1 PREVIEW_ONLY=1 \
  node tests/typecho_http.mjs /tmp/sleeve-room-qa/typecho-1.3.0
```

6. In another terminal, serve the public source gallery:

```sh
python3 -m http.server 8780 --bind 127.0.0.1
```

## Capture

From the repository root:

```sh
npm install
npx playwright install chromium ffmpeg
npm run capture
```

The script uses an installed Google Chrome on macOS when available; elsewhere it uses Playwright Chromium. Override with `BROWSER_EXECUTABLE=/path/to/chrome` if needed. `DEMO_PUBLIC_URL` and `DEMO_ADMIN_URL` may point to different localhost ports. Remote hosts are rejected.

The script checks artist sorting/filtering, local portrait loading, mobile overflow and successful drag-and-drop reordering. It authenticates using the disposable fixture **before recording**. Credentials and session state are not saved to media or files. Reordering modifies only that temporary fixture.

Output:

- `docs/media/gallery-desktop.png`, `gallery-mobile.png`, `artists.png`, `editor.png`
- `docs/recordings/gallery-scroll.webm`, `editor-reorder.webm` — ignored raw recordings

## Convert recordings to GIF

Install FFmpeg, then run:

```sh
ffmpeg -y -ss 0.6 -i docs/recordings/gallery-scroll.webm \
  -vf 'fps=10,scale=900:-1:flags=lanczos,split[s0][s1];[s0]palettegen=max_colors=128:stats_mode=diff[p];[s1][p]paletteuse=dither=bayer:bayer_scale=3:diff_mode=rectangle' \
  -loop 0 docs/media/gallery-scroll.gif

ffmpeg -y -ss 0.6 -i docs/recordings/editor-reorder.webm \
  -vf 'fps=12,scale=1000:-1:flags=lanczos,split[s0][s1];[s0]palettegen=max_colors=128:stats_mode=diff[p];[s1][p]paletteuse=dither=bayer:bayer_scale=3:diff_mode=rectangle' \
  -loop 0 docs/media/editor-reorder.gif
```

Review the output before committing. Only `docs/media/` is intended for publication; local recordings and fixture credentials stay outside the repository.
