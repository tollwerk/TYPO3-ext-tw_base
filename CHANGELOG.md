# Changelog

Alle nennenswerten Änderungen an der Extension. Das Format folgt [Keep a Changelog](https://keepachangelog.com/de/1.1.0/), und das Projekt nutzt [semantische Versionen](https://semver.org/lang/de/); die Hauptversion folgt der von TYPO3.

## Unreleased

### Hinzugefügt

- `Mailer` und das Layout `TwBase` für Mails als Text und barrierefreies HTML. Der Mailer erzeugt die Mails mit der `TemplatedEmailFactory` des Core, sodass die Pfade einer Site für Mails gelten, auch mit dem Set `typo3/email`; das Layout liegt unter der Zahl 20 in `$GLOBALS['TYPO3_CONF_VARS']['MAIL']['layoutRootPaths']`.
- Fluid-Komponenten unter `Tollwerk\Components` mit dem Präfix `twc` und der Priorität 10; ein Listener meldet die Ressourcen jeder gerenderten Komponente beim AssetCollector an, das Stylesheet der Seite einer Site vor allen anderen. `config.tx_twbase.resources = 0` zeigt eine Seite ohne sie. Das Lesen und Rendern der Beispiele neben dem Template übernimmt `tollwerk/tw-kaleidoskop`.
- Die gemeinsame Laufzeit für JavaScript der Komponenten: `enhance()` unter `@tollwerk/tw-base/JavaScript/enhance.js`. Mit dem Modul einer Komponente meldet der Listener auch die Laufzeit an, damit ihr Präfix in der Import Map steht. `enhance()` wartet, bis die Seite vollständig eingelesen ist.
- `base:icon` für SVG-Symbole aus angemeldeten Ordnern, mit einem Sprite für jedes Symbol, das eine Seite mindestens zweimal zeigt, und `base:cta` für Handlungsaufforderungen als Verweis oder Schaltfläche.
- `base:script.write` hält Markup zurück, das JavaScript braucht, wie in 4.x mit `condition` und `excludeTypes`. Es steht jetzt in einem Datenblock, den `enhance.js` durch das Markup ersetzt, statt in `document.write`; `condition` nimmt den Pfad einer Eigenschaft statt eines beliebigen Ausdrucks.
- Komponenten für Mails unter `twc:mail.*`: Rahmen, Fußzeile, Absatz, Button, Code, Angaben und Hinweis, gestaltet über Tokens, die eine Site in den Einstellungen `twBase.mail.tokens.*` ändert; `StyleInliner` schreibt die Styles inline, mit `tijsverkoyen/css-to-inline-styles`, und beim Versand noch einmal, damit spätere Änderungen an der Mail sie nicht verwerfen.
- Das Site Set `tollwerk/tw-base` mit Absender, Kontaktadresse und Impressum für die Fußzeile der Mails; Antworten gehen an die Kontaktadresse.
- Ein Verzeichnis der Mails aller Extensions aus `Configuration/Mails.php`, `Mailer::composeExample()` und `MailInspector` für die Tests, auch für den Kontrast.
- `PageShrinker` verdichtet das HTML einer Seite vor dem Seiten-Cache und ungecachte Teile vor dem Einsetzen, mit `config.tx_twbase.shrink` je Seite einstellbar. Leerraum am Rand eines ungecachten Teils bleibt als Leerzeichen erhalten.
- Felder für Darstellung und Sprache der Überschrift eines Inhaltselements und für die Sprache eines Seitentitels, wie in 4.x. Ein Sitepackage nimmt sie in seine Paletten auf. Jede Sprache steht einmal zur Wahl.
- Das Interface `Tollwerk\TwBase\Exception`, das jede Exception von tw_base implementiert. Die Exceptions unter `Tollwerk\TwBase\Exception\` erben von ihrer Klasse der Standardbibliothek oder, für View-Helper, von der Exception der View-Helper von Fluid; wer `UnexpectedValueException` fängt, fängt sie weiter.
- Abhängigkeiten: `tijsverkoyen/css-to-inline-styles` schreibt die Styles der Mails in die Attribute `style`, weil viele Programme für Mails Stylesheets im Kopf übergehen; `typo3/cms-filemetadata` bringt die Felder `creator` und `source` der Urheberangabe; `jkphl/html-shrink` verdichtet HTML und kommt nur in Websites hinzu, die die Verdichtung einschalten; `jsdom` gibt den Tests des JavaScript ein DOM ohne Browser.
- `docs/datenschutz.md` nennt die personenbezogenen Daten, die die Extension verarbeitet.

### Geändert

- Neu geschrieben für TYPO3 14, bisher als Pfad-Paket in der Website des Accessibility Club entwickelt. Die Fassung davor liegt im Zweig `4.x`.
- Name, Adresse und Quelle der Urheberangabe heißen jetzt `creator` und `source` wie in EXT:filemetadata und `tx_twbase_creator_url`, statt `tx_twbase_author`, `tx_twbase_author_url` und `tx_twbase_source_url` aus 4.x. Der Upgrade-Wizard `twBase_attributionFrom4x` überträgt die alten Werte, wo die neuen Felder leer sind, und ersetzt NULL im Jahr und in den Feldern der Lizenz, an dem der Datenbankvergleich sonst scheitert; das README beschreibt die Schritte.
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
