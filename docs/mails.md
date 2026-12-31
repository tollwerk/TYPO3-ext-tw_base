# Mails

## Templates

An extension registers its templates under a number of its own in `$GLOBALS['TYPO3_CONF_VARS']['MAIL']['templateRootPaths']`. The numbers 0 and 10 belong to TYPO3, 20 to the layout of `tw_base`. Do not use a text as the key, because it breaks the mails of all extensions.

A template gets the variables of the call and also `subject`, `languageCode`, `website`, `sender`, `footerLinks` and `roleDescription`.

| Component | Use |
| --- | --- |
| `twc:mail.paragraph` | Paragraph |
| `twc:mail.button` | Link as a button |
| `twc:mail.code` | Code on a line of its own |
| `twc:mail.facts` | List of details |
| `twc:mail.notice` | Notice |

The text version of a mail needs no components.

## Settings of the site

The site set `tollwerk/tw-base` has these settings:

| Setting | Use |
| --- | --- |
| `twBase.mail.sender` | Sender and postal address in the footer |
| `twBase.mail.contact` | Address for questions, which also receives the replies |
| `twBase.mail.imprint` | Page with the imprint. If the site does not show this page, the mail goes without the link, and the log has a warning |
| `twBase.mail.tokens` | Colors and other design tokens |
| `twBase.mail.stylesheet` | Stylesheet with further rules |

## Design

The components have classes only. When a mail is sent, `StyleInliner` writes their CSS into `style` attributes and replaces custom properties by their values, because many mail programs know neither. Rules such as `@media` for the dark mode go into the head.

`twBase.mail.tokens.color.accent` sets the custom property `--mail-color-accent`, and `twBase.mail.tokens.dark.color.accentText` sets `--mail-dark-color-accent-text`. `Frame.css` lists all of them.

## Overview and tests

Each extension lists its mails in `Configuration/Mails.php`, with a key, the template, the purpose, the recipient and examples; see `MailDefinition`. `MailRegistry` returns all mails, and `Mailer::composeExample()` builds one from an example.

`MailInspector::inspect()` reports:

- a missing language, title or color scheme
- more or less than one heading of the first level
- tables, images without an alternative text and links without a meaningful text
- links and codes that the text version lacks
- design tokens without a value
- contrasts below WCAG 2.2 AA, and colors it cannot measure
