# Datenschutz

`tw_base` speichert selbst keine personenbezogenen Daten außer den Urheberangaben von Dateien. Die Tabelle `tx_twbase_media` enthält Ergebnisse der Bildoptimierung, `tx_twbase_media_page` und `tx_twbase_media_page_tag` die Adressen und Cache-Tags der Seiten, die der Crawler dafür prüft. Aus einem Besuch gelangt allein die Adresse einer Seite ohne Argumente dorthin, ohne Angaben zur Person. Diese Seite nennt alle Stellen, an denen die Extension solche Daten verarbeitet, für das Verzeichnis der Verarbeitungstätigkeiten einer Website, die sie einsetzt.

## Urheberangaben von Dateien

- **Daten:** Name der Person oder Organisation, die ein Werk geschaffen hat (`creator` von EXT:filemetadata), ihre Adresse im Web (`tx_twbase_creator_url`) und das Jahr der Entstehung, jeweils in den Metadaten einer Datei in `sys_file_metadata`.
- **Herkunft:** Die Redaktion trägt sie im Backend ein; der Upgrade-Wizard `twBase_attributionFrom4x` überträgt die Werte aus den Spalten von 4.x.
- **Zweck:** Die Urheberangabe, die Lizenzen wie CC BY verlangen. `twc:file.attribution` zeigt sie öffentlich zusammen mit der Datei, im Markup und in den strukturierten Daten der Seite.
- **Löschen:** Mit den Metadaten der Datei, also mit der Datei selbst, oder indem die Redaktion die Felder leert. Die alten Spalten von 4.x bleiben, bis der Datenbankvergleich sie entfernt.

## Mails

- **Daten:** Name und Mailadresse der Empfängerin oder des Empfängers, die die aufrufende Extension dem `Mailer` übergibt, und die Inhalte, die sie in die Mail schreibt; dazu Absender, Kontaktadresse und Impressum aus den Einstellungen der Site.
- **Zweck:** Der Versand der Mail, die die aufrufende Extension auslöst.
- **Speichern und Löschen:** `tw_base` speichert nichts davon. Die Mail geht an den Mailer von TYPO3; ob sie dort in einer Warteschlange oder einem Log bleibt, entscheidet die Konfiguration der Installation unter `$GLOBALS['TYPO3_CONF_VARS']['MAIL']`. Die Warnung im Log, wenn das Impressum fehlt, nennt nur die Seite und die Site.

## Optimierung durch lean-media

- **Daten:** Bilder, Vektorgrafiken und MP4-Dateien aus öffentlichen Speichern der Dateiverwaltung, auf denen Personen zu sehen oder zu hören sein können. Dateien aus Speichern, die nicht öffentlich sind, gehen nicht an lean-media. lean-media liest die Dateien aus dem Ordner der Website; `tw_base` überträgt allein den Pfad und die gewünschten Breiten. Die Tabelle `tx_twbase_media` hält je Datei die Hashes, den Zustand und die Liste der erzeugten Dateien, keine Inhalte.
- **Zweck:** Kleinere Dateien für die Ausgabe der Seiten.
- **Empfänger:** Der Dienst lean-media unter der Adresse aus `$GLOBALS['TYPO3_CONF_VARS']['EXTCONF']['tw_base']['leanMedia']['url']`, im Betrieb der Website selbst. Die erzeugten Fassungen eines Rasterbildes enthalten keine Metadaten wie EXIF, XMP oder Ortsangaben. Die Metadaten der Eingabe behalten nach der Spezifikation von lean-media ein animiertes Bild, das unverändert übernommen wird, eine Vektorgrafik, die SVGO nicht verkleinert, und ein MP4 mit dem Inhaltsverzeichnis vorn, das die Datei in der Dateiverwaltung ersetzt.
- **Löschen:** lean-media löscht ein Ergebnis, sobald `tw_base` alle Dateien abgeholt hat, und ein nicht abgeholtes nach 24 Stunden. Die erzeugten Dateien liegen danach allein unter `public/media/`. Wird eine Datei gelöscht oder ihr Inhalt ersetzt, entfernt `tw_base` ihre Zeilen in `tx_twbase_media` und die erzeugten Dateien, die keine andere Datei mit demselben Inhalt nutzt, und leert den Cache der Seiten, die sie zeigen.

## Sonst

Strukturierte Daten, Überschriften, Bilder und Links geben aus, was Templates und Datensätze ihnen übergeben, und speichern nichts. Die Beispiele der Komponenten laden Datensätze, die ihre Definition nennt, und legen keine an.
