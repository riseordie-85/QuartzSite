# Quartz site

The homepage for the Quartz apps. It's built with [Astro](https://astro.build), which turns Markdown files and templates into a plain HTML site. The pages are plain HTML. The one exception is the admin page (see below): a few PHP files under `public/admin/`, with no database.

## Astro in five minutes

You need Node.js 22 or newer.

```bash
npm install        # once, after unzipping
npm run dev        # live preview at http://localhost:4321, reloads as you save
npm run dev:mock   # same, but with a fake release so you can see the download box
npm run build      # writes the finished site to dist/
npm run preview    # serves dist/ so you can check the real build
```

An `.astro` file is HTML with a block of JavaScript at the top, between two `---` lines. That block runs **at build time**, on your computer or in GitHub Actions, never in the visitor's browser. It's where pages load app data and ask GitHub for releases. `<style>` tags in an `.astro` file only affect that file.

## Where things are

```
src/
  content/apps/        one Markdown file per app — this is where you edit content
  content.config.ts    the fields an app file can have (a typo fails the build with a clear message)
  pages/index.astro    the hub page
  pages/[slug].astro   the template for every app page (notes.md becomes /notes/)
  components/          Crystal, AppMark (icons), AppList, DownloadBox
  layouts/Base.astro   header, footer, <head>
  lib/github.ts        reads the latest GitHub release at build time
  styles/global.css    colors, type scale, shared styles
  site.ts              Ko-fi, charity and GitHub links
public/                copied to the site as-is (favicon, icons, screenshots)
```

## Editing an app

Open `src/content/apps/notes.md`. The part between the `---` lines holds the structured data: status, features, privacy lines and so on. The text below it is the "about" paragraph.

- **Status:** `released`, `beta`, `in-development` or `planned`. The dot next to the status changes to match.
- **Stone:** the app's color (`rose`, `citrine`, `blue`, `amethyst`, `aventurine`, `clear`). It also sets which crystal facet the app lights.
- **Order:** the app's position in the list and its facet on the crystal (1–6).
- **Features:** add `planned: true` to put a feature under "Coming later".
- **Icon:** put your icon at `public/icons/notes.png` and add `icon: /icons/notes.png`. Without one, the app gets a crystal with its facet lit.
- **Screenshots:** put images in `public/screenshots/notes/` and list them:

  ```yaml
  screenshots:
    - src: /screenshots/notes/shelves.png
      alt: Two shelves of notebooks
      device: phone   # phone, fold or tablet
  ```

  The dashed placeholder frames only show in `npm run dev`. The live site never shows them.

To add an app, copy one of the files, rename it (the file name becomes the URL) and change the fields.

The wording is a first draft based on what each app does today. Read it over, especially the feature lists and the privacy lines, because those are promises.

## Downloads come from GitHub Releases

When a repo has a published release, the app page shows the version, date, size, checksum and a download button for the release's `.apk` (or `.bin`/`.uf2`/`.zip` for firmware). The changelog comes from the release description, written in Markdown.

To publish a version: in the app repo, go to **Releases → Draft a new release**, create a tag like `v1.0.0`, attach your signed APK, write the notes and publish. The site picks it up the next time it builds.

If an app's code is **private**, visitors can't download its release files or open its repo. Keep the code private and create a small **public** repo just for releases (for example `riseordie-85/QuartzGallery-Releases`). Publish releases there, and name it in the app's file:

```yaml
releases: riseordie-85/QuartzGallery-Releases
```

Leave `repo:` out for private code. It's only for public source links.

## Deploying to GoDaddy

1. In cPanel, create the subdomain `quartz.timcordova.com` and note its folder. Create an FTP account for that folder too.
2. The site lives at `riseordie-85/QuartzSite`. Clone it, make changes, and push.
3. In the repo, go to **Settings → Secrets and variables → Actions** and add `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD` and `FTP_DIR`. The workflow file explains each one.
4. Push to `main`. The **Actions** tab shows the build, then the upload.

The site rebuilds on every push, once a day, and from **Actions → Build and deploy → Run workflow**. If the upload fails with a certificate error, change `protocol: ftps` to `protocol: ftp` in `.github/workflows/deploy.yml`.

