# Sintoora Kalender (Europagymnasium Auhof)

WordPress-Plugin: zeigt den Schulkalender aus SINTOORA mit Klassenfilter an – ohne Lehrerdaten und Teilnehmerlisten.

- **Lizenz:** GPL-2.0-or-later (siehe `LICENSE`)
- **Voraussetzungen:** WordPress 6.0+, PHP 7.4+
- **Versionen:** Jede Version ist ein Commit mit Tag (`v1.6.0` … `v1.9.1`).

## Wichtig: keine Kalender-Links im Repository

Die Links der Sintoora-Kalender enthalten Token, die wie Passwörter zu behandeln sind. In diesem Repository ist die Voreinstellung `SINTOORA_KALENDER_STANDARD_QUELLEN` deshalb **leer**.

- **Bestehende Website:** Die Links stehen bereits in den Einstellungen, ein Update aus diesem Repository ändert daran nichts.
- **Neue Installation:** Nach dem Aktivieren im Menüpunkt „Sintoora Kalender“ (linke Leiste) die Links eintragen (Form `https://app.sintoora.com/screen/calendar/screen?t=…`).

**Token nie committen**, auch nicht in Issues oder im Wiki.

## Updates auf den Websites

Ab Version 1.9.0 holt sich WordPress neue Versionen **nur noch aus diesem GitHub-Repository** (`Update URI: https://github.com/Europagymnasium-Auhof-Linz/sintoora-wordpress-plugin` im Plugin-Kopf, Klasse `class-sintoora-kalender-updater.php`, nimmt keinen anderen Server an):

- Frühere Versionen: 1.7.0–1.7.2 fragten nur Codeberg, 1.8.0 (Übergang) GitHub und Codeberg. Websites mit einer älteren Version kommen trotzdem hierher: Sie installieren zuerst die Übergangsversion aus Codeberg und finden dann die GitHub-Versionen.

- **Neue Version veröffentlichen = Tag `vX.Y.Z` pushen.** Spätestens nach 6 Stunden zeigt jede Website unter Plugins „Aktualisierung verfügbar“; sofort mit Dashboard → Aktualisierungen → „Erneut prüfen“.
- Installiert wird beim Klick auf „Jetzt aktualisieren“ – oder von selbst, wenn für das Plugin automatische Updates eingeschaltet sind.
- Ein Tag ist damit eine Veröffentlichung: erst taggen, wenn die Version getestet ist. Vorabversionen (`v2.0.0-beta`) werden nicht angeboten.

## Erstinstallation

Für WordPress braucht es eine ZIP-Datei mit dem Ordner `sintoora-kalender/`:

```
git archive --format=zip --prefix=sintoora-kalender/ -o sintoora-kalender-1.9.1.zip v1.9.1
```

`README.md`, `ENTWICKLUNG.md` und die Git-Dateien sind vom Archiv ausgenommen.

---

# Plugin „Sintoora Kalender (Europagymnasium Auhof)“

**Aktuelle Version:** 1.9.1. Die Datei `sintoora-kalender.php` enthält fast alles: PHP, CSS und JavaScript; dazu `class-sintoora-kalender-updater.php` für die Updates.

## Aufgabe
Der Schulkalender aus **SINTOORA** erscheint auf der Website mit Klassenfilter, aber **ohne Suchfeld, ohne Lehrerfilter, ohne Lehrerdaten und ohne Teilnehmerlisten**. Drei Sintoora-Kalender werden zusammengeführt:
- Klassentermine;
- allgemeine Termine (Ferien, Feiertage, schulautonome Tage);
- Reifeprüfung (eigener Filter).

Eingebunden wird er mit `[sintoora_kalender]` (Seite „Klassenkalender“, `/klassenkalender/`).

## Ablauf
1. Der Shortcode gibt nur das Kalender-Gerüst aus; CSS und JS kommen inline.
2. Das Skript lädt die Termine von der eigenen REST-Route `/wp-json/sintoora-kalender/v1/termine` (gleiche Domain).
3. **Serverseitiger Abruf:** WordPress holt die öffentlichen Sintoora-„Screen“-Seiten (`https://app.sintoora.com/screen/calendar/screen?t=<Token>`). Es bereinigt das HTML: nur erlaubte Tags, Stile und Attribute, Teilnehmer werden entfernt. Das Ergebnis wird zwischengespeichert:
   - Transient `sintoora_kalender_termine`, 15 Minuten frisch;
   - Reserve „letzter Stand“ in der Option `sintoora_kalender_letzter_stand`, nicht automatisch geladen.
