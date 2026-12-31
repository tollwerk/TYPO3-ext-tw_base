# tw_base

Building blocks for accessible websites with TYPO3 14: headings with the right level, structured data, responsive images, SVG icons, file attribution, video and audio, Fluid components and accessible mails.

The labels of the mails, the backend and the settings are available in English, German, French, Italian and Spanish.

## Requirements

- PHP 8.5
- TYPO3 14.3 in Composer mode

The branch `4.x` holds the version for TYPO3 10.

## Installation

```sh
composer require tollwerk/tw-base
```

Fluid knows the prefix `base` for the ViewHelpers and `twc` for the components without a declaration in the template.

## ViewHelpers

### Headings

`base:heading` derives the level of a heading from its position in the page. An explicit level from 1 to 6 takes precedence, and `type` sets the look independently of the level. The log names every heading that skips a level.

```html
<base:heading level="{data.header_layout}" type="2">{data.header}</base:heading>
```

Three fields let editors choose the look and the language of a heading (`tx_twbase_heading_type`, `tx_twbase_heading_language`) and the language of a page title (`tx_twbase_title_language`). They appear as soon as a site package adds them to a palette:

```php
ExtensionManagementUtility::addFieldsToPalette('tt_content', 'headers', 'tx_twbase_heading_type', 'after:header_layout');
```

### Structured data

`base:structuredData.*` collects entities while the page renders and prints them as one JSON-LD block:

```html
<base:structuredData.register type="Person" id="{id}" data="{name: person.name}" />
<base:structuredData.set id="{id}" key="jobTitle" value="{person.role}" />
```

### Images

`base:picture` renders an image as `picture` with sources in several widths, and `breakpoints` adds another crop for a media query:

```html
<base:picture image="{image}" srcset="640w, 1280w" sizes="(min-width: 64em) 50vw, 100vw"
    breakpoints="{0: {media: '(max-width: 32em)', cropVariant: 'square', srcset: '512w'}}" />
```

- `maxWidth` and `maxHeight` limit the size on the page and keep the aspect ratio.
- An animated GIF shows its first frame only, so that nothing moves by itself.
- `base:picture.uri` returns the address of a single size, `base:picture.whole` that of the whole image without its metadata, for example for structured data.

TYPO3 processes the images. With [lean-media](https://github.com/tollwerk/lean-media), a separate service, `base:picture` shows smaller files in JPEG XL, AVIF and WebP as soon as they are ready, and `base:file.animation` turns an animated GIF into a video:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['tw_base']['leanMedia'] = [
    'url' => 'http://lean-media:8080',
    'widths' => [320, 640, 960, 1280, 1920],
];
```

A worker (`vendor/bin/typo3 messenger:consume doctrine`) fetches the results. `twbase:media:crawl` requests the images of every page in advance, and `twbase:media:status` and a backend module show the progress.

### Icons

`base:icon` inserts an SVG icon. An icon that a page uses more than once moves into a sprite. Assistive technology ignores icons, so their meaning belongs in the text next to them.

```html
<base:icon icon="Plus" />
```

Each package registers its folder of icons in `ext_localconf.php`. If two folders have an icon of the same name, the higher number wins:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['tw_base']['iconFolders'][100] = 'EXT:sitepackage/Resources/Private/Icons';
```

### Further ViewHelpers

| ViewHelper | Purpose |
| --- | --- |
| `base:cta` | Call to action as a link or a button |
| `base:file.attribution`, `base:file.uri`, `base:file.size` | Attribution, address and dimensions of a file |
| `base:format.plain` | Markup as plain text, for example for an attribute |
| `base:language` | Name of a language |
| `base:link.info` | Details of a link, such as its host |
| `base:script.write` | Markup that only appears with JavaScript |

## Components

- **`twc:file.attribution`** shows author, source, year and license of a file, with RDFa and structured data.
- **`twc:media.player`** plays video and audio from your own server, with text tracks and structured data. Editors maintain them in the content types `twbase_video` and `twbase_audio`; the site package provides their templates.
- **`twc:mail.*`** are the building blocks of the mails.

### Your own components

Packages add components to the shared namespace `Tollwerk\Components`. If two packages have a component of the same name, the higher number wins; `tw_base` uses 10.

```php
// Configuration/Fluid/ComponentCollections.php
return [
    'Tollwerk\\Components' => [
        'templatePaths' => [100 => 'EXT:sitepackage/Resources/Private/Components'],
    ],
];
```

A page loads the stylesheet and the script of a component only if it shows the component. For `Event/Teaser/Teaser.fluid.html` these are the files `Teaser.css`, `Teaser.critical.css` (inline in the head) and `Teaser.js` in `Resources/Public/Components/Event/Teaser/`, each of them optional.

`enhance()` calls a function once for every element that matches a selector, including elements added later:

```js
import { enhance } from '@tollwerk/tw-base/JavaScript/enhance.js';

enhance('.Teaser', (teaser) => { /* … */ });
```

## Mails

`Tollwerk\TwBase\Mail\Mailer` sends accessible mails as HTML and text, with a dark mode and support for classic Outlook:

```php
$mailer->send($request, new Address($email, $name), 'Accounts/Code', $subject, ['code' => $code]);
```

A template consists of a `.fluid.html` and a `.fluid.txt` file with the layout `TwBase` and two sections: `Main` for the content and `Reason` for one sentence on the reason of the mail. The site set `tollwerk/tw-base` holds the settings for the sender, the contact address, the imprint and the colors (`twBase.mail.*`).

`MailInspector::inspect()` lists the barriers in a mail, such as a missing language, links without a meaningful text or a contrast below WCAG 2.2 AA. Use it in your tests:

```php
self::assertSame([], $inspector->inspect($mail));
```

## Smaller HTML

With the library [html-shrink](https://github.com/tollwerk/html-shrink), TYPO3 caches and delivers pages with less HTML:

```sh
composer require tollwerk/html-shrink
```

```typoscript
config.tx_twbase.shrink = html
```

## Upgrading from 4.x

1. Run `vendor/bin/typo3 upgrade:run twBase_attributionFrom4x`. It moves the authors and sources of files to the fields of `EXT:filemetadata`.
2. Update the database schema.
3. Run the wizard again. It moves the addresses of the authors.

See the [changelog](CHANGELOG.md) for all changes.

## Documentation

- [Components](docs/components.md): stylesheets, scripts, bundles, icons and calls to action
- [Images, video and audio](docs/media.md): attribution, text tracks and lean-media
- [Mails](docs/mails.md): templates, settings, design and tests
- [Smaller HTML](docs/html.md)
- [Privacy](docs/datenschutz.md): personal data the extension processes

We develop `tw_base` for our own websites and share it as it is, without a promise of support. Bugs and ideas are welcome in the [issues](https://github.com/tollwerk/TYPO3-ext-tw_base/issues). The development tools come from a package that is not public, so `composer install` in a clone of this repository works for the maintainers only.

## License

`tw_base` is free software under the [GNU General Public License](LICENSE.md), version 2 or any later version, like TYPO3 itself. You may use, change and redistribute it, also in commercial projects. If you pass it on, changed or not, it stays under the same license. It comes without any warranty.

Copyright 2026 [tollwerk GmbH](https://tollwerk.de)