**Optional: update the site the moment you publish a release.** Add this workflow to an app repo. It needs a secret `SITE_TOKEN` that's allowed to trigger workflows on the site repo.

```yaml
name: Update Quartz site
on:
  release:
    types: [published]
jobs:
  ping:
    runs-on: ubuntu-latest
    steps:
      - run: |
          curl -X POST \
            -H "Authorization: Bearer ${{ secrets.SITE_TOKEN }}" \
            -H "Accept: application/vnd.github+json" \
            https://api.github.com/repos/riseordie-85/QuartzSite/dispatches \
            -d '{"event_type":"app-released"}'
```

## The admin page (/admin/)

Everything the site keeps on the server rather than in this repo is managed at **`/admin/`**: one password, two
sections, **Launcher themes** and **QuartzInk extras**. Additions show up on the site straight away; there's no deploy.

- **Password:** the repository secret `EXTRAS_ADMIN_PASSWORD` (Settings > Secrets and variables > Actions), then run the
  deploy. Only a hash of it is sent to the server. To change it, update the secret and deploy again. (The old address,
  `/extras/admin/`, sends you to the new one.)
- **Sizes:** up to 24 MB per file (`public/admin/.user.ini`).
- **Backups:** uploads live in `/extras/files/` + `/extras/catalog.json` and `/themes/files/` + `/themes/catalog.json`
  on the server. The deploy never touches them, so download a copy of those folders now and then.

## Themes for Quartz Launcher (/themes/)

`/themes/` is a gallery of free themes for Quartz Launcher. Each one is the file Quartz saves under
**Settings > Themes > Save your look as a theme** (`quartz-launcher-theme`, plain JSON with its photo and fonts inside).
Visitors download it and load it in Quartz under **Settings > Themes > Load a theme**.

In **/admin/ > Launcher themes**, choose the theme file and press Add theme. Everything else is optional:

- **Name:** leave it empty to use the name in the file. Renaming a theme later renames it inside the file too.
- **Description:** a few lines about it, shown on its card (line breaks are kept).
- **Credit** and a link.
- **Screenshots:** up to six, made into 720-wide JPEGs. The first leads on the card; visitors can flip through the
  rest. Without any, the card shows the theme's wallpaper photo, or its gradient colors.
- The card also shows a few of the theme's colors and the fonts it uses, read from the file.
- **Font check:** if a theme uses a font that isn't inside the file (one from the maker's list on the phone it was
  made on, like Samsung's), the admin page says so when you add it and marks it in the list. Phones without that font
  would show the default one. Fonts added under Quartz's **Fonts › Your fonts** travel inside the theme.

Each theme can be edited (new text, a new theme file, new screenshots), moved up or down (the site shows them in this
order) or deleted. `src/pages/themes.astro` reads `/themes/catalog.json` in the browser; `public/themes/.htaccess`
lets other pages (later, the launcher itself) read it and makes theme files download rather than open.

## Extras: wallpapers, overlays and fonts for QuartzInk

`/extras/` is a gallery of wallpapers, overlays and fonts for QuartzInk e-readers. The reader's own web dashboard
(**Extras** at `http://quartzink.local`) reads the same list and installs items onto the device.

You add things at **`/admin/`** (QuartzInk extras), the password-protected admin page. Pick the type, give it a name and a credit,
choose the file (or, for a font, all of its style files) and press Add. It shows up
in the gallery and on every reader straight away; there's no deploy.

- **Where things live:** uploads go to `/extras/files/` and the list to `/extras/catalog.json` on the server. They are
  not in this repo, and the deploy never touches them, so download a copy of that folder now and then as a backup.