4. **Aktualisierung im Hintergrund** per WP-Cron (`sintoora_kalender_regelmaessig` alle 15 Minuten, `sintoora_kalender_sofort` bei Bedarf). Eine Sperre erlaubt höchstens einen Abruf pro Minute; nach einem Fehler gibt es 2 Minuten Pause.
5. **Zusammenführen:** Doppelte Termine werden entfernt; Tests ohne Klasse werden ausgeblendet (`SINTOORA_KALENDER_OHNE_KLASSE_AUSBLENDEN`).
6. **gzip-Ausgabe** der REST-Antwort über `rest_pre_serve_request` (rund 1,1 MB → 35 KB).

## Einstellungen und Daten
- **Kalenderadressen:** im Menüpunkt „Sintoora Kalender“ in der linken Leiste, nur für Administrator:innen; bis 1.7.0 unter Einstellungen, die alte Adresse leitet weiter (Option `sintoora_kalender_quellen`). Die Voreinstellung `SINTOORA_KALENDER_STANDARD_QUELLEN` ist leer (ab 1.7.0).
- **Token wie Passwörter behandeln:** Die Token in den Adressen geben Zugriff auf die vollständigen Sintoora-Ansichten (mit Lehrerfilter). Nicht in öffentliche Repositories oder Anleitungen kopieren. Bei Verdacht bei Sintoora neu erzeugen lassen.
- **Grenzen:** max. 5 MB je Abruf, 5000 Termine, 6 s Zeitlimit je Kalender.

## Abhängigkeiten zu anderen Teilen
- Das Plugin **„Auhof Schulseiten“** nutzt für die Terminvorschau der Startseite (`[auhof_termine]`) die Funktionen:
  - `sintoora_kalender_termine()`
  - `sintoora_kalender_terminart()`
  - `sintoora_kalender_hat_klasse()`

  **Diese Funktionsnamen und Rückgabeformate nicht ändern**, sonst zeigt die Startseite nur noch den Link zum Kalender. Das Format ist ein Array mit den Schlüsseln `zeit`, `frisch` und `appointments`; jeder Termin hat `titel`, `raum`, `klassen`, `klassenpart` und `html`, seit 1.9.1 zusätzlich `jahr` (Jahr des Abrufs, Ganzzahl). Die Terminart steht im `<title>` des SVG-Symbols.
- Das Child-Theme setzt vor den Kalender eine unsichtbare Zwischenüberschrift (Filter `do_shortcode_tag`) und gestaltet die Zielgrößen (`.sk …` in `style.css`).

## Risiken / beim Überarbeiten beachten
- **Keine offizielle Schnittstelle:** Ändert Sintoora den Aufbau der Screen-Seiten, liefert der Abruf nichts mehr. Der Kalender zeigt dann den letzten Stand. Prüfen: `wp option get sintoora_kalender_status` auf der Testseite bzw. die REST-Antwort. Langfristig bei Sintoora nach einem ICS- oder JSON-Export fragen.
- **gzip-Ausgabe** über `rest_pre_serve_request`: nach größeren WordPress-Updates prüfen, ob `/wp-json/sintoora-kalender/v1/termine` noch korrekt (gzip und ungzip) antwortet.
- **Testinstallation:** Sind dort externe Verbindungen gesperrt, erscheint immer der letzte gespeicherte Stand.
- **Datum:** Sintoora schreibt Daten ohne Jahr, wenn es das laufende Jahr ist. Maßgeblich ist das Jahr des Abrufs, nicht das des Besuchs. Seit 1.9.1 steht es bei jedem Termin in `jahr`, weil nach einem Teilausfall Termine aus verschiedenen Abrufen im selben Stand liegen können; der Klassenkalender ergänzt es im Browser. Bei älteren gespeicherten Ständen gilt das Jahr von `zeit`. Andere Plugins (Terminvorschau) sollen `$termin['jahr']` verwenden und nur ohne dieses Feld das Jahr von `zeit`. Test: `tests/sintoora-jahr-test.php`.

## Ändern und testen
Ablauf, Tests und Paketbau stehen in `ENTWICKLUNG.md`. Zusätzlich prüfen:
- Klassenkalender bei 390 und 1280 px;
- Filter „Reifeprüfung“ und einzelne Klassen;
- „Frühere Termine anzeigen“;
- Startseite → Terminvorschau.

