# Font Awesome Icon Picker

**Icon-Picker für Font Awesome ab Version 5 (Free & Pro) inkl. aller Familien und Stile.**

<img alt="Screenshot" height="auto" src="https://github.com/FriendsOfREDAXO/fa_iconpicker/blob/assets/icon_screen.png?raw=true" width="800px"/>

<hr />

Der Iconpicker wird an Text-Eingabefelder angebunden. Beim Klick öffnet sich ein **Picker Widget**. Anschließend werden die Icons des **aktuell eingestellten
Pakets** dynamisch nachgeladen. Über die Einstellungen zu Zeilen und Spalten im Picker Widget kann der Picker beim Scrollen kalkulieren, welche Seite vom
Server nachgeladen werden soll. Dies beugt der Überlastung des Browsers vor und sichert so eine flüssige Navigation – auch bei großen Pro-Paketen mit
zehntausenden Icon-Varianten.

Nutzer mit entsprechender Berechtigung können im Verwaltungsbereich des AddOns **mehrere Font Awesome Pakete hochladen** und unter diesen das für die
Ausgabe präferierte Paket als **Standard-Paket** auswählen.

Font Awesome selbst wird **nicht mitgeliefert**. Bei der Installation lädt das AddOn die **aktuelle Font Awesome Free 7.x** direkt von den
[GitHub-Releases](https://github.com/FortAwesome/Font-Awesome/releases) und importiert sie. Neuere Free-Versionen lassen sich später auf der Seite
**Pakete** mit einem Klick nachladen. Liegt eine Lizenz für ein Pro-Paket vor, kann dieses hochgeladen und genutzt werden.

> **ACHTUNG**: Font Awesome bietet auch Desktop-Pakete zum Download an. Diese werden nicht unterstützt, es erscheint eine entsprechende Fehlermeldung.
> Bitte immer das **Web**-Paket (`fontawesome-pro-x.y.z-web.zip`) hochladen.

## Features

* Paket-Manager
  * lädt die aktuelle **Font Awesome Free 7.x** direkt von GitHub (bei der Installation, per Knopf oder per Konsole, siehe [Font Awesome Free laden](#font-awesome-free-laden))
  * Support für Pro- und Free-Pakete sowie Subsets/Kits (blaues "S" in der Paketübersicht)
  * Upload bis **300 MB** – die Datei wird in Teilen übertragen, die PHP-Limits `upload_max_filesize`/`post_max_size` des Servers spielen daher keine Rolle
  * schrittweiser Import mit **Fortschrittsanzeige** (Upload, Analyse, Icon-Import, CSS-Aufbereitung, Aktivierung)
* Familien und Stile von Font Awesome 6/7: Classic, Duotone, Sharp, Sharp Duotone, Brands sowie alle weiteren Familien eines Pakets
  (z.B. die Pro+-Familien), jeweils mit allen enthaltenen Stilen (Thin, Light, Regular, Semibold, Solid ...)
* komplexer Picker mit zugehöriger Setup-Seite und vielseitigen Anpassungsmöglichkeiten [siehe "Anpassungen"](#anpassungen)
* am Ziel-Feld (input type=text oder textarea) initialisierbar mit von den Standardeinstellungen abweichenden Settings
* Picker-Features (alles einstellbar):
  * Suche nach `Name`, `Label`, `Code`, `Search Terms` und Alias-Namen (z.B. findet `home` das Icon `house`)
  * umschaltbare Vorschau-Familie und Vorschau-Stil
  * Mehrfachauswahl
  * Ergänzung der Stil-Klassen (z.B. `fa-sharp fa-thin` oder bei FA5 `fal`)
  * verschiebbar
  * Wahl des Rückgabewerts (`Name`, `Code`, `Label`, `SVG-Code`)
  * Event-Handler
  * Daten-Anfragen via REX API Klasse
* kollisionsfrei mit dem Font Awesome von REDAXO (siehe [Backend](#font-awesome-im-backend-kollisionsfrei))
* MBlock-Support

-----

## Einbindung Font Awesome im Frontend

Für die Ausgabe eines `<link>`-Tags für das Font Awesome CSS des aktiven Pakets im `<head>`-Bereich des Templates (funktioniert auch in Includes):

```php
<?= rex_fa_iconpicker::getCssLinkTag() ?>
<?php $url = rex_fa_iconpicker::getCssUrl(); ?>
```

Das CSS und die Schriftdateien werden über den Media Manager ausgeliefert (`index.php?rex_media_type=font-awesome&rex_media_file=all.min.css`).
Die Schrift-URLs im CSS sind **relativ** (`index.php?rex_media_type=font-awesome-font-src&rex_media_file=...`) und enthalten keine Domain mehr –
Domain-Wechsel, Staging/Live und Multidomain-Setups funktionieren damit ohne Anpassung.

Beispiel für ein Icon (FA 6/7):

```html
<i class="fa-sharp fa-thin fa-house"></i>
<i class="fa-duotone fa-solid fa-user"></i>
<i class="fa-brands fa-github"></i>
```

-----

## Font Awesome im Backend (kollisionsfrei)

REDAXO bringt im Backend ein eigenes Font Awesome (Free) mit. Würde das Paket des AddOns dort global geladen, überschreiben sich `@font-face`-Definitionen
(z.B. `"Font Awesome 6 Free"`) und globale Klassen wie `.fa`, `.fa-solid` oder `.fa-xxx` gegenseitig – mit falschen oder fehlenden Icons als Folge.

Deshalb lädt das AddOn im Backend eine **gescopte Variante** des Paket-CSS:

* alle Selektoren greifen nur innerhalb eines Elements mit der Klasse **`rex-fa-scope`**
* Font-Familien und Keyframes sind umbenannt (Präfix `rex-fa-ip`) und kollidieren nicht mit REDAXO

Der Picker nutzt diesen Scope automatisch. In eigenen AddOns, YForm Custom Code, Moduleingaben etc. kann man die Icons des Pakets so nutzen –
muss es aber nicht:

```html
<span class="rex-fa-scope"><i class="fa-sharp fa-thin fa-house"></i></span>

<div class="rex-fa-scope">
    <i class="fa-solid fa-user"></i> ... alle Icons in diesem Container nutzen das AddOn-Paket
</div>
```

Ohne `rex-fa-scope` gilt weiterhin das Font Awesome von REDAXO (`rex-icon fa-...`).

Optional (nicht empfohlen) kann in den Einstellungen das ungescopte Paket-CSS zusätzlich global im Backend geladen werden.

-----

## Nutzung des Pickers im Backend

Der Picker wird über die Angabe der Klasse `rex-fa-iconpicker` in Text-Eingabefeldern initialisiert, z.B. in **Moduleingaben**.

```html
<input type="text" class="form-control rex-fa-iconpicker" />
```

----

Alternativ kann man eine Initialisierung mit JavaScript wie folgt vornehmen (im Beispiel mit speziellen Settings für diese Instanz):

```javascript
let fap = new FAPicker(
    document.getElementById('<ID_OF_INPUT_OR_TEXTAREA>'),
    {
        'multiple': true,
        'add-style': true,
        'families': 'classic,sharp',
        'styles': 'thin,solid'
    }
);
```

----

Man kann nach der Initialisierung auf die Picker-Instanz zugreifen:

```javascript
let fap = $("#<ID_OF_INPUT_OR_TEXTAREA>").get(0).FAPicker;
```

----

Standardmäßig wird der Picker geöffnet, sobald man in diesen klickt und schließt, sobald man außerhalb klickt oder den Schließen-Button `X` im
Popup klickt.

### Familien & Stile

Font Awesome unterscheidet ab Version 6 **Familien** (`classic`, `duotone`, `sharp`, `sharp-duotone`, `brands`, bei Pro+ weitere wie `jelly`,
`slab`, `notdog`, ...) und **Stile** (`thin`, `light`, `regular`, `semibold`, `solid`). Welche Kombinationen existieren, wird beim Import aus den
Metadaten des Pakets ermittelt (`metadata/icon-families.yml`, bei älteren Paketen `metadata/icons.yml`).

Im Picker wählt man oben die Familie (Auswahlfeld, nur wenn mehrere erlaubt sind) und am linken Rand den Stil (`T` = Thin, `L` = Light,
`R` = Regular, `SB` = Semibold, `S` = Solid). Im Detail-Overlay (Mouseover) werden alle Varianten des Icons angezeigt, ein Klick wechselt die Vorschau.

Mit `add-style` werden beim Einfügen die passenden Klassen vorangestellt, z.B.:

| Familie / Stil        | eingefügter Wert (FA 6.4+/7)          | FA 5               |
|-----------------------|---------------------------------------|--------------------|
| Classic / Solid       | `fa-solid fa-house`                   | `fas fa-house`     |
| Classic / Thin        | `fa-thin fa-house`                    | –                  |
| Duotone / Light       | `fa-duotone fa-light fa-house`        | `fad fa-house`     |
| Sharp / Regular       | `fa-sharp fa-regular fa-house`        | –                  |
| Sharp Duotone / Solid | `fa-sharp-duotone fa-solid fa-house`  | –                  |
| Brands                | `fa-brands fa-github`                 | `fab fa-github`    |

PHP-Helfer: `rex_fa_iconpicker::getStyleClasses('sharp', 'thin')` liefert `fa-sharp fa-thin` passend zur Version des aktiven Pakets.

### Anpassungen

Funktionen und Aussehen des Pickers können über Attribute für besondere Anwendungsfälle angepasst werden. Viele Einstellungen können, entsprechende
Berechtigung vorausgesetzt, generell angepasst werden.

Die Einstellungen werden über HTML-Attribute mit dem Schema `data-fa-X="VALUE"` direkt am Eingabefeld vorgenommen. Ein Beispiel für 6 Icon-Spalten
und nur Sharp-Icons in Thin und Light:

```html
<input type="text" class="rex-fa-iconpicker" data-fa-columns="6" data-fa-families="sharp" data-fa-styles="thin,light" />
```

#### Alle Einstellungen im Überblick:

* `rows` - Zeilen im Picker Widget
* `columns` - Spalten im Picker Widget
* `offset` - Seiten im Picker Widget die beim Nachladen zusätzlich geladen und gerendert werden (Bsp.: ein Offset von 1 bei 4 Spalten und 5 Zeilen
  bedeutet, dass nicht nur 20 Icons (1 Seite, 4 * 5) nachgeladen werden, sondern 60 - 1 Seite davor und 1 danach)
* `style-selector` - zeigt Familien- und Stil-Auswahl im Picker Widget an [0, 1]
* `movable` - macht das Picker Widget verschiebbar, Doppelklick auf den Move-Button zum Zurücksetzen [0, 1]
* `details-on-hover` - Bei Mouseover über ein Icon wird ein Tooltip mit mehr Infos und allen erlaubten Varianten des Icons gezeigt [0, 1]
* `close-with-button` - Schließen wird nur explizit über einen Close Button im Picker Widget durchgeführt [0, 1]
* `multiple` - erlaubt Mehrfach-Auswahl [0, 1]
* `families` - erlaubte Familien, kommagetrennt, `*` = alle, Wildcards möglich (Bsp.: `classic,duotone`, `sharp*`, `*`)
* `styles` - erlaubte Stile, kommagetrennt, `*` = alle (Bsp.: `thin,solid`); gilt nicht für `brands`
* `add-style` - fügt bei Auswahl eines Icons nicht nur den Namen ein (bspw. `fa-user`), sondern auch die Klassen der aktuell eingestellten
  Familie und des Stils (Bsp.: `fa-sharp fa-thin fa-user`) [0, 1]
* `preview-family` - Familie, die beim Öffnen des Pickers angezeigt wird (Bsp.: `classic`)
* `preview-style` - Stil, der beim Öffnen des Pickers angezeigt wird (Bsp.: `regular`)
* `insert-value` - Wert, der bei Auswahl des Icons ins Ziel-Feld eingetragen werden soll (Standard: `name`) [`name`, `code`, `label`, `svg`]
* `sort-by` - legt die Sortierung der Icons fest (Optionen: `id`,`name`,`label`,`code`,`createdate`)
* `sort-direction` - legt die Sortierungsrichtung fest (`asc` für aufsteigend oder `desc` für absteigend)
* `icons` - legt die Liste der zur Auswahl zugelassen Icons fest; erlaubt Platzhalter mit `*` (Bsp.: `question,user*,*virus*,*-up` - lädt das Icon
  `question` explizit, alle Icons die mit `user` beginnen, alle Icons die irgendwo im Namen `virus` enthalten und alle Icons, die auf `-up` enden)
* `hide-search` - Suchfeld im Kopf des Picker Popups wird versteckt [0, 1]
* `hide-latest-used` - zuletzt benutzte Icons werden in einem Cookie gespeichert und in der "zuletzt benutzt" Sektion angezeigt; 1 versteckt diese [0, 1]
* `latest-used-max` - Anzahl der Icons in der "zuletzt benutzt" Sektion
* `class` - CSS-Klasse, die am äußersten Wrapper-Element des Picker Widgets für eigene Anpassungen angehängt wird
* `icon-class` - CSS-Klasse, die an den Icon Buttons für eigene Anpassungen angehängt wird
* `onbeforeselect` - Event-Handler für den Zeitpunkt, bevor ein Icon in das zugehörige Eingabefeld eingecheckt wird (`return false` verhindert das
  Einfügen in das Eingabefeld, der 1. Funktionsparameter ist das auslösende Button-Object, der 2. Parameter das Ziel-Objekt)
* `onselect` - Event-Handler für den Zeitpunkt, nachdem ein Icon in das zugehörige Eingabefeld eingecheckt wurde (der 1. Funktionsparameter ist der
  Name des Icons, der 2. Parameter das gelöscht-Flag, der 3. Parameter das Ziel-Objekt)
* `onbeforeshow` - Event-Handler: Vor dem Anzeigen des Widgets | 1. Param: Ziel-Feld als DOM-Object
* `onshow` - Event-Handler: Nach dem Anzeigen des Widgets | 1. Param: Ziel-Feld als DOM-Object
* `onbeforehide` - Event-Handler: Vor dem Ausblenden des Widgets | 1. Param: Ziel-Feld als DOM-Object
* `onhide` - Event-Handler: Nach dem Ausblenden des Widgets | 1. Param: Ziel-Feld als DOM-Object

> **Kompatibilität:** Die Einstellungen aus Version 1.x (`weights`, `preview-weight`, `add-weight`, `weight-selector` bzw. die Attribute
> `data-fa-weights` etc.) werden weiterhin verstanden und automatisch auf Familien/Stile umgerechnet. Die gespeicherten Einstellungen werden beim
> Update migriert.

-----

## Test-Seite

Unter **Test** im AddOn-Menü stehen fertige Eingabefelder mit typischen Konfigurationen (Mehrfachauswahl, Familien-/Stil-Filter, Brands, Icon-Liste,
Unicode, Event-Handler, SVG in Textarea). Unter jedem Feld steht der zugehörige HTML-Code zum Kopieren.

-----

## Font Awesome Free laden

* Bei der Installation wird die aktuelle Free-Version 7.x geladen und importiert, sofern noch kein Paket vorhanden ist.
* Die Seite **Pakete** zeigt die aktuelle Free-Version auf GitHub und bietet sie zum Laden an, wenn sie noch nicht installiert ist.
  Der Import läuft wie bei einem Upload mit Fortschrittsanzeige; das aktive Paket wird dabei nicht gewechselt.
* Per Konsole: `php bin/console fa_iconpicker:download` (mit `--activate` wird die Version danach auch aktiv gesetzt).
* Ist GitHub vom Server aus nicht erreichbar (z.B. kein ausgehender Internetzugriff), wird das AddOn trotzdem installiert. Dann das Paket
  `fontawesome-free-7.x.x-web.zip` von [fontawesome.com](https://fontawesome.com/download) herunterladen und auf der Seite **Pakete** hochladen.

-----

## Upload großer Pakete

* Pakete bis 300 MB werden in Teilen (Chunks) hochgeladen. Die Chunk-Größe richtet sich automatisch nach den PHP-Limits des Servers.
* Nach dem Upload startet der Import automatisch und zeigt den Fortschritt je Paket an: Analyse & Entpacken, Icon-Import (in Schritten à 2.000
  Icon-Varianten), CSS-Aufbereitung.
* Ein neues Paket wird nur automatisch aktiviert, wenn noch kein aktives Paket vorhanden ist (oder das aktive Paket erneut hochgeladen wird).
  Ein gesetztes aktives Paket bleibt auch bei Installation/Update oder beim Laden einer neueren Free-Version erhalten; gewechselt wird nur manuell.
* `memory_limit` und `max_execution_time` werden für den Import angehoben, sofern der Server das erlaubt. Da der Import in Schritten läuft, reicht in
  der Regel auch eine kurze `max_execution_time`.
* Entpackt werden nur die benötigten Ordner (`css`, `webfonts` und die in der `package.yml` mit `keep-*` aktivierten Ordner). SVGs werden direkt
  aus dem ZIP in die Datenbank übernommen.

-----

## Update von Version 1.x

* Datenbank und Einstellungen werden automatisch migriert (Stil-Buchstaben → Familie/Stil).
* Beim ersten Backend-Aufruf nach dem Update wird das CSS aller Pakete neu aufbereitet
  (relative Schrift-URLs, gescoptes Backend-CSS).
* Pakete, die mit 1.x importiert wurden, kennen nur die damaligen Stile. Für Sharp, Sharp Duotone, die neuen Duotone-Stile usw. das Paket erneut
  hochladen (ein erneuter Upload derselben Version ersetzt das Paket).
* Bitte nach dem Update den Cache löschen.

## Future Plans / TODO

* Wahl eines Subsets direkt am Ort der Initialisierung (Überschreibung des Standard-Pakets)
* Extension Points für REX API Rückgaben
* Preview-Overlay bei Mouseover über Icon-Value im Text-Feld
