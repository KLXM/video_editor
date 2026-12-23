# Changelog

## 1.0.0-beta.10 – unveröffentlicht

- An den REDAXO-Core angepasst (#6906, typisierte Extension Points für Start, Ausgabe und Sitzung): die Ausgabe hängt an `ResponseOutputFilter`. **Verlangt** REDAXO-Core 6.x ab #6906.

## 1.0.0-beta.9 – 2026-12-22

- **Medienpool des neuen Cores** (REDAXO-Core #6891): Der Hinweis auf laufende Aufträge über der Medienliste kommt jetzt aus dem Skript und erscheint damit auch im Overlay, in dem der Core `MediaListToolbar` nicht mehr aufruft. Die Anzeige am Vorschaubild jedes Videos wird wieder laufend aktualisiert.

## 1.0.0-beta.8 – 2026-12-08

- Backend: Zwei Werte nutzten Variablen, die es im REDAXO-Core nicht gibt. Die Zeitleiste ist jetzt warm-dunkel passend zum Backend statt kühl blau, der Abstand unter der Vorschau fest.

## 1.0.0-beta.7 – 2026-11-30

- Poster als WebP statt AVIF: entstehen beim ersten Aufruf viel schneller.

## 1.0.0-beta.6 – 2026-11-29

- **Untertitel auf dem iPhone:** iOS 18 lässt Videos mit mehreren Untertitelspuren (`<track>`) beim Abspielen scheitern („Video konnte nicht geladen werden“). Videos aus `VideoEditor::html()` mit Spuren tragen jetzt `data-video-editor-tracks`; auf der Website lädt das AddOn dann `assets/tracks.js` (nur auf Seiten mit solchen Videos). Das Skript übernimmt die Spuren per `addTextTrack()` und WebVTT-Abruf; Untertitel-Menü des Browsers und iOS-Vollbild funktionieren, die Spur mit `default` wird angezeigt. Ohne JavaScript bleiben die `<track>`-Elemente.
- README (de/en): Abschnitt dazu unter „Für Entwickler“.

## 1.0.0-beta.5 – 2026-11-28

- **Versionswert in den Adressen:** `VideoEditor::sources()`, die Ausgabe `VideoEditor::html()` (Quellen und Vorschaubild) und die Bearbeitungsansicht hängen einen Wert aus dem Dateidatum an (`?v=…`, neu: `VideoEditor::versioned()`). Ein ersetztes Video – neu geschnitten oder neu kodiert – bekommt so eine neue Adresse; Browser, allen voran Safari auf iPhone und Mac, liefern sonst lange die alte Fassung aus dem Cache.

## 1.0.0-beta.4 – 2026-11-28

- **Autark:** Die Anbindung an fluid („Video bearbeiten“ in Medienfeldern) liegt jetzt in fluid_plus. video_editor enthält keinen Code mehr für fluid.

## 1.0.0-beta.3 – 2026-11-28

- **Anbindung an fluid als Dialog** (`FluidDialog` mit `#[AsFluidDialog]`, `assets/fluid-dialog.js`): „Video bearbeiten“ in Medienfeldern mit Video, nur mit Recht auf den Video-Editor; funktioniert jetzt auch auf der Website. Ohne fluid ändert sich nichts.

## 1.0.0-beta.2 – 2026-11-28

- **Für andere AddOns (z. B. fluid):** `VideoEditor::trackUrl()` liefert beliebige `.vtt`- und `.srt`-Dateien aus dem
  Medienpool als gesäubertes WebVTT, auch wenn sie nicht mit einem Video verknüpft sind (zwischengespeichert).
  `VideoEditor::transcript()` macht daraus den Text zum Video, `VideoEditor::frameUrl()` ein Standbild als Poster.
- Media-Manager-Typ `video_editor_poster`: typisches Standbild per ffmpeg (bei ~10 % der Laufzeit, Abblenden
  übersprungen), AVIF/WebP je nach Browser.
- `Subtitles::transcript()`; Konsole `video:poster` auf Englisch.

## 1.0.0-beta.1 – 2026-11-18

Neuentwicklung für REDAXO 6, mit Ideen aus dem AddOn ffmpeg für REDAXO 5.

- Panel in der Medien-Detailansicht: Vorschau, Analyse (Auflösung, Codecs, Datenrate, Faststart) und Bewertung der
  Web-Tauglichkeit mit Empfehlungen
- Optimieren mit Vorlagen: Web 1080p/720p/480p, Archiv, WebM (VP9), sofort abspielbar, Ton entfernen,
  Lautstärke angleichen; mehrere Vorlagen in einem Schritt (je ein Auftrag, nacheinander)
- `sources()` liefert alle Web-Fassungen mit Media-Query (480p bis 640 px, 720p bis 1280 px), `html()` gibt sie aus
- Medienliste zeigt offene Aufträge (Hinweis oben, Stand am Video, live)
- Konsole: `video:optimize`, `video:poster`, `video:subtitles`
- Schnitt-Editor: Zeitleiste mit Vorschaubildern, teilen, Abschnitte entfernen, Ränder ziehen, Ergebnis abspielen,
  Tastatur; schnell (ohne Neukodierung, ab Schlüsselbild – mit Anzeige) oder bildgenau
- Poster bildgenau wählen; ein neues Poster ersetzt die Datei des bisherigen
- Untertitel und Kapitel: Editor mit Live-Vorschau, Import VTT/SRT (gesäubert), alle verschieben; beim Schneiden
  mitgeschnitten; Auslieferung als text/vtt (`video_editor_track`), Vorschau im Panel
- `VideoEditor::html()` (fertiges `<video>`, auch als Hintergrundvideo) und `VideoEditor::tracks()`
- Video im Editor über eigenen Endpunkt mit Range-Anfragen (Springen auch ohne Range-Support des Webservers)
- Ergebnis als verknüpfte Fassung oder anstelle des Originals
- Aufträge im Hintergrund (`video:work`, Cronjob `video_editor_work`) mit Fortschritt, Abbrechen, erneut Versuchen
- Rechte: ansehen (Medienkategorie), `video_editor[]`, `video_editor[replace]`
- Schnittstelle `VideoEditor` (Poster, Web-Fassungen, Bearbeiten-Adresse) – genutzt von fluid, wenn vorhanden
- Pfade per Umgebungsvariable (`FFMPEG_BIN`, `FFPROBE_BIN`, `PHP_CLI`) oder Konfiguration
- Unit-Tests für Untertitel, Integrationstests für die Rechte
- `VideoEditor::apiUrl()`: Adresse der API mit CSRF-Token für Skripte anderer AddOns (z. B. Standbild als Poster im
  TipTap-Video-Dialog)
