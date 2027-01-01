# Smaller HTML

`PageShrinker` shrinks the HTML of a page with [html-shrink](https://github.com/tollwerk/html-shrink) before TYPO3 caches it:

```typoscript
config.tx_twbase.shrink = html
config.tx_twbase.shrink.options = BlockWhitespace, BooleanAttributes
config.tx_twbase.shrink.comments = 0

# Leave out a page
[page["uid"] == 233]
  config.tx_twbase.shrink = 0
[global]
```

- **Modes:** `html` shrinks by the rules of HTML. `sourceopt` repeats the output of the extension [`sourceopt`](https://extensions.typo3.org/extension/sourceopt) 5.2.1, for a website that leaves it behind and must keep its texts as they look.
- **Options:** `shrink.options` names further steps for `html`. The README of html-shrink explains each option and its risk. Do not use `BodyStartTag`, because the sprite of the icons needs the tag `<body>`.
- **Comments:** `shrink.comments = 0` removes all comments in the mode `html`. The placeholders of TYPO3 stay.
- **Uncached parts** such as forms get shrunk on every request, before TYPO3 inserts them.
- **Limits:** Only pages that begin with `<!DOCTYPE html>` get shrunk. On a page with uncached parts, scripts at the end stay as they are, and `sourceopt` leaves its head as it is.
- **Content Security Policy:** `sourceopt` does not work with hashes for inline scripts and styles (`useNonce: false` in `csp.yaml`). Nonces, the default of TYPO3, work with both modes.

## Unchanged pages

With `config.sendCacheHeaders = 1`, TYPO3 lets browsers keep a page without uncached parts and marks it with an entity tag. When a browser asks again with this tag, the middleware `UnchangedPage` answers with the status 304 and without the content, as long as the page is the same. The tag is the hash of the final HTML, so a change by any middleware counts. Pages with uncached parts, such as forms, and pages for editors have no tag and stay as they are.
