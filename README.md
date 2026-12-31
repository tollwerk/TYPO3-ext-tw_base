# tw_base

`tw_base` bringt Grundlagen für Websites mit TYPO3 14: Überschriften mit passender Ebene, strukturierte Daten als JSON-LD, responsive Bilder, SVG-Symbole mit Sprite, Handlungsaufforderungen, Informationen zu Links, die Urheberangaben von Dateien, die Infrastruktur für Fluid-Komponenten aller Pakete von tollwerk und barrierefreie Mails.

Texte der Mails, des Backends und der Einstellungen gibt es auf Englisch, Deutsch, Spanisch, Französisch und Italienisch.

## Installation

Für TYPO3 14 im Composer-Modus:

```sh
composer require tollwerk/tw-base
```

Die Fassung für ältere Versionen von TYPO3 liegt im Zweig `4.x`.

Welche personenbezogenen Daten die Extension verarbeitet, steht in [docs/datenschutz.md](docs/datenschutz.md).

### Update von 4.x

4.x hielt Urheberin oder Urheber einer Datei, ihre Adresse und die Quelle in eigenen Spalten; jetzt stehen sie in `creator` und `source` von EXT:filemetadata und in `tx_twbase_creator_url`. Außerdem erlaubte 4.x NULL im Jahr und in den Feldern der Lizenz, was der Datenbankvergleich nicht in NOT NULL ändern kann. Das Update geht deshalb in drei Schritten:

1. `vendor/bin/typo3 upgrade:run twBase_attributionFrom4x` ersetzt NULL durch 0 und eine leere Zeichenkette und überträgt Name und Quelle, wo die neuen Felder leer sind.
2. Der Datenbankvergleich legt `tx_twbase_creator_url` an.
3. Derselbe Wizard überträgt danach die Adressen; er sagt im ersten Lauf, dass er noch einmal laufen muss.

Die alten Spalten bleiben, bis der Datenbankvergleich sie entfernen darf.

Die Urheberangabe gilt in jeder Sprache gleich, wie `creator` im Core; nur der Name einer eigenen Lizenz lässt sich übersetzen. Der Alternativtext ist wie in 4.x Pflicht, auch für Videos.

## Überschriften

`base:heading` berechnet die Ebene einer Überschrift aus ihrer Stelle im Aufbau der Seite. Eine ausdrückliche Ebene von 1 bis 6 gilt unverändert; `type` legt das Aussehen unabhängig von der Ebene fest, und Ebenen ab 100 ergeben eine versteckte Überschrift der berechneten Ebene.

Überspringt eine Überschrift eine Ebene, steht eine Warnung im Protokoll, und sie trägt die Klasse `Heading--skipped`. Ausgenommen ist die erste Überschrift eines ungecachten Teils, etwa eines Formulars: Er entsteht nach der Seite und kennt die Überschriften davor nicht. Seine Überschriften brauchen deshalb eine ausdrückliche Ebene.

Für die Redaktion legt `tw_base` drei Felder an: `tx_twbase_heading_type` (Darstellung) und `tx_twbase_heading_language` (Sprache) für die Überschrift eines Inhaltselements sowie `tx_twbase_title_language` für den Titel einer Seite. Sie erscheinen im Formular, sobald ein Sitepackage sie in eine Palette aufnimmt:

```php
ExtensionManagementUtility::addFieldsToPalette('tt_content', 'headers', 'tx_twbase_heading_type', 'after:header_layout');
```

`LanguageItems` liefert die Sprachen nach ISO 639-1 mit ihrem eigenen und ihrem englischen Namen; kennt PHP den eigenen nicht, etwa bei Latein, steht allein der englische. Andere Felder binden es über `itemsProcessors` ein.

## Urheberangaben

`base:file.attribution` liefert die Urheberangabe einer Datei oder einer Referenz darauf als `Attribution`: Urheberin oder Urheber mit Adresse, Quelle, Jahr und Lizenz mit Name und Adresse; ohne Urheber und Lizenz NULL. `base:file.uri` liefert die absolute Adresse des Originals, nicht die einer verarbeiteten Kopie; mit `absolute: 0` beginnt sie mit `/`, etwa für die Quellen eines Videos. `base:file.size` liefert Breite und Höhe eines Mediums als `{width, height}`, sobald lean-media es analysiert hat, sonst NULL; TYPO3 selbst kennt die Größe eines Videos nicht.

Die Komponente `twc:file.attribution` zeigt die Angabe sichtbar, etwa in der Bildunterschrift: „Source: images.example.org, Ada Lovelace, 2019, CC BY 4.0“. Quelle, Urheber und Lizenz sind verlinkt, wo sie eine Adresse im Web haben (`http` oder `https`); jeder Wert der Metadaten und der Titel sind maskiert. Das Markup trägt RDFa nach Creative Commons über die Datei (`about`): `cc:attributionName` und `cc:attributionURL` für den Urheber, `dc:dateCopyrighted` für das Jahr und `rel="license"` für die Lizenz. Ein Bild steht dort mit der Adresse der bereinigten Fassung aus `base:picture.whole`, nie mit der des Originals. In den strukturierten Daten der Seite lernt das Bild der Datei (`ImageObject` mit derselben Adresse als `@id`) dasselbe als `author`, `creator`, `copyrightHolder`, `copyrightYear`, `license` und `sameAs`. Ohne Urheber und Lizenz rendert die Komponente nichts. `class` ergänzt Klassen, etwa für die Größe der Schrift.