- **Previews** are made on upload: a small JPEG for wallpapers, a PNG for overlays and a sample image for fonts.
- **Overlays** made at 480 × 800 fit the X4, X4 Pro and Picco and stretch to the X3.
- **Fonts for the X3:** the X4 Pro and Picco load TTF/OTF fonts, but the X3 needs `.cpfont` files. When you add a
  TTF/OTF font, the page asks GitHub to run `.github/workflows/convert-fonts.yml`, which uses QuartzInk's own converter
  (Latin characters, sizes 12–18; `scripts/convert_extras_font.py`) and sends the files back. It takes a few minutes;
  each font in the list shows whether its X3 version is ready, with a button to convert again. It needs a repository
  secret named `EXTRAS_GITHUB_TOKEN`: a fine-grained token with access to only this repo and **Actions: Read and
  write**. The deploy puts it in the server's `config.php`. Uploading your own `.cpfont` files skips the conversion.

The gallery page (`src/pages/extras.astro`) and the readers load `catalog.json` in the browser.
`public/extras/.htaccess` lets readers' dashboards fetch it from another address.


## Stats (/admin/ > Stats) and the counter (/count/)

The site counts visits without tracking anyone. Every page loads `src/components/Counter.astro`, which sends a
tiny note to `public/count/hit.php` for each page view and for any element marked `data-count="name"`. The PHP
keeps only daily totals, one JSON file per day in `/count/data/days/` on the server. No cookies, no IP addresses,
nothing per visitor. Browsers sending Do Not Track or Global Privacy Control, bots, and requests from other sites
aren't counted. The public page `/counts/` (`src/pages/counts.astro`) says exactly what's kept: **change it whenever
the counter changes.**

- **Country and state:** looked up on the server from DB-IP's free City Lite database (CC BY 4.0, credit on
  `/counts/` and in Stats). The deploy downloads the current month's copy to `/count/data/geo.mmdb`; the
  address is used for the lookup and never written down. The reader is MaxMind's open-source PHP reader
  (`public/count/lib/MaxMind/`, Apache 2.0).
- **Clicks:** add `data-count="something:name"` to any link or button and it shows up under Buttons.
- **Stats** shows 7/30/90/365 days: visits, page views, pages, where visits start, buttons, referrers,
  countries, US states, devices, systems, browsers, screen widths, and each app's GitHub download totals.
- **Backups:** like the themes and extras, `/count/data/days/` lives only on the server.

## Install page for QuartzInk (/flash/)

`src/pages/flash.astro` installs QuartzInk over USB from Chrome or Edge, using Espressif's
esptool-js (Web Serial). It supports the Xteink X3/X4, X4 Pro and Boox Picco.

- Visitors pick a version: QuartzInk's latest full release (the default, files named
  `quartzink-<version>-<device>.bin`) or the newest build, the `latest-build` pre-release
  that QuartzInk's CI replaces on every push to `main`. GitHub release files can't be fetched
  by a browser (no CORS), so `public/flash/firmware.php?channel=release|latest` downloads them
  on the server, keeps one copy per channel and device in `public/flash/cache/` (created on
  first use), and serves them from this site. It checks GitHub at most every five minutes.
- Before writing anything, the page reads the reader's chip and partition table and stops
  unless they match the reader picked. X3/X4 and X4 Pro get the app at 0x10000 and a cleared
  otadata (so they boot it even after an SD update). The Picco gets the app at 0xE0000 only;
  its otadata is left alone, because a cleared one would boot its recovery partition.

## Feature tours on an app page (showcases)

An app's Markdown can list `showcases:` (see `src/content/apps/quartzink.md`). Each one is a
tour (`src/components/Showcase.astro`): a device settles onto the table when it scrolls into
view, and gems switch between screenshots with a sheet of text beside them.

- `kind: eink` (default) shows 480×800 screenshots on the e-reader, tinted to its grey panel,
  with an e-ink style flash between pages. `intro: true` plays the intro video first.
- `kind: phone` shows full-page web screenshots under the phone's frame, scrolling slowly
  (visitors can scroll them too); pages cross-fade.
- `title` adds a heading above the tour.
- Files live in `public/<dir>/`: `scene.jpg`, `device.webp`, each slide's image, plus
  `intro.mp4` and `intro-poster.jpg` with `intro`, and `shadow.webp`.
- To change the wording or add a slide, edit its `slides:` list. Blank lines in `text` start a
  new paragraph.
- Visitors who ask for reduced motion get the finished scene with no video or animation.