## Hinweis bei veraltetem Stand (ab 1.6.1)
- Ist der gespeicherte Stand älter als 7 Tage (`SINTOORA_KALENDER_VERALTET_AB`), liefert die REST-Antwort `veraltet: true` und `stand` (Datum/Uhrzeit). Das Skript zeigt dann über der Klassenleiste den Hinweis `.sk-veraltet`: „Hinweis: Die Termine wurden zuletzt am … Uhr aktualisiert. Neuere Änderungen fehlen eventuell.“
- Im Normalfall (regelmäßiger Abruf alle 15 Minuten) erscheint nichts. Der Hinweis zeigt an, dass Sintoora länger nicht erreichbar war oder ein Kalender-Link nicht mehr gilt; Details stehen unter im Menüpunkt „Sintoora Kalender“.
- Das Datenformat (`SINTOORA_KALENDER_DATENFORMAT`) ist unverändert, gespeicherte Termine gelten nach dem Update weiter.

## Updates nur aus GitHub (ab 1.9.0)
- `Update URI: https://github.com/Europagymnasium-Auhof-Linz/sintoora-wordpress-plugin`; die Klasse nimmt nur `github.com` an (Codeberg-Zweig entfernt), eigener Zwischenspeicher `sintoora_update_github_…`. Neue Version = Tag `vX.Y.Z` auf GitHub. Test: `tests/plugin-update-test.php` (80 Prüfungen für beide Plugins).

## Updates aus GitHub und Codeberg (1.8.0, Übergang; 1.7.0–1.7.2 nur Codeberg)
- Ab 1.8.0 fragt die Klasse `Sintoora_Kalender_Updater` (`class-sintoora-kalender-updater.php`, baugleich mit `Auhof_Updater`) GitHub (`Europagymnasium-Auhof-Linz/sintoora-wordpress-plugin`) und Codeberg und nimmt die höhere Version (Gleichstand: GitHub). Fällt eine Quelle aus, zählt die andere (Zwischenspeicher dann 1 h). Umzug abschließen: `Update URI` auf `https://github.com/Europagymnasium-Auhof-Linz/sintoora-wordpress-plugin` setzen und nur noch `github.com` eintragen. Test: `tests/plugin-update-test.php`.
- Updates aus Codeberg: Das Plugin trägt im Kopf `Update URI: https://codeberg.org/europagymnasium-auhof-linz/…`. WordPress fragt deshalb nie wordpress.org (Schutz vor gleichnamigen Fremd-Plugins), sondern ruft `update_plugins_codeberg.org` auf. Die Updater-Klasse liest die Tags des öffentlichen Repositories (`vX.Y.Z`, höchste gültige Version) und bietet das Tag-Archiv als Paket an. Beim Installieren benennt sie den Ordner (Repository-Name) in den Plugin-Ordner um, prüft vorher, dass die Hauptdatei darin liegt, und aktiviert das Plugin bei einem Abbruch wieder so wie vorher. Zwischenspeicher 6 h (nach Fehlern 1 h), „Erneut prüfen“ unter Dashboard → Aktualisierungen leert ihn. **Neue Version veröffentlichen = Tag auf Codeberg** – danach bietet jede Website das Update an (bzw. installiert es, wenn automatische Updates für das Plugin eingeschaltet sind). Die Klasse steckt in beiden Plugins (eigener Name), Änderungen in beiden nachziehen. Test: `tests/codeberg-update-test.php` (bildet Codeberg nach, 46 Prüfungen).
- **Voreinstellung der Kalender-Links leer** (ab 1.7.0, auch in diesem Ordner): Die Token stehen nur in den Einstellungen der jeweiligen Website. Bestehende Seiten behalten ihre Links.

## Menüpunkt (ab 1.7.1)
- Eigener Menüpunkt „Sintoora Kalender“ in der linken Leiste (`add_menu_page`, Position 23 nach dem Raumplan, Symbol Kalender), nur mit `manage_options`, weil auf der Seite die Links mit Token stehen.
- Die alte Adresse `options-general.php?page=sintoora-kalender` leitet weiter (`admin_page_access_denied`). Alle Links im Plugin nutzen `sintoora_kalender_seiten_url()`.
- Auf eigenen Menüseiten zeigt WordPress Speicher- und Fehlermeldungen nicht selbst, deshalb ruft die Seite `settings_errors()` auf.
- Test: `tests/sintoora-menue-test.php` (12 Prüfungen).