## Video und Audio

Die Arten `twbase_video` und `twbase_audio` von Inhaltselementen zeigen Video und Audio vom eigenen Server wie in 4.x: Quellen im Feld `assets`, beim Video ein Standbild im Feld `image`, ein Ersatztext für Browser ohne das Element in `bodytext` und Textspuren und Transkripte im Feld `tx_twbase_tracks`. Jede Spur ist ein Datensatz der Tabelle `tx_twbase_track` mit Art, Sprache, dem Schalter „Auf der Seite zeigen“ und einer Datei (WebVTT, SRT oder Text) oder, bei einem Transkript, einem Text aus dem Editor. Ohne eigene Sprache gilt die der Seite. Die Felder nehmen auch `m3u8`, `ogv`, `oga` und `vtt`; `tw_base` ergänzt sie in den Listen `mediafile_ext` und `textfile_ext` und gibt `m3u8` und `m4a` die Medientypen `application/x-mpegurl` und `audio/mp4`. Ein Sitepackage rendert die Arten selbst; die Datensätze liefert der Prozessor `database-query`, ihre Dateien ein Prozessor `files` darunter:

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

Die Komponente `twc:media.player` zeigt das Element `video` oder `audio` mit `preload="metadata"` oder dem Wert des Arguments `preload`, den Quellen, dem Standbild und den gezeigten Spuren außer den Transkripten. Ohne eigenen Ersatztext verweist ein Satz auf die letzte Quelle. In den strukturierten Daten der Seite lernt das Medium (`VideoObject` oder `AudioObject` mit der Adresse der ersten Quelle als `@id`) Name und Beschreibung der ersten Quelle, Datum, Standbild, alle Quellen, die Untertitel und den Text jedes Transkripts, auch eines verborgenen. Rendert `twc:file.attribution` danach den Nachweis derselben Datei, bleibt die Art des Mediums. Das Standbild hat die Breite und Höhe des Videos, mittig zugeschnitten und optimiert von lean-media, ohne Vorschaugrafik. Die Größe stammt von der ersten Quelle, die lean-media gemessen hat; ein WebM oder eine Liste wie `m3u8` misst es nicht. Bis dahin steht das Original. Dieselbe Größe steht als `width` und `height` am `video`, damit der Browser den Platz freihält, bevor das Standbild da ist. Ebenso kommt die Dauer als `data-duration` in Sekunden an das Element, auch für MP3; so zeigt ein Skript sie mit `preload="none"`, bevor der Browser etwas vom Medium lädt. Ergebnisse aus der Zeit vor dieser Angabe kennen keine Dauer, bis lean-media die Datei erneut misst. Die Transkripte zeigt das Sitepackage, etwa zum Aufklappen. `base:language` liefert den Namen einer Sprache wie in der Auswahl, etwa „Deutsch (German)“.

## Komponenten

`tw_base` meldet seine Fluid-Komponenten unter dem Namespace `Tollwerk\Components` mit der **Priorität 10** an und bindet dafür das Präfix `twc`, das alle Pakete von tollwerk für ihre Komponenten teilen. Eine Extension nimmt eine eigene Priorität unter 100, ein Sitepackage eine ab 100; die höhere ersetzt eine Komponente unter demselben Namen.

```php
// Configuration/Fluid/ComponentCollections.php
return [
    'Tollwerk\\Components' => [
        'templatePaths' => [40 => 'EXT:tw_events/Resources/Private/Components'],
    ],
];
```

Zu `Event/Teaser/Teaser.fluid.html` in `Resources/Private/Components` gehören:

- **Ressourcen** unter demselben Pfad in `Resources/Public/Components`: `Teaser.css`, `Teaser.critical.css` für CSS, das inline in den Kopf kommt, und `Teaser.js` als ES-Modul, jeweils nur, wenn es sie gibt. Ein Listener auf `RenderComponentEvent` meldet sie für jede gerenderte Komponente einmal beim AssetCollector an, aus dem Paket, dessen Template gilt; der Seiten-Cache behält sie. Das Stylesheet der Komponente für die Seite einer Site, etwa `twc:a11yclub.page`, kommt vor allen anderen, denn jede Komponente der Site baut darauf auf, auch wenn die Seite ihren Inhalt zuerst rendert. Für ES-Module bildet das Paket `Resources/Public/` oder einen Ordner darüber in `Configuration/JavaScriptModules.php` ab, etwa `'@tollwerk/tw-events/' => 'EXT:tw_events/Resources/Public/'`, und das Modul importiert andere über diese Bezeichner.
- **Beispiele und Angaben** wie Name und Reifegrad in `Teaser.examples.php` neben dem Template. [`tw-kaleidoskop`](https://code.tollwerk.net/tollwerk/typo3/extensions/tw-kaleidoskop) liest, prüft und rendert sie, als Entwicklungsabhängigkeit jedes Pakets mit Komponenten; `tw_base` selbst bindet es nicht ein. Den Aufbau beschreibt dessen README.

Die gemeinsame Laufzeit für JavaScript liegt unter `@tollwerk/tw-base/JavaScript/`. `enhance()` aus `enhance.js` ruft eine Funktion einmal für jedes Element auf, das zu einem Selektor passt, auch für Elemente, die später ins Dokument kommen. Der erste Aufruf wartet, bis der Browser die ganze Seite eingelesen hat, damit kein Element unvollständig ist. Wirft die Funktion für ein Element, meldet `enhance()` den Fehler mit `reportError()` und macht mit den übrigen weiter:

```js
import { enhance } from '@tollwerk/tw-base/JavaScript/enhance.js';

enhance('.FormField__input', (input) => { /* … */ });
```

Mit dem Modul einer Komponente meldet der Listener auch `enhance.js` an. So steht `@tollwerk/tw-base/` in der Import Map der Seite, auch wenn das Paket der Komponente `tw_base` nicht unter `dependencies` nennt; TYPO3 gibt im Frontend nur die Präfixe der Pakete aus, deren Module die Seite lädt, und die ihrer Abhängigkeiten.

Eine Seite kommt mit `config.tx_twbase.resources = 0` ohne die Ressourcen ihrer Komponenten aus, etwa ein Seitentyp, der das reine HTML zeigt. Markup aus `base:script.write` schließt ein solcher Seitentyp mit `excludeTypes` aus.

### Bündel statt Einzeldateien

Der Bau einer Website kann Stylesheets und Skripte zusammenfassen. `config.tx_twbase.bundles` nennt die Liste, die er dabei schreibt:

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
        "@tollwerk/tw-events/Components/Event/Teaser/Teaser.js": "teaser"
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

- **Stylesheets:** Das gemeinsame Stylesheet ersetzt jedes, das es enthält, auch eines aus `f:asset.css`. Ein Stylesheet mit eigenen Attributen wie `media` und eines, das nicht in der Liste steht, bleiben daneben stehen. `apart` nennt, falls vorhanden, eigene Stylesheets für seltene Komponenten; allein Seiten mit einer davon laden sie, nach dem gemeinsamen.
- **Module:** Jedes Bündel steht einmal je Seite im Kopf, als Datei mit `async` und seinem Rang oder mit `code` in der Seite selbst. Ein Modul außerhalb der Liste lädt wie ohne Bündel über die Import Map. Ein Template meldet ein weiteres Modul mit `<base:script.module name="…" />` an, da `f:asset.module` die Bündel nicht kennt.
- **Adressen** der Bündel haben keine Version als Parameter: Die Module importieren einander ohne sie, und eine zweite Adresse führte dasselbe Modul ein zweites Mal aus. Eine Änderung braucht deshalb einen neuen Namen, etwa mit einer Prüfsumme.
- **Weitere Dateien:** `{base:resource.uri(path: 'EXT:…')}` nennt die Adresse der Kopie aus `files`, sonst die der Datei selbst mit ihrer Version.
- **Ohne Liste,** oder solange die Datei fehlt, lädt jede Datei einzeln. Eine Änderung ist damit in der Entwicklung ohne Bau sichtbar.

## Symbole

`base:icon` setzt ein SVG-Symbol an seine Stelle, in der Größe seiner `viewBox` und in der Farbe, die das CSS vorgibt:

```html
<base:icon icon="Plus" class="Icon--type-link" />
```

Jede Extension und jedes Sitepackage meldet seinen Ordner mit Symbolen in `ext_localconf.php` unter einer eigenen Zahl an. Gibt es ein Symbol in mehreren Ordnern, gilt das aus dem Ordner mit der höheren Zahl:

```php
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['tw_base']['iconFolders'][100] = 'EXT:tollwerk/Resources/Private/Icons';
```

- **Sprite:** Vorlagen setzen jedes Symbol als Verweis ein. Die Middleware `IconSprite` zählt die Verweise in der fertigen Seite, auch in ungecachten Teilen wie Formularen. Ein Symbol mit mindestens zwei Verwendungen kommt in den Sprite am Anfang von `<body>`, ein einzelnes steht direkt an seiner Stelle. In HTML ohne `<body>`, etwa einem nachgeladenen Teil, steht jedes Symbol an seiner Stelle.
- **CSS:** Regeln für Teile innerhalb eines Symbols greifen im Sprite nicht über das Element um das Symbol. Farbe, Füllung und Strich gehören deshalb an `.Icon`, von dort erbt sie auch ein Symbol aus dem Sprite.
- **Barrierefreiheit:** Hilfstechnik übergeht das Symbol (`aria-hidden="true"`); die Bedeutung steht im Text daneben.
- **Klassen:** `type` (`inline`, `outline`, `opaque`) und `theme` ergeben Klassen wie `Icon--inline` und `Icon--theme-default`, `class` ergänzt weitere.
- **Unbekannte Symbole** hinterlassen einen HTML-Kommentar.
- **Auswahl im Backend:** Ein Feld vom Typ `select` bietet alle Symbole mit `'itemsProcFunc' => IconLibrary::class . '->addItems'` an und speichert den Dateinamen, den `base:icon` versteht.

## Handlungsaufforderung

`base:cta` ergibt einen Verweis oder eine Schaltfläche mit denselben Klassen; das CSS bringt die Website mit:

```html
<base:cta href="{f:uri.page(pageUid: 3)}">Kontakt aufnehmen</base:cta>
<base:cta cta-type="button" cta-style="outline" type="button">Abspielen</base:cta>
```

`cta-style` und `cta-theme` ergeben die Klassen `CallToAction--…` und `CallToAction--theme-…`, `cta-invert` die Klasse `CallToAction--inverted`. Alle übrigen Angaben werden zu Attributen. `target` gilt allein für Verweise, `disabled` allein für Schaltflächen. Eine Schaltfläche ohne `type` sendet das umgebende Formular ab.

## Markup, das JavaScript braucht

`base:script.write` hält Bedienelemente zurück, die ohne JavaScript keinen Sinn haben, etwa die Steuerung eines Karussells:

```html
<base:script.write condition="navigator.share" excludeTypes="2800">
    <button type="button" class="Share">Teilen</button>
</base:script.write>
```

- **Datenblock:** Das Markup steht in `<script type="text/html" data-write="…">`. Browser ohne JavaScript und Textbrowser zeigen davon nichts, und eine Content Security Policy ohne eingebettete Skripte bleibt möglich. Die gemeinsame Laufzeit ersetzt den Block durch sein Markup, bevor `enhance()` die Module der Komponenten aufruft; ein Modul findet die Elemente wie alle anderen über seinen Selektor.
- **`condition`** nennt eine Eigenschaft, die der Browser haben muss, als Pfad ab `window`. Andere Ausdrücke sind nicht möglich.
- **`excludeTypes`** nennt Seitentypen, die das Markup nicht bekommen.
- **Grenze:** Der Inhalt darf kein `<script>` enthalten, denn dessen Ende beendet auch den Datenblock.

## Text ohne Auszeichnung

`base:format.plain` macht aus Auszeichnung eine Zeile Text, etwa für ein Attribut, einen Titel oder die strukturierten Daten:

```html
<a href="{uri}" title="{record.header -> base:format.plain()}">…</a>
```

Tags fallen weg, Entitäten werden zu Zeichen, und ein „<“ ohne Tag bleibt stehen, etwa in „<3“. Mit `lines: 1` behält der Text seine Umbrüche, etwa in einer Abschrift. Fluid maskiert das Ergebnis wie jeden anderen Wert. In PHP und als `postUserFunc` in TypoScript liefert `Tollwerk\TwBase\Html\PlainText->of` dasselbe, `PlainText::spaced()` behält Leerraum und Umbrüche, etwa für Quelltext.

## Felder eines Datensatzes

`Tollwerk\TwBase\Record\Field` liest ein Feld als Text (`Field::text($record, 'title')`) oder als Zahl (`Field::number($record, 'uid')`), gleich welchen Typ die Datenbank liefert; ein fehlendes Feld ist leer oder 0. `Field::string()` und `Field::integer()` tun dasselbe mit einem einzelnen Wert.

## Mails

`Tollwerk\TwBase\Mail\Mailer` verschickt Mails mit `FluidEmail` des Core, immer als Text und als HTML. Der Mailer erzeugt sie mit der `TemplatedEmailFactory`, also gelten auch die Pfade einer Site in `email.templateRootPaths` und `email.layoutRootPaths`. Eine Extension legt ihre Vorlagen unter einer eigenen Zahl in `$GLOBALS['TYPO3_CONF_VARS']['MAIL']['templateRootPaths']` ab, denn TYPO3 ordnet die Pfade nach ihren Zahlen und hängt die einer Site mit der nächsten Zahl an; ein Schlüssel aus Text bricht die Mails aller Extensions ab. Der Core belegt 0 und 10, `tw_base` legt sein Layout unter 20 ab. Eine Vorlage hat je eine Datei `.fluid.html` und `.fluid.txt` mit `<f:layout name="TwBase" />`, dem Abschnitt `Main` und dem Abschnitt `Reason`, der in einem Satz sagt, warum die Person die Mail bekommt:

```php
$mailer->send($request, new Address($email, $name), 'TwAccounts/Code', $subject, ['code' => $code]);
```

Die Vorlage erhält die übergebenen Variablen, dazu `subject`, `languageCode`, `website`, `sender`, `footerLinks` und `roleDescription`, die Rolle der Mail für Hilfsmittel in ihrer Sprache.

- **Rahmen:** Das Layout setzt das HTML in `twc:mail.frame` mit Sprache, Betreff als Titel und einziger Überschrift der ersten Ebene, Namen der Website und einer Fassung für den dunklen Modus, und darunter `twc:mail.footer`. Für Classic Outlook steht eine Tabelle mit `role="presentation"` in bedingten Kommentaren, die alle anderen Programme nicht sehen.
- **Fußzeile aus der Site:** Das Site Set `tollwerk/tw-base` hat die Einstellungen `twBase.mail.sender` für Absender und Anschrift, `twBase.mail.contact` für die Adresse für Fragen, an die auch Antworten gehen, und `twBase.mail.imprint` für die Seite mit dem Impressum. Eine Site setzt sie im Modul „Sites“ des Backends oder in ihrer `settings.yaml`. Zeigt die Site die Seite des Impressums nicht, weil sie fehlt, gelöscht, verborgen oder abgelaufen ist oder zu einer anderen Site gehört, geht die Mail ohne den Link hinaus, und eine Warnung steht im Log.
- **Bausteine:** `twc:mail.paragraph`, `twc:mail.button`, `twc:mail.code` für einen Code auf eigener Zeile, `twc:mail.facts` für eine Liste von Angaben und `twc:mail.notice` für einen Hinweis. Der Textteil kommt ohne sie aus.
- **Gestaltung:** Die Komponenten tragen nur Klassen; ihr CSS liegt wie bei jeder Komponente unter `Resources/Public/Components/Mail`, die Tokens stehen als Custom Properties in `:root` von `Frame.css`. Beim Versand ersetzt `StyleInliner` jedes Token durch seinen Wert und schreibt die Regeln in die Attribute `style`, weil viele Mailprogramme weder Stylesheets noch Custom Properties kennen; At-Rules wie `@media` für den dunklen Modus kommen in jeder Tiefe in den Kopf. Tokens aus `:root` gelten auf der obersten Ebene; ein `:root` in einem Block wie `@media` gilt nur in diesem Block, über den anderen. Eine Site ändert ein Token mit einer Einstellung unter `twBase.mail.tokens`, im Backend mit Farbwählern: `twBase.mail.tokens.color.accent` setzt `--mail-color-accent`, `twBase.mail.tokens.dark.color.accentText` setzt `--mail-dark-color-accent-text`. Weitere Regeln bringt sie mit `twBase.mail.stylesheet` mit, einem Stylesheet, das nach denen der Komponenten kommt und die Tokens nutzen kann. Ein Test hält die Vorgaben in `Frame.css` und in den Einstellungen gleich.
- **Verzeichnis:** Jede Extension meldet ihre Mails in `Configuration/Mails.php` an, mit Schlüssel, Vorlage, Zweck, Empfänger und Beispielen; den Aufbau beschreibt `MailDefinition`. `MailRegistry` liefert alle Mails, `Mailer::composeExample()` setzt eine mit einem ihrer Beispiele zusammen.
- **Prüfungen:** `MailInspector::inspect()` nennt, was eine Mail unzugänglich macht: fehlende Sprache, fehlender Titel oder fehlendes Farbschema, nicht genau eine Überschrift der ersten Ebene, Tabellen, Bilder ohne Alternativtext, Links ohne sprechenden Text, Links oder Codes, die im Textteil fehlen, Tokens ohne Wert und Kontraste unter WCAG 2.2 AA, gemessen an den Farben in den Attributen `style`, in Hex oder `rgb()`; eine durchscheinende Farbe oder eine andere Schreibweise meldet die Prüfung als nicht prüfbar. So fällt auch eine Farbe einer Site auf, die zu wenig Kontrast hat. Die Tests jeder Extension prüfen damit alle Beispiele ihrer Mails: `self::assertSame([], $inspector->inspect($mail))`.

## Verdichtung des HTML

`PageShrinker` verdichtet das HTML einer Seite mit der Bibliothek `jkphl/html-shrink`, bevor TYPO3 die Seite in den Cache schreibt. Die Website bindet die Bibliothek selbst ein; ohne die Einstellung bleibt jede Seite, wie sie ist:

```sh
composer config repositories.html-shrink vcs git@code.tollwerk.net:joschi-kuphal/html-shrink.git
composer require jkphl/html-shrink
```

```typoscript
config.tx_twbase.shrink = html
config.tx_twbase.shrink.options = BlockWhitespace, BooleanAttributes
config.tx_twbase.shrink.comments = 0

# Eine Seite ausnehmen
[page["uid"] == 233]
  config.tx_twbase.shrink = 0
[global]
```

- **Arten:** `html` verdichtet nach den Regeln von HTML. `sourceopt` wiederholt die Ausgabe der Extension `sourceopt` 5.2.1 für eine umgezogene Website, deren Texte gleich aussehen müssen. Ein anderer Wert ist ein Fehler.
- **Optionen:** `shrink.options` nennt weitere Schritte für `html`, mit Komma getrennt, nach den Namen in `Jkphl\HtmlShrink\Option`. Jede Option setzt etwas voraus, das allein die Website weiß, etwa kein sichtbares Leerzeichen neben Listenpunkten für `BlockWhitespace`; die README von `html-shrink` nennt die Bedingungen. `BodyStartTag` ist nicht geeignet, weil `IconSprite` das Tag `<body>` sucht. Ein unbekannter Name ist ein Fehler.
- **Kommentare:** `shrink.comments = 0` entfernt mit `html` alle Kommentare, auch den Hinweis von TYPO3 im Kopf. Die Platzhalter, die TYPO3 bei jedem Aufruf ersetzt, bleiben.
- **Ungecachte Teile** wie Formulare setzt TYPO3 bei jedem Aufruf in die gecachte Seite ein. Jeder solche Teil aus `USER_INT`, `COA_INT` oder einem ungecachten Extbase-Plugin wird unmittelbar vorher für sich verdichtet, auch einer in einem anderen. Leerraum an seinem Anfang und Ende bleibt als ein Leerzeichen erhalten, damit Wörter im Satz getrennt bleiben; mit `html` und `BlockWhitespace` entfällt er neben Blöcken wie auf der übrigen Seite. In `pre`, `textarea`, `script`, `style` und in Attributen bleibt er unverändert, ebenso ein Teil aus `stdWrap.postUserFuncInt`.
- **Grenzen:** Verdichtet werden allein Seiten, die mit `<!DOCTYPE html>` beginnen. Auf einer Seite mit ungecachten Teilen setzt TYPO3 Titel, Metadaten, CSS und JavaScript erst nach dem Cache ein; `html` verdichtet den Kopf deshalb bei jedem Aufruf in der fertigen Antwort. Auch die Icons, die `IconSprite` nach dem Cache einsetzt, verdichtet `html`. Skripte am Ende einer solchen Seite bleiben unverdichtet, und `sourceopt` lässt auch ihren Kopf, wie er ist.
- **Content Security Policy:** `sourceopt` verträgt sich nicht mit Prüfsummen für eingebettete Skripte und Stile (`useNonce: false` in `csp.yaml`). TYPO3 bildet sie vor der Verdichtung, `sourceopt` entfernt danach auch in Skripten und Stilen leere Zeilen, und der Browser blockiert sie. Einmalwerte, die Voreinstellung von TYPO3, und `html` sind nicht betroffen.

## Bilder und Medien mit lean-media

`base:picture` gibt ein Bild als `picture` mit Quellen in mehreren Breiten aus. Ist der Dienst [lean-media](https://code.tollwerk.net/joschi-kuphal/lean-media) angebunden, kommen die Dateien von dort: für jede Breite die optimierte Fassung des Originals und jedes Format, das kleiner ist, gestaffelt nach Größe; eine Vektorgrafik kommt optimiert von SVGO. Solange ein Ergebnis fehlt, verarbeitet TYPO3 das Bild wie bisher. Von einem animierten GIF zeigt `base:picture` allein das erste Bild; seine Animation liefert `base:file.animation` als Video. Eine Vektorgrafik trägt Breite und Höhe aus ihren Metadaten, damit ihr Platz beim Laden frei bleibt.

```php
// config/system/additional.php oder ext_localconf.php der Website
$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['tw_base']['leanMedia'] = [
    'url' => 'http://lean-media:8080', // leer: keine Anbindung
    'widths' => [320, 640, 960, 1280, 1920], // Breiten jeder neuen Datei, die Vorgabe
    'preview' => true, // Vorschaugrafik für Fotos und deckende Grafiken, die Vorgabe
    'target' => 70, // Qualität der Fotos nach SSIMULACRA 2; ohne Angabe die eines JPEG der Stufe 85
    'build' => '', // Version der Website, etwa der Commit ihres Images; eine neue lässt den Crawler alle Seiten prüfen
];
```

- **Pfade:** lean-media liest die Originale unter demselben absoluten Pfad wie TYPO3, etwa mit `fileadmin` als eingebundenem Ordner und als Wurzel von lean-media. Der Speicher muss lokal und öffentlich sein; Dateien aus Speichern, die nicht öffentlich sind, bekommen keine öffentlichen Kopien unter `public/media/`. Der Ordner `public/media/` gehört zum Datenbestand der Website, wie `fileadmin`.
- **Ablauf:** Eine neue oder ersetzte Datei kommt mit ihren Breiten in die Tabelle `tx_twbase_media` und in die Warteschlange `doctrine` von Symfony Messenger; eine Seite, die eine andere Breite oder einen Ausschnitt braucht, stellt ihre Anfrage selbst ein. Ein Worker arbeitet sie ab: `vendor/bin/typo3 messenger:consume doctrine`. Jeder Schritt fragt lean-media einmal und meldet sich, solange der Dienst rechnet, mit wachsendem Abstand von 10 Sekunden bis 5 Minuten wieder. Ein fertiges Ergebnis lädt er nach `public/media/`, unterhalb des Hashs der Datei und des Rezepts, prüft die Größe jeder Datei und quittiert es danach, sodass lean-media es löscht. Die Seiten, die die Datei zeigen, tragen ihr Cache-Tag `tx_twbase_media_<uid>` und werden danach neu erzeugt. Fehlt eine erzeugte Datei, etwa nach dem Leeren von `public/media/`, holt der Worker das Ergebnis erneut. Ein MP4 mit dem Inhaltsverzeichnis am Ende ersetzt er durch die Fassung mit dem Inhaltsverzeichnis am Anfang, wenn die Datei sich seitdem nicht geändert hat und der Schalter „Nicht optimieren“ aus ist. Wird eine Datei gelöscht oder ersetzt, verschwinden die Zeilen ihres alten Inhalts und die erzeugten Dateien, die keine andere Datei nutzt.
- **Crawler:** `twbase:media:crawl` baut jede Seite der Website einmal auf und fordert so alle Medien an, die sie braucht, auch ohne Besuch. Er beginnt je Sprache mit der Startseite und `sitemap.xml` und folgt den Links; von einer Seite, die eine andere als ihre kanonische Adresse nennt, führen allein diese und Links unterhalb davon weiter. Dazu kommt jede Seite, die TYPO3 für einen Besuch erzeugt, außer einer mit Argumenten, deren Adresse einen persönlichen Schlüssel tragen könnte. Der Aufbau läuft ohne Webserver, ohne Seitencache und ohne die Ersatzbilder von `base:picture`, mit niedrigster Priorität und jede Seite in einem eigenen Prozess, zwei zugleich oder so viele wie `--parallel`. Die Tabelle `tx_twbase_media_page` merkt sich geprüfte Seiten unabhängig von den Caches: Ein geleerter Cache löst nichts aus, eine Änderung öffnet allein die Seiten mit den Cache-Tags des geänderten Datensatzes und die Sitemaps. Jede Seite trägt die Tags der Seiten in ihren Menüs; die Änderung einer Seite im Hauptmenü öffnet deshalb fast alle. Alle Seiten prüft er nach einer neuen Version (`build`), nach geänderten Einstellungen und einmal am Tag, eine gescheiterte nach einer Stunde. Eine Adresse ohne Seite prüft er wieder, sobald eine Änderung, die Sitemap oder ein Besuch sie als sichtbar zeigt. Mehr als 10.000 Adressen nimmt er nicht auf und schreibt dann eine Warnung ins Log. Er endet, sobald nichts mehr offen ist, setzt nach einem Abbruch fort und gehört deshalb in eine Schleife mit kurzer Pause, etwa einer Minute. Ein zweiter Aufruf zur selben Zeit endet sofort. Die Basisadresse der Site braucht dafür Protokoll und Host. Seiten hinter einer Anmeldung prüft er nicht.
- **Übersicht:** Das Modul „Medienoptimierung“ unter „Medien“ zeigt, ob lean-media arbeitet, die Zahl der wartenden, fertigen und gescheiterten Medien samt Fehlern, eine Schätzung der Restzeit, den Stand des Crawlers und die Adressen gescheiterter Seiten. Ohne Prüfung seit zwei Tagen gilt eine Seite wieder als offen, damit ein stehender Crawler auffällt. Das Modul aktualisiert sich alle zehn Sekunden, bis jemand die Aktualisierung anhält; die Anmeldung verlängert das nicht. Andere Extensions fragen denselben Stand bei `Tollwerk\TwBase\Media\MediaOverview` ab.
- **Ohne Anbindung:** Fertige Ergebnisse zeigt `tw-base` auch ohne Adresse von lean-media; neue Aufträge entstehen dann nicht. So kommt eine Live-Website ohne eigenen Dienst aus: Die Stage-Instanz lässt rechnen, und die Tabelle `tx_twbase_media` und der Ordner `public/media/` gehen mit den Inhalten nach Live. Beide Instanzen brauchen dafür dieselben Einstellungen bis auf `url`, weil Breiten, Vorschau und Ziel zur Anfrage gehören.
- **Fehler:** Eine Absage von lean-media, etwa für eine Datei außerhalb seiner Ordner, beendet den Auftrag sofort; ist der Dienst nicht erreichbar, versucht der nächste Schritt es erneut, bis etwa einen Tag lang. Jeder gescheiterte Auftrag und jedes gescheiterte Werkzeug stehen im Log von TYPO3, unter den Komponenten `Tollwerk.TwBase.Media.*`.
- **Befehle:** `twbase:media:submit` stellt alle Bilder, Vektorgrafiken, MP4- und MP3-Dateien ein, die noch keine Anfrage haben, etwa nach einem Import. Ein Datensatz, dessen Datei fehlt, bleibt außen vor, auch ohne Markierung als fehlend. Er stellt außerdem Aufträge erneut ein, die seit einer Stunde ohne Fortschritt sind, etwa nach einem Worker, der mitten in einem Schritt endete; er gehört deshalb regelmäßig ausgeführt, etwa vor jedem Start des Workers. Mit `--retry` entfernt er vorher die gescheiterten Aufträge, sodass ihre Dateien nach Behebung der Ursache einen neuen Auftrag bekommen, und der Crawler prüft die Seiten erneut, die sie zeigen. „path outside the roots“ meldet lean-media auch für eine Datei, die im Moment der Anfrage fehlte. `twbase:media:status` nennt den Zustand des Dienstes, die Zahl der Aufträge je Zustand und die der geprüften, offenen und gescheiterten Seiten und endet mit 1, wenn ein Werkzeug oder ein Auftrag gescheitert ist, mit 2 ohne Anbindung.
- **Nicht optimieren:** Der Schalter an der Datei hält sie von lean-media fern, etwa eine animierte Vektorgrafik, die SVGO beschädigen könnte. Ein MP4, das vor dem Setzen des Schalters schon umgestellt wurde, behält das Inhaltsverzeichnis vorn; Bild und Ton ändern sich dabei nicht.
- **Ausschnitte je Breite:** `breakpoints` gibt für Media Queries einen anderen Ausschnitt, andere Breiten und andere `sizes`, etwa einen quadratischen Ausschnitt auf schmalen Bildschirmen. Jeder Eintrag braucht `media`; `cropVariant`, `srcset` und `sizes` gelten sonst wie für das Bild. Jeder Breakpoint wird zu Quellen für seine Media Query, in der angegebenen Reihenfolge vor denen des Bildes, die letzte ohne `type`. Jede dieser Quellen trägt Breite und Höhe ihrer größten Datei, damit der Browser den Platz des gewählten Ausschnitts freihält. Eine Vektorgrafik erscheint ohne Breakpoints.

  ```html
  <base:picture image="{image}" srcset="640w, 1280w" sizes="(min-width: 64em) 50vw, 100vw"
      breakpoints="{0: {media: '(max-width: 32em)', cropVariant: 'square', srcset: '512w'}}" />
  ```

- **Größte Maße:** `maxWidth` und `maxHeight` begrenzen Breite und Höhe, die das Bild auf der Seite einnimmt, etwa für Logos nebeneinander; das Seitenverhältnis bleibt.
- **Vorschaugrafik:** Liegt für den Ausschnitt des Bildes eine Vorschaugrafik vor, steht sie als SVG im HTML unter dem Bild, bis das Bild sie verdeckt; für Hilfstechnik ist sie verborgen. `base:picture` baut sie dafür aus ihren Formen und deren Werten neu auf, ohne Kennung, Filter, Verweis, Skript und Stil, und meldet das Stylesheet `Picture.css` beim AssetCollector an, das sie weichzeichnet. Die Hülle `span.Picture` liegt mit der Grundlinie des Bildes in der Zeile, wie das `picture` allein. Mit `config.tx_twbase.resources = 0` bleiben Vorschau und Stylesheet weg, denn ohne Stylesheet stünde die Vorschau neben dem Bild. Allein das Bild fordert eine Vorschau an; unter dem Ausschnitt eines Breakpoints liegt die Vorschau des Ausschnitts des Bildes.
- **Qualität:** Ohne `target` rechnet lean-media jedes Foto auf die wahrgenommene Qualität eines JPEG der Stufe 85, rund 84 Punkte nach SSIMULACRA 2. Ein eigenes Ziel gilt allein für Fotos; Grafiken behalten ihre 90 Punkte, das verlangt lean-media ab `22905f3`. Eine Änderung des Ziels ändert das Rezept: Jede Seite fordert ihre Bilder neu an, sobald sie neu entsteht, also nach dem Leeren oder Ablauf des Seitencaches, und `twbase:media:submit` stellt alle Dateien neu ein. Auch Vektorgrafiken, Video und Audio laufen dann erneut durch lean-media, mit demselben Ergebnis. Die Aufträge des alten Rezepts bleiben mit ihren Dateien stehen, bis sich die Datei ändert, und `twbase:media:status` zählt sie mit.
- **Einzelnes Bild:** `base:picture.uri` liefert die Adresse eines Bildes in höchstens einer Breite, für ein Attribut mit einem Bild wie das Standbild eines Videos: `{base:picture.uri(image: poster, width: 1920, height: 1080)}`. Eine Höhe schneidet das Bild mittig auf das Verhältnis von Breite und Höhe zu, es sei denn, es weicht um weniger als ein Pixel davon ab. Die Adresse nennt die Rückfallfassung von lean-media, bis dahin das von TYPO3 verarbeitete Bild.
- **Animation:** `{base:file.animation(files: animations, width: 1200)}` liefert die Quellen einer Animation für ein `video`, die kleinste zuerst, je mit `uri`, `type` und `bytes`. Ein animiertes GIF rechnet lean-media in höchstens dieser Breite in AV1 und VP9 um; eine Datei, die schon ein Video ist, kommt unverändert. Mehrere Dateien sind dieselbe Animation in mehreren Formaten. Bis zum Ergebnis bleibt die Liste leer, und die Seite zeigt allein ihr Standbild. Das braucht lean-media ab `8a8799b`; ein älterer Dienst lehnt den Auftrag ab.
- **Bild für Maschinen:** `{base:picture.whole(image: image)}` liefert für strukturierte Daten die vollständige Adresse des ganzen Bildes in der größten Breite aus `widths`, ohne Metadaten wie den Ort der Aufnahme und nie die des Originals; allein ein GIF kann XMP behalten. Eine Vektorgrafik steht dort mit der von SVGO optimierten Fassung. Bis zum Ergebnis von lean-media verarbeitet TYPO3 das Bild, ein kleines als WebP; geht auch das nicht, bleibt die Adresse leer. In PHP liefert sie `Tollwerk\TwBase\Picture\WholePicture`.
- **Version von lean-media:** Die Quittung braucht `DELETE /media/{sha256}/results/{recipe}`; ein älterer Dienst löscht seine Ergebnisse nicht, und jede Quittung steht als Warnung im Log.

## Entwicklung

```sh
composer install
composer check
```

`composer check` führt alle Prüfungen der [tollwerk guidelines](https://code.tollwerk.net/tollwerk/guidelines) aus, wie die Pipeline. Die Functional-Tests bauen eine leere Instanz von TYPO3 auf SQLite und brauchen dafür `pdo_sqlite`. Die Beispiele der Komponenten von `tw_base` rendert die Pipeline von `tw-kaleidoskop`.

## Lizenz

GPL-2.0-or-later, siehe [LICENSE.md](LICENSE.md).
