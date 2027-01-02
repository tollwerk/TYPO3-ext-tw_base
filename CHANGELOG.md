# Changelog

All notable changes to this extension. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project uses [semantic versions](https://semver.org/). The major version follows that of TYPO3.

## Unreleased

### Added

- `twbase:media:clean` reports the results of lean-media that no page uses any more, and removes them with `--delete`: those with a former `target` and folders without a row, as after an import of the table from another instance.
- A page that a browser may keep gets an answer with the status 304 instead of its content if the browser still has the same one. This needs `config.sendCacheHeaders = 1`.
- `twbase:media:renew` lets lean-media produce finished images and vector graphics anew, as with a new version of it. The pages show the former files until the new ones have arrived.
- `base:file.animation` returns an animated SVG as an image, optimized by SVGO.

- The setting `token` of lean-media: with it, `tw_base` sends the files to a service that shares no folder with the website, as lean-media 1.1 allows. The file travels only if lean-media does not have it yet.
- The module “Media optimization” names the cause for which media wait for another attempt.

### Changed

- The answers 401, 403 and 429 of lean-media no longer fail a file at once. The request is repeated, with a token until the cause is gone, without one for about a day.

### Fixed

- `twbase:media:clean` names the least age of the folders it reports, as it passes over those of the last 30 days by default.
- The player no longer offers a text track in SRT. No browser reads the format, so choosing it showed nothing. The file stays in the structured data.

## 14.5.0 - 2026-12-31

### Changed

- `config.tx_twbase.shrink` needs the package `tollwerk/html-shrink` 2.0, before `jkphl/html-shrink`. A website that shrinks its HTML replaces the package; its settings stay the same.
- The documentation is in English. The README gives an overview, the folder `docs` the details.
- The Composer package no longer contains tests, configuration of the development tools and other files that a website does not need.

## 14.4.0 - 2026-12-31

### Added

- `base:format.plain` and `Tollwerk\TwBase\Html\PlainText` return the text of markup without tags and entities. A “<” without a tag stays, such as in “<3”.
- `Tollwerk\TwBase\Record\Field` reads a field of a record as text or as a number, whatever type the database returns.
- `Tollwerk\TwBase\Component\PageOptions` returns the options of a page from `config.tx_twbase`.

### Changed

- The icon library reads its folders once per request instead of once per icon.

## 14.3.1 - 2026-12-30

### Fixed

- The first heading of an uncached part, such as a form, no longer counts as a skipped level, because `base:heading` does not know the headings before it.

## 14.3.0 - 2026-12-29

### Added

- `twc:media.player` sets the width and the height of a video as soon as lean-media has measured it, so that the browser keeps the space free.

### Fixed

- The unchanged copy of an animated GIF from lean-media no longer lands in the folder of the optimized media.

## 14.2.0 - 2026-12-28

### Added

- `base:file.animation` returns an animated GIF as a video in AV1 and VP9, for animations that people start themselves.

### Changed

- `base:picture`, `base:picture.uri` and `base:picture.whole` show only the first frame of an animated GIF. Before, a GIF without a crop moved by itself.

## 14.1.0 - 2026-12-27

### Added

- `base:picture.whole` and `WholePicture` return the address of the whole image without metadata, for example for structured data.
- `base:picture` has the arguments `maxWidth` and `maxHeight` for the largest size on the page.
- `styles.apart` in the list of the bundles names stylesheets for rare components.

### Changed

- The structured data of a video and `twc:file.attribution` name the version of an image without metadata instead of the original.
- `MediaRepository::find()` remembers finished results until the next change.

## 14.0.1 - 2026-12-27

### Fixed

- On pages with uncached parts, `config.tx_twbase.shrink = html` also shrinks the head, the whitespace around these parts and the icons.

## 14.0.0 - 2026-12-27

Rewritten for TYPO3 14. The branch `4.x` holds the version before.

### Added

- Fluid components in the namespace `Tollwerk\Components` with the prefix `twc`. A page loads the stylesheets and scripts of the components it shows.
- `enhance()` as the common base of the scripts, and bundles for a build with `config.tx_twbase.bundles`.
- Accessible mails as HTML and text: `Mailer`, the layout `TwBase`, the components `twc:mail.*`, the settings `twBase.mail.*` and `MailInspector` for tests.
- `base:icon` with a sprite, and `base:cta` for calls to action.
- `base:picture` with `breakpoints`, `base:picture.uri` and `base:file.size`.
- The connection to lean-media with a queue, a crawler, a backend module and the commands `twbase:media:*`.
- `PageShrinker` for smaller HTML with `config.tx_twbase.shrink`.
- The interface `Tollwerk\TwBase\Exception`, which every exception of the extension implements.

### Changed

- The attribution of a file uses the fields `creator` and `source` of `EXT:filemetadata` and the new field `tx_twbase_creator_url`. The upgrade wizard `twBase_attributionFrom4x` moves the values.
- `twc:file.attribution` escapes all metadata, and links only lead to addresses with `http` or `https`.
- A heading counts as a skip if it leaves out a level after the heading before it. Version 4.x compared it with the level of the area around it.
- `LinkInfo::isExternal()` no longer counts absolute addresses of the same site as external.
- `base:script.write` keeps its markup in a data block instead of using `document.write`. Its `condition` is the path of a property instead of any expression.
- Text tracks point to their content element with the field `parent`.
- `base:picture` no longer extends `f:image`. It offers only formats that TYPO3 can write, and no size above that of the image.
- The addresses in the structured data come from the router instead of the request, so that parameters such as `utm_source` stay out of the page cache.
