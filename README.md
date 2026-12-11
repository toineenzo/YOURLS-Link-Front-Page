# Link Front Page

> Turn your YOURLS install into a Linktree-style landing page — or several. Links and groups, an image grid, an About-me block, contact cards and a full design panel, all managed from the YOURLS admin. No theme files to edit.

[![License: MIT](https://img.shields.io/badge/License-MIT-blue.svg)](LICENSE)
[![Latest release](https://img.shields.io/github/v/release/toineenzo/YOURLS-Link-Front-Page?display_name=tag)](https://github.com/toineenzo/YOURLS-Link-Front-Page/releases)
[![Listed in Awesome YOURLS!](https://img.shields.io/badge/Awesome-YOURLS-C5A3BE)](https://github.com/YOURLS/awesome)

🌐 **Live example**: <https://toine.click>

<p align="center">
  <img src="docs/screenshots/demo-desktop.png" alt="A dark link page with a call-to-action link and two groups of links in columns" width="560">
  &nbsp;
  <img src="docs/screenshots/demo-mobile.png" alt="The same page on a phone, with the links in one column" width="162">
</p>

---

## Features

- **Links and groups.** Point a link at a YOURLS shortlink (click stats keep working) or any URL. Nest links in groups, drag them around, hide, duplicate or move them to another page.
- **Columns.** Lay out the page in 1–4 columns and give every group its own column count per screen size (mobile, tablet, desktop).
- **Multiple pages.** The main page lives at `/`, extra pages at their own path (`/team`, `/events`, …), each with its own content and design.
- **Password-protected pages.** Visitors enter the password once; their device remembers it for 30 days.
- **Image grid.** An Instagram-style gallery with bulk upload, title overlays and click-through links.
- **About me and contact cards.** Profile photo, bio, 37 social icons, and personal or business contact details with a one-click vCard download.
- **Design panel.** Colours, background image with blur, spacing, a font for titles and one for body text (system stack, the full Google Fonts catalogue or your own upload), plus Custom CSS.
- **Markdown and HTML** in every multi-line text box.
- **Search engines and sharing.** Per-page browser tab title, tab icon, meta title and description, or hide a page from search engines.
- **Friendlier 404.** Send unknown shortlinks to your page, to another URL, or show a styled error page.
- **Quick add.** A **+** button on every row of the YOURLS link table adds that shortlink to your page.

---

## The admin

Everything lives under *Manage Plugins → Link Front Page*. Pick the page to edit at the top, or create a new one.

### Links

Build the list with shortlinks, custom URLs and groups. Drag the handle (or use the arrows) to reorder, drop links into a group to nest them, and collapse groups to keep a long list manageable. Click a row to edit it.

<p align="center">
  <img src="docs/screenshots/admin-links.png" alt="The Links tab with a link, a Social media group with six links and a Work group with four links" width="720">
</p>

Each group has its own layout: the icon above the title or next to it, its size and fit, and the number of columns per screen size.

<p align="center">
  <img src="docs/screenshots/admin-group-editor.png" alt="The group editor with title, description, icon and column settings" width="560">
</p>

### Design

Pick one font for titles and one for body text. The preview shows every text size in the chosen font as you change it.

<p align="center">
  <img src="docs/screenshots/admin-typography.png" alt="The Typography settings with a Google font for titles and a live preview" width="720">
</p>

Need more than the panel offers? Custom CSS is there, and [CSS.md](CSS.md) lists the classes and CSS variables you can target.

### Page

Per page: its path, the browser tab title and icon, the title and description shown in Google and link previews, an optional password, whether search engines may list it, and whether links open in a new tab.

<p align="center">
  <img src="docs/screenshots/admin-page.png" alt="The Page tab with the browser tab, password and search engine settings" width="720">
</p>

### All tabs

| Tab | What you do here |
| --- | --- |
| **Links** | Links and groups. |
| **Image grid** | The image gallery: bulk upload, per-tile editor, "Show more". |
| **Profile** | Page title, tagline, logo, About me, social buttons, contact cards, footer. |
| **Design** | Columns, colours, background, spacing, typography, Custom CSS. |
| **Page** | Path, browser tab, password, search engines and sharing. Delete a page. |
| **Global** | Plugin on/off, login path, 404 behaviour. Applies to the whole site. |

Changes are saved with **Save changes** in the bar at the bottom; it tells you when something is still unsaved.

---

## Installation

1. Download `YOURLS-Link-Front-Page-vX.Y.Z.zip` from the [Releases page](https://github.com/toineenzo/YOURLS-Link-Front-Page/releases) and unzip it into `user/plugins/`. The result should be `user/plugins/Link-Front-Page/`.
2. In the YOURLS admin, open *Manage Plugins* and **Activate** *Link Front Page*.
3. Open *Manage Plugins → Link Front Page* and start adding links.

Or with git:

```bash
cd /path/to/yourls/user/plugins
git clone https://github.com/toineenzo/YOURLS-Link-Front-Page.git Link-Front-Page
```

> **Heads-up:** the plugin serves the page through YOURLS' own `index.php`. If you replaced that file with a custom homepage, put the standard one back.

### Upgrading

- **Uploads live outside the plugin.** Images and fonts you upload are stored in `user/lfp-uploads/`, so replacing the plugin folder (by hand or with a plugin manager) keeps them. If the web server can't write to `user/`, the plugin falls back to its own `uploads/` folder.
- **From 3.0.0 or older:** those versions kept uploads inside the plugin folder. 3.0.1 copies them to `user/lfp-uploads/` and updates the links on the first page view. For this one update, copy the new files over the old ones instead of deleting the plugin folder first (a plugin manager deletes it), or keep a copy of the old `uploads/` folder until the page has been opened once.
- **From 2.x:** your settings move to the main page automatically. The old options stay in the database, so downgrading still works.

---

## Compatibility

- **YOURLS** 1.9 or newer (tested on 1.10).
- **PHP** 8.1 – 8.6.
- Works with the stock YOURLS admin and the [Sleeky](https://github.com/Flynntes/Sleeky) admin theme (light and dark). Every release is tested on both.

---

## Help & feedback

Found a bug or have an idea? [Open an issue](https://github.com/toineenzo/YOURLS-Link-Front-Page/issues) and mention your YOURLS and PHP version.

---

## License

[MIT](LICENSE). Bundles [Parsedown](https://github.com/erusev/parsedown) (MIT) for Markdown and [simple-icons](https://simpleicons.org) (CC0) SVGs.
