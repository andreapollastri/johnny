# johnny.web.ap.it — the docs site

The site Netlify publishes from `docs/` is **built**, not written by hand: change the sources here, run the build,
and commit both. It has the look and the machinery of [larapilot.web.ap.it](https://larapilot.web.ap.it/) and
[studio.web.ap.it](https://studio.web.ap.it/), in Johnny's colours.

| Source | What it is |
| --- | --- |
| `pages/*.php` | One file per page: its address, title, nav label, `h1`, description, lead, social card, and body (HTML with the helpers below) |
| `partials/layout.php` | The shell of every page: head and SEO (canonical, Open Graph, Twitter, JSON-LD), header, docs sidebar and table of contents, footer, search |
| `helpers.php` | `shot()`, `clips()`, `term()`, `install_player()`, `code()`, `tree()`, `callout()`, `table()`, `cards()`, `install()`, `icon()`, `logo()`, and the order of the docs (`nav_sections()`) |
| `clips.php` | The clips: short scenes over the real screenshots of the panel — a camera that pans and zooms, a cursor that clicks, a caption |
| `install-steps.php` | The installation as `scripts/autoinstall.sh` prints it, step by step, for the terminal of the home page and of the Quickstart |
| `legacy.json` | The anchors of the old one-page site (`/#doc-api`, `/#doc-laravel`…) and the page each one lives on now |
| `assets/` | `site.css`, `site.js` (search, theme, clips, terminal), and the fonts — Geist, Geist Mono, Caveat (OFL) |
| `media.mjs` | The screenshots of `docs/img/*.jpg` as WebP in `docs/img/shots/` (full size and 1080 wide), and the icons from `docs/favicon.svg` |
| `og.mjs` | One 1200×630 social card per page in `docs/og/` |

## Build

```bash
cd tools/docs-site
npm install                        # sharp, playwright — only for the Node steps
node media.mjs                     # when a screenshot changed (node demo/screenshots.mjs writes docs/img/*.jpg)
php build.php                      # always: pages, search.json, sitemap.xml, robots.txt, llms.txt, llms-full.txt, manifest
node og.mjs --chrome="/Applications/Google Chrome.app/Contents/MacOS/Google Chrome"   # when a title changed
```

`php build.php` needs only PHP 8.1. It writes every page to `docs/<path>/index.html`, the search index the ⌘K dialog
reads (`docs/search.json`), `docs/assets/legacy.js` from `legacy.json`, and `og-cards.json` for `og.mjs`. It checks
every link between the pages and every old anchor, and fails when one leads nowhere. Preview with
`php -S 127.0.0.1:8090 -t docs`, then open every page you changed in light and dark, on a laptop and on a phone.

The JPGs in `docs/img/` stay: the root `README.md` shows them.

## Writing a page

```php
<?php

return [
    'path' => '/docs/my-page/',               // the address; add it to nav_sections() in helpers.php
    'title' => 'My page',                     // the <title> and the search
    'nav' => 'My page',                       // the sidebar
    'h1' => 'What the page says, in a line',  // optional; the title otherwise
    'description' => 'One sentence for search engines and the social card.',
    'lead' => 'The paragraph under the title.',
    'og' => ['title' => 'My page', 'kicker' => 'Docs · The panel'],
    'body' => function () { ?>
<h2>A section</h2>
<p>Text, with <code>code</code>.</p>
<?= code('sudo johnny update apply', 'bash') ?>
<?= shot('keys', 'What the picture shows, for a screen reader', ['caption' => 'A line under it.']) ?>
<?= clips(['keys'], ['caption' => 'A line under the clip.']) ?>
<?php },
];
```

- Every `<h2>` and `<h3>` gets an id (from its text, or the `id` you give it) and an entry in the table of contents and the search. Keep the ids that `legacy.json` points at.
- Screenshots are `docs/img/shots/<name>.webp`; `shot()` reads their size, so the page never jumps, and frames them with the address they were taken at (`shot_url()`).
- A clip is a list of shots in `clips.php`. `cam` is `[scale, focus x, focus y]` and `cur` is `[x, y]`, fractions of the screenshot: when `demo/screenshots.mjs` takes a picture again and its layout moved, check the clips that use it. `site.js` plays a clip while it is on screen, pauses it for reduced motion, and gives it chapters, a timeline, pause, previous, next and full screen.
- Images of `docs/` are cached for a week under their name, so the pages ask for them with the fingerprint of their content (`media()`); `/assets/*` is cached for a year, and its CSS and JS carry a hash in their address.
