# Components

## Priorities

`tw_base` registers its Fluid components in the namespace `Tollwerk\Components` with the priority 10. An extension takes a priority of its own below 100, a site package one from 100. The higher number replaces a component of the same name.

## Stylesheets and scripts

The files of a component have the same path in `Resources/Public/Components` as its template in `Resources/Private/Components`:

| File | Use |
| --- | --- |
| `Teaser.css` | Stylesheet |
| `Teaser.critical.css` | CSS that goes inline into the head |
| `Teaser.js` | ES module |

- **On demand:** A page loads the files of a component once, and only if it shows the component. The page cache keeps this information.
- **Order:** The stylesheet of a component for the whole page, such as `twc:sitepackage.page`, comes before all others.
- **ES modules:** The package maps `Resources/Public/` or a folder above it in `Configuration/JavaScriptModules.php`, such as `'@vendor/sitepackage/' => 'EXT:sitepackage/Resources/Public/'`. Modules import each other by these names.
- **Without files:** `config.tx_twbase.resources = 0` renders a page without the files of its components, for example for a page type that shows plain HTML.

## `enhance()`

`enhance()` waits until the browser has read the whole page, so that no element is incomplete. If the function throws an error for one element, `enhance()` reports it with `reportError()` and goes on with the others.

## Markup that needs JavaScript

`base:script.write` holds back controls that make no sense without JavaScript:

```html
<base:script.write condition="navigator.share" excludeTypes="2800">
    <button type="button" class="Share">Share</button>
</base:script.write>
```

- **`condition`** names a property that the browser must have, as a path from `window`. Other expressions are not possible.
- **`excludeTypes`** names page types that do not get the markup.
- **Data block:** The markup waits in `<script type="text/html">`, which `enhance.js` replaces before it calls the components. This works with a Content Security Policy that forbids inline scripts.
- **Limit:** The content must not contain `<script>`.

## Bundles

The build of a website can combine stylesheets and scripts. `config.tx_twbase.bundles` names the list that the build writes:

```typoscript
config.tx_twbase.bundles = EXT:sitepackage/Resources/Private/Bundles/manifest.json
```

```json
{
    "styles": {
        "file": "EXT:sitepackage/Resources/Public/Bundles/site.9F3K2M7Q.css",
        "sources": ["EXT:sitepackage/Resources/Public/Components/Event/Teaser/Teaser.css"],
        "apart": [
            {
                "file": "EXT:sitepackage/Resources/Public/Bundles/player.5D8WN3EB.css",
                "sources": ["EXT:sitepackage/Resources/Public/Components/Player/Player.css"]
            }
        ]
    },
    "modules": {
        "@tollwerk/tw-base/JavaScript/enhance.js": "core",
        "@vendor/sitepackage/Components/Event/Teaser/Teaser.js": "teaser"
    },
    "bundles": {
        "core": { "file": "EXT:sitepackage/Resources/Public/Bundles/core.7H2LQ4XA.js", "fetchpriority": "high" },
        "teaser": {
            "code": "import{enhance as e}from\"EXT:sitepackage/Resources/Public/Bundles/core.7H2LQ4XA.js\";…",
            "imports": ["EXT:sitepackage/Resources/Public/Bundles/core.7H2LQ4XA.js"]
        }
    },
    "files": {
        "EXT:sitepackage/Resources/Public/JavaScript/head.js": "EXT:sitepackage/Resources/Public/Bundles/head.4TZ6RW2B.js"
    }
}
```

- **Stylesheets:** The common stylesheet replaces every stylesheet it contains, also one from `f:asset.css`. A stylesheet with attributes of its own, such as `media`, stays separate. `apart` is optional and names stylesheets for rare components, which only the pages with these components load.
- **Modules:** Each bundle appears once in the head, as a file with `async` or with its `code` inline. A module that is not in the list loads through the import map. Templates load further modules with `<base:script.module name="…" />`, because `f:asset.module` does not know the bundles.
- **Names:** The addresses of the bundles have no version parameter, because a second address would run the same module twice. A change therefore needs a new name, for example with a checksum.
- **Other files:** `{base:resource.uri(path: 'EXT:…')}` returns the address of the copy in `files`, or else that of the file itself with its version.
- **Without the list,** every file loads separately, so that changes show without a build during development.

## Icons

- **Sprite:** An icon that a page shows at least twice moves into a sprite at the beginning of `<body>`, also if it is in an uncached part such as a form.
- **CSS:** Rules for parts within an icon do not reach an icon from the sprite. Set color, fill and stroke on `.Icon`, from which the icon inherits them.
- **Classes:** `type` (`inline`, `outline`, `opaque`) and `theme` add classes such as `Icon--inline` and `Icon--theme-default`.
- **Unknown icons** leave an HTML comment.
- **Choice in the backend:** A field of the type `select` offers all icons with `'itemsProcFunc' => IconLibrary::class . '->addItems'`.

## Calls to action

```html
<base:cta href="{f:uri.page(pageUid: 3)}">Contact us</base:cta>
<base:cta cta-type="button" cta-style="outline" type="button">Play</base:cta>
```

`cta-style`, `cta-theme` and `cta-invert` add classes such as `CallToAction--outline`; the website provides the CSS. All other arguments become attributes. A button without a `type` submits the form around it.
