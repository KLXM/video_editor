<p align="right">🌎 <a href="https://github.com/KLXM/video_editor/blob/main/README.md">English</a></p>

# Video-Editor für REDAXO 6

> **Kompatibel mit [fluid](https://github.com/KLXM/fluid)**, dem Bearbeiten direkt auf der Website für REDAXO 6. Der Video-Editor funktioniert auch ohne fluid. Mit [fluid plus](https://github.com/KLXM/fluid_plus) ist es eingebunden: Web-Fassungen, Poster und Untertitel im Element „Video“, „Video bearbeiten“ in Medienfeldern.

Videos direkt im Medienpool bearbeiten: **analysieren**, **für das Web optimieren**, **schneiden**, ein **Poster**
wählen und **Untertitel** schreiben – mit ffmpeg, als Aufträge im Hintergrund. Das Gegenstück zum [Image-Editor](https://github.com/KLXM/image_editor).

![Video-Panel in der Medien-Detailansicht: Vorschau, Bewertung, Aufträge und Fassungen](https://raw.githubusercontent.com/KLXM/video_editor/assets/ve-panel-page.png)

- **Analyse** – Auflösung, Codecs, Dauer, Datenrate, ob das Video sofort startet; dazu eine Bewertung der
  Web-Tauglichkeit mit Empfehlungen, die sich mit einem Klick anwenden lassen
- **Optimieren** – Vorlagen für das Web (1080p, 720p, 480p, WebM), Archiv, sofort abspielbar, Ton entfernen,
  Lautstärke angleichen; mehrere Fassungen in einem Schritt
- **Schneiden** – Zeitleiste mit Vorschaubildern, teilen, Abschnitte entfernen, Ränder ziehen; schnell ohne Neukodierung
  oder bildgenau
- **Poster** – Standbild auf das Bild genau wählen
- **Untertitel und Kapitel** – Editor mit Live-Vorschau, Import von VTT und SRT, beim Schneiden automatisch mitgeschnitten
- **Ergebnis** als neue, verknüpfte Fassung oder anstelle des Originals – Verwendungen bleiben erhalten
- **Aufträge im Hintergrund** mit Fortschritt, Abbrechen und erneut Versuchen; immer nur einer zur Zeit
- **Rechte** in drei Stufen: ansehen, bearbeiten, Original ersetzen

> Die Neuentwicklung für REDAXO 6 übernimmt Ideen aus dem AddOn [ffmpeg](https://github.com/FriendsOfREDAXO/ffmpeg) für
> REDAXO 5.

## Installation

```bash
composer require klxm/video_editor:^1.0@beta
php bin/console migrate
```

Voraussetzungen auf dem Server:

- **ffmpeg** und **ffprobe** (ab Version 4.4) – gesucht werden sie im `PATH` und in den üblichen Ordnern (`/usr/bin`,
  `/usr/local/bin`, `/opt/homebrew/bin` …)
- **PHP für die Kommandozeile**, damit Aufträge im Hintergrund laufen (`exec` erlaubt). Ohne arbeitet der Video-Editor den
  Auftrag nach der Antwort des Requests ab, zusätzlich holt der Cronjob `video_editor_work` Liegengebliebenes nach.

Liegen die Programme woanders, lassen sie sich per Umgebungsvariable (z. B. in `.env`) oder in der Konfiguration des
AddOns angeben:

| Umgebungsvariable | Konfiguration | Bedeutung |
| --- | --- | --- |
| `FFMPEG_BIN` | `ffmpeg_path` | Pfad zu ffmpeg |
| `FFPROBE_BIN` | `ffprobe_path` | Pfad zu ffprobe |
| `PHP_CLI` | `php_cli` | PHP für die Kommandozeile (unter PHP-FPM wird es sonst neben dem FPM-Programm gesucht) |
| – | `timeout` | Höchstdauer eines Auftrags in Sekunden (Standard 3600) |

## Analyse

Das Panel erscheint in der Detailansicht jedes Videos im Medienpool (MP4, M4V, MOV, WebM, MKV, OGV, AVI). Es zeigt eine
Vorschau und die wichtigsten Daten und bewertet, wie gut sich das Video für das Web eignet – von 0 bis 100. Abzüge gibt es
für Codecs, die Browser nicht (H.265) oder kaum abspielen, für zu große Auflösungen, hohe Datenraten, Videos, die erst
nach dem vollständigen Laden starten, und für ungeeignete Formate. Zu jedem Hinweis gibt es eine passende Vorlage.

## Optimieren

![Dialog „Video optimieren“: Web 1080p, 720p und 480p angekreuzt, „3 Aufträge, sie laufen nacheinander“](https://raw.githubusercontent.com/KLXM/video_editor/assets/ve-optimize.png)

| Vorlage | Ergebnis |
| --- | --- |
| Web 1080p | H.264/AAC, höchstens 1080 Pixel hoch – passt für fast alles |
| Web 720p | H.264/AAC, höchstens 720 Pixel hoch – für Inhaltsvideos |
| Web 480p | H.264/AAC, höchstens 480 Pixel hoch – für Smartphones und schwache Verbindungen |
| Archiv | H.264 in hoher Qualität, Auflösung bleibt |
| WebM (VP9) | VP9/Opus, höchstens 1080p – zusätzliche, oft kleinere Fassung |
| Sofort abspielbar | ohne Neukodierung: Index an den Anfang (`faststart`) |
| Ton entfernen | ohne Neukodierung – etwa für Hintergrundvideos |
| Lautstärke angleichen | Ton auf −16 LUFS, Bild unverändert |

Verkleinert wird nie über die Auflösung des Originals hinaus. Das Ergebnis wird als **neue Fassung** im Medienpool
angelegt und mit dem Original verknüpft – oder es **ersetzt das Original**, sofern das Format gleich bleibt.

Mehrere Vorlagen lassen sich zusammen ankreuzen, etwa 480p, 720p und 1080p: Jede wird ein eigener Auftrag, sie laufen
nacheinander. Das Original ersetzen geht nur mit einer Vorlage. Auf der Website wählt der Browser dann die passende
Fassung je Bildschirmbreite (siehe [Für Entwickler](#für-entwickler)).

## Schneiden

![Schnitt-Editor: Zeitleiste mit Vorschaubildern, entfernter Abschnitt, bildgenauer Schnitt](https://raw.githubusercontent.com/KLXM/video_editor/assets/ve-cut.png)

Abspielkopf setzen, mit **Teilen** zerlegen, Abschnitt anklicken und **entfernen** – oder seine Ränder ziehen.
**Ergebnis abspielen** springt über die entfernten Teile, die neue Länge steht darunter.

| Taste | Wirkung |
| --- | --- |
| Leertaste | abspielen / anhalten |
| ← → | ein Bild zurück / vor (mit ⇧ eine Sekunde) |
| Pos1 / Ende | an den Anfang / ans Ende |
| S | am Abspielkopf teilen |
| I / O | Anfang / Ende des gewählten Abschnitts hierher |
| Entf | Abschnitt entfernen |
| ⌘Z / Strg+Z | rückgängig |

Zwei Arten zu schneiden:

- **Genau** – bildgenau, das Video wird dafür neu kodiert (H.264/AAC, bei WebM VP9/Opus)
- **Schnell** – ohne Neukodierung, sofort fertig und ohne Qualitätsverlust. Ein Abschnitt kann dann aber nur an einem
  Schlüsselbild beginnen. Der Editor zeigt die Schlüsselbilder auf der Zeitleiste und gelb, was dadurch zusätzlich
  mitkommt; bliebe so nichts herausgeschnitten, empfiehlt er „Genau“.

![Schneller Schnitt: Schlüsselbilder und gelb markierter Vorlauf](https://raw.githubusercontent.com/KLXM/video_editor/assets/ve-cut-fast.png)

Untertitel werden mitgeschnitten: Einträge in entfernten Teilen fallen weg, angeschnittene werden gekürzt, alles danach
rückt nach vorn. Die neue Fassung bekommt eigene Untertitel-Dateien; ersetzt der Schnitt das Original, werden dessen
Dateien angepasst.

## Poster

![Poster wählen: Video mit Schritten um eine Sekunde und ein Bild](https://raw.githubusercontent.com/KLXM/video_editor/assets/ve-poster.png)

Stelle im Video suchen, mit „±1 Bild“ genau treffen, übernehmen: Das Standbild landet als JPEG im Medienpool, in derselben
Kategorie, und ist mit dem Video verknüpft. Ein neues Poster ersetzt die Datei des bisherigen – wo es verwendet wird,
erscheint gleich das neue.

## Untertitel und Kapitel

![Untertitel-Editor: Video mit Live-Vorschau, Einträge mit Zeiten und Text](https://raw.githubusercontent.com/KLXM/video_editor/assets/ve-subtitles.png)

Je Video beliebig viele Spuren – Untertitel, Untertitel für Gehörlose (mit Geräuschen) und Kapitel, je Sprache. Der
Editor zeigt jede Änderung sofort im Video:

- **Eintrag am Abspielkopf** (Taste N) – beginnt an der aktuellen Stelle, endet nach zwei Sekunden oder vor dem nächsten
- Anfang und Ende per Knopf auf den Abspielkopf setzen, Zeiten als `1:05.250` oder `65.25` eintippen
- der laufende Eintrag ist markiert, ▶ spielt ab seinem Anfang
- **Alle verschieben** um einige Sekunden – etwa wenn eine Datei nicht zum Schnitt passt
- **Datei laden** – WebVTT oder SubRip (SRT), auch in UTF-16 oder Windows-1252

Gespeichert wird als WebVTT im Medienpool (`video-de.vtt`, `video-en-cc.vtt`, `video-de-chapters.vtt`), verknüpft mit
dem Video. Beim Speichern und Laden wird gesäubert: nur erlaubte WebVTT-Tags (`<b>`, `<i>`, `<u>`, `<v Sprecher>`,
`<lang>`, `<c>`, `<ruby>`), keine STYLE-/REGION-Blöcke, kein HTML. Für die Website liefert der Video-Editor die Spuren als
`text/vtt` aus – viele Webserver kennen die Endung nicht und schicken `text/plain`, das Browser ablehnen.

## Aufträge

Optimieren und Schneiden laufen als Aufträge: Der Video-Editor startet `php bin/console video:work` im Hintergrund, die
Seite zeigt den Fortschritt. Es läuft immer nur ein Auftrag zur Zeit (Sperrdatei), damit der Server nicht überlastet
wird. Hängen gebliebene Aufträge (etwa nach einem Absturz) werden freigegeben, erledigte nach 30 Tagen gelöscht.

```bash
php bin/console video:work              # wartende Aufträge abarbeiten (höchstens 55 Minuten)
php bin/console video:work --seconds=60
```

Der Cronjob `video_editor_work` (jede Minute) holt nach, was liegen geblieben ist – nützlich, wenn `exec` gesperrt ist.
Cronjobs von REDAXO 6 laufen nur, wenn der System-Cron sie jede Minute anstößt:

```bash
# crontab -e (Pfad zu PHP und zum Projekt anpassen)
* * * * * /usr/bin/php /pfad/zum/projekt/bin/console cronjob:run > /dev/null 2>&1
```

`php bin/console cronjob:run video_editor_work` führt ihn sofort aus, unabhängig vom Zeitplan.

Offene Aufträge zeigt auch die Medienliste: oben ein Hinweis („ein Auftrag läuft (71 %), 2 warten“), am Video sein
Stand – beides aktualisiert sich, bis alles erledigt ist.

![Medienliste mit dem Hinweis auf einen laufenden Auftrag](https://raw.githubusercontent.com/KLXM/video_editor/assets/ve-queue.png)

Auch ohne Backend, etwa beim Einrichten einer Website oder für viele Videos auf einmal:

```bash
php bin/console video:optimize film.mp4 web480,web720,web1080,webm   # Aufträge anlegen (--run: gleich hier abarbeiten)
php bin/console video:poster film.mp4 4.6                            # Standbild bei 4,6 s als Poster
php bin/console video:subtitles film.mp4 film-en.srt --lang=en       # Untertitel übernehmen (--role, --label)
```

## Rechte

| Wer | Darf |
| --- | --- |
| jeder mit Zugriff auf die Medienkategorie | Vorschau, Analyse, Aufträge und Fassungen ansehen |
| `video_editor[]` | optimieren (als neue Fassung), schneiden, Poster wählen, Untertitel bearbeiten, Aufträge abbrechen und neu starten |
| zusätzlich `video_editor[replace]` (Optionen) | das Original durch das Ergebnis ersetzen |
| Admins | alles |

Das Medienrecht für die Kategorie gilt immer: Auch mit `video_editor[]` bleibt ein Video aus einer fremden Kategorie
gesperrt. Geprüft wird auf dem Server, die Oberfläche blendet nur aus, was nicht erlaubt ist.

## Für Entwickler

Fertiges `<video>` mit Poster, Web-Fassungen und Untertiteln:

```php
use Klxm\VideoEditor\VideoEditor;

echo VideoEditor::html('film.mov', ['label' => 'Unser Film', 'captions' => true]);  // Untertitel in der Sprache der Seite an
echo VideoEditor::html('loop.mp4', ['background' => true]);                          // stumm, Schleife, ohne Bedienung
```

Optionen: `background`, `captions` (`true` oder Sprachkürzel), `poster` (anderer Dateiname oder `false`), `preload`
(`metadata`, `none`, `auto`), `label`, `class`.

Die Bausteine einzeln:

```php
$poster = VideoEditor::poster('film.mov');          // Media|null – zuletzt gewähltes Poster
foreach (VideoEditor::sources('film.mov') as $s) {  // in Prüf-Reihenfolge, mit Media-Query für kleine Fassungen
    echo '<source src="' . $s['url'] . '" type="' . $s['type'] . '"' . ($s['media'] ? ' media="' . $s['media'] . '"' : '') . '>';
}
VideoEditor::sources('film.mov', small: true);      // ohne 1080p und WebM, z. B. für Hintergrundvideos
VideoEditor::tracks('film.mov');                    // Untertitel/Kapitel: file, url (text/vtt), lang, kind, label
VideoEditor::trackUrl('film.de.srt');               // beliebige .vtt/.srt aus dem Medienpool als gesäubertes WebVTT
VideoEditor::transcript('film.de.vtt');             // Text zum Video: Absätze nach Pausen ab 2 s
VideoEditor::frameUrl('film.mov');                  // Standbild per ffmpeg (Media-Manager-Typ video_editor_poster)
VideoEditor::editUrl('film.mov');                   // Bearbeiten im Medienpool – null ohne Recht
```

Die Reihenfolge von `sources()`: 480p mit `(max-width: 640px)`, 720p mit `(max-width: 1280px)`, dann WebM, dann die
größte MP4-Fassung – ohne MP4-Fassung das Original. Der Browser nimmt die erste passende Quelle, das Telefon lädt
also die kleine Datei.

Wer den Video-Editor nur nutzen will, wenn er installiert ist, prüft vorher
`class_exists(\Klxm\VideoEditor\VideoEditor::class)`.

**Untertitel auf dem iPhone:** iOS 18 lässt ein `<video>` mit mehreren `<track>`-Elementen beim Abspielen scheitern
([video.js #9648](https://github.com/videojs/video.js/issues/9648)). `html()` markiert Videos mit Spuren deshalb mit
`data-video-editor-tracks`; auf der Website bindet das AddOn dann `assets/tracks.js` ein, das die Spuren per
`addTextTrack()` übernimmt (die Spur mit `default` wird angezeigt). Eigene Ausgaben mit `tracks()` setzen dasselbe
Attribut am `<video>` (`VideoEditor::TRACKS_ATTR`). Videos im Player von NativeCSS (≥ 1.5.2) übernimmt der Player selbst.

### fluid

[fluid](https://github.com/KLXM/fluid) braucht den Video-Editor nicht, nutzt ihn aber, wenn er da ist. Der Block
„Video“ bekommt dann:

- die Web-Fassungen, im Hintergrundvideo die kleinere;
- als Vorschaubild ohne eigenes Bild das hier gewählte Poster, sonst ein Standbild;
- Untertitel und Kapitel auch als SRT, gesäubert, und die hier verknüpften Spuren, wenn im Block keine gewählt sind;
- den Text zum Video aus den Untertiteln;
- im Medienfeld den Knopf „Video bearbeiten“.

Ohne Video-Editor zeigt fluid die Originaldatei, nur ein gewähltes Vorschaubild und WebVTT-Dateien, so wie sie sind.

## Technik

- ffmpeg ausschließlich mit Argumentlisten über `proc_open` – ohne Shell, alle Eingaben geprüft
- Fortschritt über `-progress`, Abbrechen beendet ffmpeg (erst SIGTERM, dann SIGKILL)
- der Editor holt das Video über einen eigenen Endpunkt mit Range-Anfragen, damit der Browser auch dann springen kann,
  wenn der Webserver `/media` ohne Range ausliefert
- Dialoge und Farben des Cores, hell und dunkel; keine Inline-Styles und -Handler (Content-Security-Policy des Backends)

## Tests

Die Unit-Tests prüfen das Einlesen, Säubern und Umrechnen von Untertiteln. Die Integrationstests prüfen die Rechte
(ansehen, bearbeiten, ersetzen, fremde Kategorie). Sie brauchen eine
REDAXO-Installation mit Datenbank und ffmpeg, legen eigene Testdaten an (alles mit „ve-test“ im Namen, kurze Videos
erzeugt ffmpeg) und räumen danach auf:

```bash
REDAXO_BOOTSTRAP=/pfad/zu/redaxo/.tools/bootstrap.php vendor/bin/phpunit -c /pfad/zu/video_editor/phpunit.dist.xml
```

## Autor

**Thomas Skerbis** ([skerbis](https://github.com/skerbis)) für [KLXM Crossmedia](https://klxm.de)

Beispielvideo in den Screenshots: [Kätzchen](https://pixabay.com/videos/kitten-game-pets-4216/) von Pixabay.

## Lizenz

MIT, siehe [LICENSE](LICENSE).
