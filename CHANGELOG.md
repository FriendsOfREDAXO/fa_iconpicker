Changelog
=========

Version 2.1.0 - xx.12.2026
--------------------------

* Font Awesome wird **nicht mehr mitgeliefert** (AddOn rund 10 MB kleiner). Stattdessen wird die aktuelle **Font Awesome Free 7.x** von den
  GitHub-Releases geladen (#19):
  * bei der Installation, wenn noch kein Paket vorhanden ist
  * auf der Seite **Pakete** per Knopf, sobald eine neuere Free-Version verfügbar ist (Import mit Fortschrittsanzeige, aktives Paket bleibt)
  * per Konsole: `fa_iconpicker:download [--activate]`
* Die Installation bricht nicht mehr ab, wenn kein Paket geladen werden kann (z.B. Server ohne Internetzugriff); die Seite **Pakete** weist
  darauf hin und bietet Download bzw. Upload an
* Dropzone: Source-Map entfernt und Verweise auf nicht vorhandene Source-Maps gelöscht (keine 404-Meldungen in den Entwicklertools)

Version 2.0.0 - 11.12.2026
--------------------------

* **Font Awesome 7** Support, mitgeliefertes Standard-Paket ist jetzt **Font Awesome Free 7.3.1** (statt 6.2.0)
* **Familien & Stile**: statt der festen Stile T/L/R/S/D/B werden alle Familien (Classic, Duotone, Sharp, Sharp Duotone, Brands, Pro+-Familien ...)
  und Stile (Thin, Light, Regular, Semibold, Solid ...) eines Pakets unterstützt, ermittelt aus `metadata/icon-families.yml`
  * neue Picker-Einstellungen `families`, `styles`, `preview-family`, `preview-style`, `add-style`, `style-selector`
  * alte Einstellungen (`weights`, `preview-weight`, `add-weight`, `weight-selector`) werden migriert bzw. weiterhin verstanden
  * Klassen passend zur Paket-Version (`fa-sharp fa-thin` bei FA 6.4+/7, `fal` bei FA 5)
* **FA 7 Pro**: Sharp, Sharp Duotone und Duotone Thin/Light/Regular liegen dort in eigenen CSS-Dateien und werden beim Import an `all.css`/`all.min.css`
  angehängt (vorher falsche Schrift bzw. doppelt dargestellte Duotone-Icons)
* **Kollisionsfrei mit REDAXO**: im Backend wird das Paket-CSS gescopt geladen (nur innerhalb `.rex-fa-scope`, umbenannte Font-Familien)
  und überschreibt das Font Awesome von REDAXO nicht mehr; in eigenen AddOns/YForm-Code per `rex-fa-scope` nutzbar
* **Schrift-URLs ohne Domain**: das Paket-CSS verweist relativ auf `index.php?rex_media_type=font-awesome-font-src&...`, bestehende Pakete werden
  beim Update umgeschrieben; `REX_FA_ICONPICKER[]` gibt ebenfalls eine URL ohne Domain aus und wird zur Laufzeit ausgewertet
* **Upload bis 300 MB** per Chunk-Upload (unabhängig von `upload_max_filesize`/`post_max_size`)
* **Vendor**: Dropzone 5.7.0 → 6.3.5 (u.a. Fixes für Chunk-Uploads; kein Internet Explorer mehr)
* **Import mit Fortschrittsanzeige**: Analyse, Entpacken (nur benötigte Ordner), Icon-Import in Schritten, CSS-Aufbereitung
* Das aktive Paket bleibt bei Installation/Update und Upload erhalten (auch wenn ein neueres Free-Paket mitgeliefert wird); automatisch aktiviert wird nur, wenn noch keins aktiv ist
* Media-Manager-Cache wird bei Paketwechsel geleert (vorher wurde ggf. das alte Paket ausgeliefert); die CSS-URL ändert sich, sobald das CSS neu aufbereitet wird (kein veraltetes CSS aus dem Browser-Cache)
* Suche findet auch Alias-Namen (z.B. `home` → `house`)
* Paketliste lädt keine Icons mehr komplett (schnell auch bei großen Pro-Paketen), Datenbank-Indizes ergänzt
* Sicherheit: CSRF-Schutz für Paket-Aktionen und Upload, Whitelist für Sortierung, Escaping im Picker, Media-Manager-Effekte liefern nur CSS-/Font-Dateien
* **Neue Seite „Test“**: typische Picker-Konfigurationen zum Ausprobieren, inkl. SVG-Einfügen in eine Textarea mit Vorschau
* Fix: Checkboxen in den Einstellungen wurden nicht bzw. falsch gespeichert (#17)
* Fix: Picker in dynamisch hinzugefügten Feldern (MForm-Repeater, mblock ...) – automatische Initialisierung, Wert wird per nativem `input`-/`change`-Event gemeldet (Alpine.js `x-model`); Widget liegt über Block-Editor-Leisten und Modals (#13)
* Fix: Upload von Font Awesome Kits (nur ausgewählte Stile, ohne `all.css`/Unterordner) wird als Subset importiert (#14)
* Neuinstallation überschreibt keine bestehenden Einstellungen mehr
* entfernt: der Versuch einer getrennten Paketauswahl für Frontend/Backend (unveröffentlicht) – das Backend nutzt immer das aktive Paket gescopt
* benötigt REDAXO ^5.15, PHP >= 8.1, Media Manager

> Pakete aus 1.x kennen nur die damaligen Stile. Für Sharp, neue Duotone-Stile etc. das Paket erneut hochladen. Bitte nach dem Update den Cache löschen.

Version 1.2.2 - 02.09.2025
--------------------------

* Fix: Fehler „rex_fa_iconpicker not found“ beim Update/Upgrade des AddOns (#16)

Version 1.2.1 - 23.08.2024
--------------------------

* Upload-Limit für Pakete auf 100 MB erhöht (#12)
* README: veralteten FA6-Hinweis entfernt (#7)

Version 1.2.0 - 23.10.2022
--------------------------

* Font Awesome Free 6.2 wird als Standard-Paket mitgeliefert (ersetzt 5.15.4) (#6)
* Unterstützung für das Dark Theme von REDAXO in der Paketverwaltung

Version 1.1.2 - 18.02.2022
--------------------------

* Pfad-Korrektur für aktives CSS-File, wenn Subset ausgewählt ist
* Backend-Formulare mit korrigierter Form-Action verhindert Probleme mit Installationen in Unterordnern (Packages Page)

> Bitte nach der Installation / dem Update Cache löschen!

Version 1.1.1 - 28.01.2022
--------------------------

* Bugfix mit i18n-Problemen bei install/update
* Bugfix bei Yaml::parse() beim Paket-Import
* Neu: Uninstall hinzugefügt, vollständige Bereinigung

> Bitte nach der Installation / dem Update Cache löschen!

Version 1.1.0 - 27.01.2022
--------------------------

* Zugriff auf Paketinhalte im /data/-Ordner via eigener MediaManager-Effekte
* Highlighting der Major Version in der Paketverwaltung
* voller Support für FA6 Beta 1 (inkl. Thin-Schriftschnitt)

> **ACHTUNG:** Releases nach FA6 Beta 1 enthalten keinen /metadata/-Ordner mehr, weshalb diese gegenwärtig nicht unterstützt werden. Für spätere Releases dieses AddOns ist ein Workaround in Planung.
