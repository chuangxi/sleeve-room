# Typecho collection editor

If your website uses **Typecho**, this optional plugin lets you manage SleeveRoom from your dashboard. Plugin source is included in `typecho/SleeveRoom/`. Open **Manage → Sleeve Room** after enabling it.

[Back to the gallery](../README.md)

![Drag and drop albums in the editor](media/editor-reorder.gif)

## Features

| Area | Features |
| --- | --- |
| Albums and order | Add, edit, delete and search. Drag handles to reorder with automatic saving; use up/down buttons, keyboard arrows or Position for small changes. Unsaved editor fields are preserved. Clear search before reordering. Artists stay alphabetical. |
| Artwork | Upload JPG, PNG, WebP or GIF to your server. Fetch a NetEase portrait by artist ID/URL, fill an empty Artist field and reuse artist details across albums. |
| Portrait storage | Request 600 × 600; use GD to normalize dimensions and WebP when supported. Store fetched images as `artist-ID.webp` or the detected format, replacing the same file with cache versioning on refetch. |
| Data protection | JSON import/export, automatic metadata history, conflicting-edit detection and temporary draft recovery after an expired login. |

![Collection editor](media/editor.png)

## Installation

Download **`sleeve-room-typecho.zip`** from the [latest release](https://github.com/chuangxi/sleeve-room/releases/latest) for the public gallery and Typecho plugin together. Use the same ZIP for first installation and updates; existing collection data and uploaded images are preserved.

See [the installation guide](../typecho/INSTALL.md) for requirements, packaging, upload paths, Typecho activation, backups and troubleshooting.

Build the installation/update archive with `python3 -B package_typecho.py`, extract `deployment/sleeve-room-typecho.zip` into the Typecho website root, enable **SleeveRoom**, and open **Manage → Sleeve Room**. The example collection has 24 albums and 18 artists.
