# Images, video and audio

## Attribution of files

`twc:file.attribution` shows the attribution of a file, such as “Source: images.example.org, Ada Lovelace, 2019, CC BY 4.0”. It links source, author and license if they have an address on the web, and it adds RDFa and structured data. Without an author and a license it renders nothing. The alternative text is a required field in the metadata of images and videos.

## Video and audio

The content types `twbase_video` and `twbase_audio` have these fields:

| Field | Content |
| --- | --- |
| `assets` | Sources |
| `image` | Poster of a video |
| `bodytext` | Text for browsers that do not know the element |
| `tx_twbase_tracks` | Text tracks and transcripts, as records of `tx_twbase_track` |

A track has a kind, a language, a file (WebVTT, SRT or text) and a switch for its display on the page. A transcript can have a text from the editor instead of the file. The player leaves out a track in SRT, which no browser reads; offer captions as WebVTT. The site package renders the content types and reads the tracks with data processors:

```typoscript
30 = database-query
30 {
    table = tx_twbase_track
    pidInList.field = pid
    where.dataWrap = parent = {field:uid}
    orderBy = sorting
    as = tracks
    dataProcessing.10 = files
    dataProcessing.10.references.fieldName = file
}
```

`twc:media.player` shows the element with `preload="metadata"`, unless its argument `preload` says otherwise. Its structured data contain the subtitles and the text of every transcript, also of those that the page does not show. The site package shows the transcripts themselves.

## lean-media

[lean-media](https://github.com/tollwerk/lean-media) is a service that finds the smallest file for the same visible quality. Without it, TYPO3 processes the images. With it, `base:picture` shows its files as soon as they are ready.

```php
// config/system/additional.php or ext_localconf.php of the website
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['tw_base']['leanMedia'] = [
    'url' => 'http://lean-media:8080', // empty: no connection
    'token' => '', // token of the website for a service without a shared folder; empty: lean-media reads the files itself
    'widths' => [320, 640, 960, 1280, 1920], // widths of every new file, the default
    'preview' => true, // blurred preview while an image loads, the default
    'target' => 70, // quality of photos in SSIMULACRA 2; by default that of a JPEG with the quality 85
    'build' => '', // version of the website; with a new one, the crawler checks all pages again
];
```

### Operation

- **Files:** Without a token, lean-media reads the originals under the same absolute path as TYPO3. With a token, which needs lean-media 1.1, `tw_base` sends them over HTTP, so the address should begin with `https` outside a trusted network. The token is a secret: read it from the environment. The storage must be local and public. The results go to `public/media/`, which belongs to the data of the website, as `fileadmin` does.
- **Queue:** A new file, or a page that needs another width or crop, adds a request to the queue `doctrine`. A worker processes it: `vendor/bin/typo3 messenger:consume doctrine`. The pages with the file then render anew.
- **MP4 files** with their index at the end get replaced by a copy with the index at the beginning, which starts to play sooner.
- **Exceptions:** The switch “Do not optimize” in the metadata of a file keeps it away from lean-media, for example an animated SVG.
- **Several instances:** An instance without a `url` shows existing results and requests no new ones. A live website can take the results from a staging instance, together with the table `tx_twbase_media` and the folder `public/media/`. Both need the same settings except for `url`.

### Commands

| Command | Effect |
| --- | --- |
| `twbase:media:submit` | Requests all files without a request, for example after an import, and requests stuck for an hour once more. Run it regularly. `--retry` repeats failed ones |
| `twbase:media:crawl` | Renders every page once and so requests all media it needs, before anyone visits it |
| `twbase:media:status` | Reports the service, the requests and the pages. The exit code is 1 after a failure and 2 without a connection |
| `twbase:media:renew <before>` | Produces finished images and vector graphics anew, as with a new version of lean-media. See below |
| `twbase:media:clean` | Reports results that no page uses any more; `--delete` removes them. `--days` is the least age of a folder without a row, 30 by default |

The crawler starts with the home page and `sitemap.xml` of every language and follows the links, up to 10,000 addresses. It skips pages behind a login. After a change it checks only the pages concerned, and once a day all of them. It ends when nothing is left to do, so run it in a loop with a short pause. The base address of the site needs a protocol and a host.

A new version of lean-media does not change finished results. To renew them, run `twbase:media:renew "2027-01-31 12:00"` with the time at which the new version went into operation, regularly and always with the same time, until it reports 0 results in renewal and 0 left:

- `--dry-run` only counts the results.
- `--limit` is the most results in renewal at the same time, 20 by default. It keeps the queue short for new files.
- The pages show the former files until all new ones of an image have arrived. After a failure the former files stay, and the log has the reason.
- A former file whose format the new result no longer has stays in the folder, because an open page may still load it.

The cleanup covers results with another `target` than the configured one, and folders in `public/media/` that no row of the table names. Run it after the crawler has checked all pages with the new `target`. Results in widths and crops that no template asks for any more stay.

If lean-media refuses the token (401) or the access (403) or has too many files of the website waiting (429), the requests stay in the queue and are repeated every five minutes at the latest. With a token they wait until the cause is gone; without one they fail after about a day, as a 403 may then also mean a file outside the folders of lean-media. A file that is too large (413) fails at once.

The module “Media optimization” in the backend shows the progress, the cause of a delay and the errors. The log has the details under `Tollwerk.TwBase.Media.*`.

### Previews and animations

- **Preview:** A small blurred SVG stands below an image until the image has loaded. `config.tx_twbase.resources = 0` turns it off, because it needs a stylesheet.
- **Animation:** `{base:file.animation(files: animations, width: 1200)}` returns the sources of an animation for a `video`, the smallest first. lean-media converts an animated GIF to AV1 and VP9. Until then the list is empty. An animated SVG comes back as an image with the type `image/svg+xml`, which a page shows and hides instead.

## Images for machines

`{base:picture.whole(image: image)}` returns the full address of the whole image in the largest width, without metadata such as the place where it was taken, and never that of the original. Only a GIF can keep XMP data. In PHP, `Tollwerk\TwBase\Picture\WholePicture` does the same.
