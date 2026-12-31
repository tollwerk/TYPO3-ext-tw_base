# Changelog

Alle nennenswerten Änderungen an der Extension. Das Format folgt [Keep a Changelog](https://keepachangelog.com/de/1.1.0/), und das Projekt nutzt [semantische Versionen](https://semver.org/lang/de/); die Hauptversion folgt der von TYPO3.

## Unreleased

## 14.4.0 - 2026-12-31

### Hinzugefügt

- `base:format.plain` und `Tollwerk\TwBase\Html\PlainText` liefern den Text einer Auszeichnung ohne Tags und Entitäten. Ein „<“ ohne Tag bleibt stehen, etwa in „<3“.
- `Tollwerk\TwBase\Record\Field` liest ein Feld eines Datensatzes als Text oder Zahl, gleich welchen Typ die Datenbank liefert.
- `Tollwerk\TwBase\Component\PageOptions` liefert die Optionen aus `config.tx_twbase` einer Seite und die Angabe zu ihren Stylesheets und Skripten.

### Geändert

- Die Symbolbibliothek liest ihre Ordner einmal je Anfrage statt einmal je Symbol.

## 14.3.1 - 2026-12-30

### Geändert

- `base:picture` nutzt für Dateien und Argumente dieselben Traits wie die anderen ViewHelper, und `OptimizedPicture::isUnavailable()` entscheidet an einer Stelle, ob eine Datei fehlt, gelöscht ist oder ihr Speicher nicht erreichbar ist. Die Ausgabe ändert sich nicht.

### Behoben

- Die erste Überschrift eines ungecachten Teils, etwa eines Formulars, gilt nicht mehr als übersprungene Ebene: `base:heading` kennt die Überschriften davor nicht, schreibt keine Warnung ins Protokoll und setzt `Heading--skipped` nicht mehr. Einen Sprung innerhalb des Teils und auf der Seite selbst meldet es weiterhin.

## 14.3.0 - 2026-12-29

### Hinzugefügt

- `twc:media.player` nennt Breite und Höhe eines Videos, sobald lean-media es gemessen hat. Der Browser hält damit den Platz frei, bevor das Standbild geladen ist.

### Behoben

- Die unveränderte Kopie, die lean-media zu einem animierten GIF liefert, landet nicht mehr im Ordner der optimierten Medien. Keine Seite zeigt sie.

## 14.2.0 - 2026-12-28

### Hinzugefügt

- `base:file.animation` liefert ein animiertes GIF als Video in AV1 und VP9 von lean-media und Videodateien unverändert, für Animationen, die Menschen selbst starten.

### Geändert

- `base:picture`, `base:picture.uri` und `base:picture.whole` zeigen von einem animierten GIF allein das erste Bild. Bisher blieb ein GIF ohne Zuschnitt unverändert und bewegte sich von selbst.

## 14.1.0 - 2026-12-27

### Hinzugefügt

- `base:picture.whole` und `WholePicture` liefern die Adresse des ganzen Bildes in der größten Breite, ohne Metadaten und nie die des Originals, etwa für strukturierte Daten; ein GIF kann XMP behalten.
- `base:picture` nimmt `maxWidth` und `maxHeight` für die größte gezeigte Größe, etwa eines Logos.
- `styles.apart` in der Liste der Bündel nennt eigene Stylesheets für seltene Komponenten; allein Seiten mit einer davon laden sie.

### Geändert

- Die strukturierten Daten eines Videos nennen das Standbild in der bereinigten Fassung statt als Original.
- `twc:file.attribution` nennt ein Bild in RDFa und in den strukturierten Daten mit der Adresse der bereinigten Fassung statt des Originals. Ein Bild ohne solche Fassung steht in RDFa als namenlose Datei, damit Urheber und Lizenz nicht der Seite gelten.
- `MediaRepository::find()` merkt sich fertige Ergebnisse von lean-media bis zur nächsten Änderung; eine Seite fragt denselben Stand nur noch einmal ab.

## 14.0.1 - 2026-12-27

### Behoben

- Auf Seiten mit ungecachten Teilen, etwa einem Formular, verdichtet `config.tx_twbase.shrink = html` jetzt auch den Kopf und entfernt überflüssigen Leerraum um diese Teile und am Ende der Seite.
- `config.tx_twbase.shrink = html` verdichtet auch die Icons, die `IconSprite` nach dem Cache einsetzt.

## 14.0.0 - 2026-12-27

### Hinzugefügt

- `Mailer` und das Layout `TwBase` für Mails als Text und barrierefreies HTML. Der Mailer erzeugt die Mails mit der `TemplatedEmailFactory` des Core, sodass die Pfade einer Site für Mails gelten, auch mit dem Set `typo3/email`; das Layout liegt unter der Zahl 20 in `$GLOBALS['TYPO3_CONF_VARS']['MAIL']['layoutRootPaths']`.
- Fluid-Komponenten unter `Tollwerk\Components` mit dem Präfix `twc` und der Priorität 10; ein Listener meldet die Ressourcen jeder gerenderten Komponente beim AssetCollector an, das Stylesheet der Seite einer Site vor allen anderen. `config.tx_twbase.resources = 0` zeigt eine Seite ohne sie. Das Lesen und Rendern der Beispiele neben dem Template übernimmt `tollwerk/tw-kaleidoskop`.
- Die gemeinsame Laufzeit für JavaScript der Komponenten: `enhance()` unter `@tollwerk/tw-base/JavaScript/enhance.js`. Mit dem Modul einer Komponente meldet der Listener auch die Laufzeit an, damit ihr Präfix in der Import Map steht. `enhance()` wartet, bis die Seite vollständig eingelesen ist.
- Bündel für Stylesheets und Skripte: Nennt `config.tx_twbase.bundles` die Liste, die der Bau einer Website geschrieben hat, lädt jede Seite ein gemeinsames Stylesheet und die Bündel ihrer Module statt der Einzeldateien, mit Rang im Kopf und ohne Import Map. Ohne die Liste bleibt alles beim Alten. `base:script.module` lädt ein Modul aus einem Template, `base:resource.uri` nennt die Adresse einer Datei oder ihrer Kopie mit Prüfsumme im Namen.
- `base:icon` für SVG-Symbole aus angemeldeten Ordnern, mit einem Sprite für jedes Symbol, das eine Seite mindestens zweimal zeigt, und `base:cta` für Handlungsaufforderungen als Verweis oder Schaltfläche.
- Der Player `twc:media.player` nimmt `preload` entgegen und nennt die Dauer, die lean-media gemessen hat, als `data-duration`; `base:file.duration` liefert sie einzeln. MP3-Dateien gehen dafür ebenfalls an lean-media.
- `base:script.write` hält Markup zurück, das JavaScript braucht, wie in 4.x mit `condition` und `excludeTypes`. Es steht jetzt in einem Datenblock, den `enhance.js` durch das Markup ersetzt, statt in `document.write`; `condition` nimmt den Pfad einer Eigenschaft statt eines beliebigen Ausdrucks.
- Komponenten für Mails unter `twc:mail.*`: Rahmen, Fußzeile, Absatz, Button, Code, Angaben und Hinweis, gestaltet über Tokens, die eine Site in den Einstellungen `twBase.mail.tokens.*` ändert; `StyleInliner` schreibt die Styles inline, mit `tijsverkoyen/css-to-inline-styles`, und beim Versand noch einmal, damit spätere Änderungen an der Mail sie nicht verwerfen.
- Das Site Set `tollwerk/tw-base` mit Absender, Kontaktadresse und Impressum für die Fußzeile der Mails; Antworten gehen an die Kontaktadresse.
- Ein Verzeichnis der Mails aller Extensions aus `Configuration/Mails.php`, `Mailer::composeExample()` und `MailInspector` für die Tests, auch für den Kontrast.
- `PageShrinker` verdichtet das HTML einer Seite vor dem Seiten-Cache und ungecachte Teile vor dem Einsetzen, mit `config.tx_twbase.shrink` je Seite einstellbar, weitere Schritte mit `config.tx_twbase.shrink.options`, ohne Kommentare mit `config.tx_twbase.shrink.comments = 0`. Leerraum am Rand eines ungecachten Teils bleibt als Leerzeichen erhalten.
- Felder für Darstellung und Sprache der Überschrift eines Inhaltselements und für die Sprache eines Seitentitels, wie in 4.x. Ein Sitepackage nimmt sie in seine Paletten auf. Jede Sprache steht einmal zur Wahl.
- Das Interface `Tollwerk\TwBase\Exception`, das jede Exception von tw_base implementiert. Die Exceptions unter `Tollwerk\TwBase\Exception\` erben von ihrer Klasse der Standardbibliothek oder, für View-Helper, von der Exception der View-Helper von Fluid; wer `UnexpectedValueException` fängt, fängt sie weiter.
- `base:picture.uri` liefert die Adresse eines Bildes in einer Breite, auf Wunsch mittig zugeschnitten auf ein Verhältnis; `base:file.size` liefert die Größe eines Mediums, die lean-media gemessen hat. Das Standbild von `twc:media.player` hat damit die Größe des Videos.
- Abhängigkeiten: `tijsverkoyen/css-to-inline-styles` schreibt die Styles der Mails in die Attribute `style`, weil viele Programme für Mails Stylesheets im Kopf übergehen; `typo3/cms-filemetadata` bringt die Felder `creator` und `source` der Urheberangabe; `jkphl/html-shrink` verdichtet HTML und kommt nur in Websites hinzu, die die Verdichtung einschalten; `jsdom` gibt den Tests des JavaScript ein DOM ohne Browser.
- `docs/datenschutz.md` nennt die personenbezogenen Daten, die die Extension verarbeitet.
- Die Anbindung an den Dienst lean-media: `base:picture` zeigt dessen Dateien, sobald sie vorliegen, und sonst die Bildverarbeitung von TYPO3; neue und ersetzte Dateien und die Anfragen der Seiten laufen über die Tabelle `tx_twbase_media` und die Warteschlange `doctrine`. Gelöschte und ersetzte Dateien nehmen ihre erzeugten Dateien mit, und lean-media löscht jedes abgeholte Ergebnis. Dazu die Befehle `twbase:media:submit` und `twbase:media:status` und der Schalter „Nicht optimieren“ an der Datei. Ein Datensatz ohne Datei geht nicht an lean-media. Fertige Ergebnisse zeigt `base:picture` auch ohne Adresse von lean-media, etwa auf einer Live-Website, die sie von ihrer Stage-Instanz erhält. Die Einstellung `target` gibt die Qualität der Fotos vor. Das README beschreibt Einstellungen und Betrieb.
- Der Crawler `twbase:media:crawl` prüft jede Seite im Hintergrund und fordert ihre Medien bei lean-media an, nach einer Änderung allein die betroffenen Seiten. Das Modul „Medienoptimierung“ zeigt den Stand von lean-media, Warteschlange und Crawler. Neue Abhängigkeit: `typo3/cms-backend` für das Modul, in jeder Website schon vorhanden.
- `base:picture` mit `breakpoints` für andere Ausschnitte, Breiten und `sizes` je Media Query und mit der Vorschaugrafik von lean-media als bereinigtes SVG unter dem Bild, weichgezeichnet vom Stylesheet `Picture.css`.
- `base:picture` lässt ein GIF ohne Zuschnitt auf dem Weg über TYPO3 unverändert, wie `tw_base` 4.x, da TYPO3 von einer Animation allein das erste Bild behält.
- `base:picture` gibt einer Vektorgrafik Breite und Höhe aus ihren Metadaten, wie `tw_base` 4.x, damit ihr Platz beim Laden frei bleibt.
- `twc:file.attribution` nimmt einen Titel der Datei vor „Quelle:“. Lizenzen von Creative Commons verweisen auf den Rechtstext in der Sprache der Seite (`legalcode.de`), CC0 auf die Erläuterung (`deed.de`); CC0 heißt „Kein Urheberrechtsschutz (CC0)“, wie in 4.x.
- Video und Audio wie in 4.x: die Arten `twbase_video` und `twbase_audio`, die Tabelle `tx_twbase_track` für Textspuren und Transkripte, jetzt mit dem Element im Feld `parent` statt einer Liste im Element, die Komponente `twc:media.player` mit strukturierten Daten und `base:language` für den Namen einer Sprache. Eine Spur ohne eigene Sprache nimmt die der Seite; in 4.x stand die erste Sprache der Liste vorausgewählt.
- `base:file.uri` mit `absolute: 0` für eine Adresse ab `/`.
- Die Dateiendungen `m3u8`, `ogv`, `oga` und `vtt` in den Listen der erlaubten Dateien, da `security.system.enforceAllowedFileExtensions` sie sonst ablehnt, und die Medientypen von `m3u8` und `m4a` wie in `tw_tollwerk`.
- Beispiele für `twc:media.player` und die Ausgabe von `base:picture`, und `Configuration/ComponentUtilities.php` nennt `enhance.js` für die Liste der Utilities in `tw-kaleidoskop`.
- `Tollwerk\TwBase\Exception\RuntimeException` für Fehler, die erst zur Laufzeit auftreten, etwa einen Dienst, der nicht antwortet.

### Geändert

- Neu geschrieben für TYPO3 14, bisher als Pfad-Paket in der Website des Accessibility Club entwickelt. Die Fassung davor liegt im Zweig `4.x`.
- Name, Adresse und Quelle der Urheberangabe heißen jetzt `creator` und `source` wie in EXT:filemetadata und `tx_twbase_creator_url`, statt `tx_twbase_author`, `tx_twbase_author_url` und `tx_twbase_source_url` aus 4.x. Der Upgrade-Wizard `twBase_attributionFrom4x` überträgt die alten Werte, wo die neuen Felder leer sind, und ersetzt NULL im Jahr und in den Feldern der Lizenz, an dem der Datenbankvergleich sonst scheitert; das README beschreibt die Schritte.
- `twc:file.attribution` maskiert jeden Wert der Metadaten und den Titel; 4.x gab sie unmaskiert aus. Quelle, Adresse der Urheberin oder des Urhebers und Adresse einer eigenen Lizenz gelten allein mit `http` oder `https`, sodass etwa `javascript:` nie in einen Link gelangt.
- Adresse, Jahr, Lizenz und Adresse der Lizenz gelten in jeder Sprache gleich (`l10n_mode` `exclude`), wie `creator`; übersetzte Seiten mischen nach einer Korrektur nicht mehr den neuen Namen mit der alten Lizenz.
- Eine Überschrift gilt als Sprung (`Heading--skipped` und Warnung im Protokoll), wenn sie gegenüber der vorigen Überschrift eine Ebene auslässt. In 4.x zählte die Ebene des umgebenden Bereichs; das meldete auch richtige Gliederungen.
- Der Alternativtext in den Metadaten ist wieder Pflicht wie in 4.x, und Videos haben wieder ein Feld dafür.
- phpcs, PHPStan, Rector und PHP CS Fixer prüfen auch `ext_localconf.php` und das PHP der Komponenten.
- Die Tests des `ComponentLocator` nehmen einen `PackageManager` ohne Pakete statt eines anonymen Stubs.
- Tests, die mehrere Verhalten unter einem Namen prüften, sind nach Verhalten aufgeteilt und benannt.
- `LinkInfo::isExternal()` gilt nur für Adressen, deren Host nicht zur aktuellen Site gehört, zu ihrer Basis oder der einer ihrer Sprachen; eine absolute Adresse der eigenen Website ist kein externer Link mehr. `LinkInfoFactory::create()` nimmt dafür die Site.
- Übersetzungen ins Deutsche, Spanische, Französische und Italienische wie in 4.x, für die Mails, die Felder des Backends und die Einstellungen des Site Sets, deren Bezeichnungen jetzt in `labels.xlf` stehen statt im YAML. Die Rolle der Mail für Hilfsmittel, `aria-roledescription`, und der Name „Alle Rechte vorbehalten“ einer Lizenz kommen in der Sprache der Mail oder der Seite: `twc:mail.frame` hat das Argument `roleDescription`, und `License::title()` und `Attribution::fromMetadata()` nehmen eine Übersetzung als Closure.
- Eine Seite des Impressums, die die Site nicht zeigt, verlinkt nicht mehr still die Startseite: Die Mail geht ohne den Link hinaus, mit einer Warnung im Log. `PageUri::ofPage()` baut die Adresse nur für eine Seite, die die Site zeigt. `Mailer::compose()` und `Mailer::send()` können deshalb eine `Doctrine\DBAL\Exception` werfen, wenn sich die Seite nicht lesen lässt.
- `twc:mail.footer` nimmt den Grund als Slot `reason` statt als Argument: Das Layout maskierte ihn sonst zweimal, aus „Müller & Söhne“ wurde sichtbar „Müller &amp; Söhne“, und ein Link erschien als Text. Die Beispiele der Fußzeile stehen im Slot `footer` des Rahmens statt in seinem Inhalt, sodass jedes eine Fußzeile zeigt.
- `StyleInliner` findet At-Rules wie `@media` mit einem Zähler für Klammern, auch mit drei und mehr Ebenen, und fügt sie wörtlich in den Kopf ein, sodass Werte wie `content: "\201C"` erhalten bleiben. Ein `:root` in `@media` gilt nur dort, statt die Tokens der ganzen Mail zu überschreiben, und die letzte Deklaration in `:root` braucht kein Semikolon mehr. Das Parsen steckt in `MailStylesheet`.
- `MailInspector` prüft den Kontrast auch für Farben, die auf `a` enden, wie `#1a1a1a` oder `#0b4f8a`, wertet Hex mit vier und acht Stellen und `rgb()` aus und meldet eine Farbe, die er nicht messen kann.
- `base:heading`, `base:heading.context.shift` und `base:structuredData.entityContext.wrap` schließen ihren Zustand auch, wenn ihr Inhalt einen Fehler wirft, den TYPO3 in Production anzeigt und dann weiterrendert. Ein Shift nach einem leeren Marker auf der ersten Ebene kehrt dorthin zurück statt auf 0, sodass keine zweite h1 folgt. `type="0"` steht wie in 4.x für den Typ der Ebene, und `base:heading.type.get` nennt nach einem Restore den Typ der Überschrift des wiederhergestellten Kontexts.
- Die IDs der strukturierten Daten gehen von der Adresse aus, die der Router für die Seite baut, nicht von der Adresse der Anfrage, die der Seiten-Cache sonst samt Parametern wie `utm_source` für alle späteren Anfragen behält; `Tollwerk\TwBase\Routing\PageUri` liefert sie auch anderen Extensions. Der Graph beginnt vor jeder Seite leer, auch wenn eine Fehlerseite rendert, während eine andere Seite rendert.
- `base:picture` erbt nicht mehr von `f:image`. Wie dieses gibt es für eine fehlende, gelöschte oder nicht erreichbare Datei nichts aus. Es bietet nur Formate an, die TYPO3 wirklich schreibt, und kein Kandidat ist breiter als das Bild oder sein Ausschnitt, auch wenn TYPO3 Bilder hochskaliert.

### Entfernt

- **Neuer Ort der Beispiele:** `Tollwerk\TwBase\Component\Example` und `Component::examplesFile()`, die beiden Middlewares und die Parameter `tw_example` und `tw_example_signature` liegen jetzt in `tollwerk/tw-kaleidoskop` unter `Tollwerk\TwKaleidoskop\Example`. Pakete mit Beispielen nehmen es als Entwicklungsabhängigkeit auf, laden es in ihren Tests als Extension und passen die `use`-Zeilen an; die Dateien `*.examples.php` bleiben unverändert neben den Vorlagen.
