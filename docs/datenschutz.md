# Privacy

This page names all personal data that `tw_base` processes, for the records of processing activities of a website that uses it. The extension itself stores no personal data except the attribution of files.

## Attribution of files

- **Data:** name of the person or organization that created a work (`creator` of `EXT:filemetadata`), their address on the web (`tx_twbase_creator_url`) and the year, in the metadata of a file in `sys_file_metadata`
- **Origin:** Editors enter them in the backend. The upgrade wizard `twBase_attributionFrom4x` copies the values of version 4.x.
- **Purpose:** the attribution that licenses such as CC BY require. `twc:file.attribution` publishes it with the file, in the markup and in the structured data of the page.
- **Deletion:** with the metadata of the file, or when editors empty the fields. The columns of version 4.x stay until the database compare removes them.

## Mails

- **Data:** name and mail address of the recipient and the content of the mail, as the calling extension passes them to the `Mailer`, and the sender, the contact address and the imprint from the settings of the site
- **Purpose:** sending the mail
- **Storage:** `tw_base` stores none of these data. The configuration of TYPO3 decides whether a mail stays in a queue or a log.

## Optimization with lean-media

This only applies to websites that use the service [lean-media](https://github.com/tollwerk/lean-media).

- **Data:** images, vector graphics, MP4 and MP3 files from public storages, which can show or record people. Without a token, `tw_base` sends only the path of a file and the widths. With a token, it sends the file itself with its metadata, which can include the place where a photo was taken, and its hash, but not its name. `tx_twbase_media` holds hashes, the state and the list of the results for each file.
- **Recipient:** the service at the address in the configuration, which the operator of the website chooses
- **Metadata:** The versions of a raster image contain no metadata such as EXIF, XMP or the place. The metadata stay in an animated image that lean-media does not change, in a vector graphic that it cannot shrink, and in an MP4 whose index it moves to the beginning.
- **Deletion:** lean-media deletes a file sent to it as soon as no job needs it, after 24 hours at the latest. It deletes a result as soon as `tw_base` has fetched it, or after 24 hours. If a file is deleted or replaced, `tw_base` removes its rows and the results that no other file uses.

`tx_twbase_media_page` and `tx_twbase_media_page_tag` hold the addresses and cache tags of the pages that the crawler checks. A visit adds only the address of a page without arguments, and nothing about the visitor.
