@AGENTS.md

# klxm/video_editor – Orientierung für Claude Code

- Einstieg: `src/VideoEditorAddon.php` (Boot, Medienpool), `src/VideoEditor.php` (API für Templates und andere
  AddOns), `src/Api.php` (Aktionen der Oberfläche), `src/Worker.php` und `src/Jobs.php` (Aufträge).
- Doku: `README.de.md` – Abschnitte „Aufträge“, „Rechte“, „Für Entwickler“, „Technik“, „Tests“; `README.md` ist die
  englische Fassung.
- Lokale Testinstallation: ein REDAXO 6 mit Datenbank, ffmpeg/ffprobe im `PATH` (oder `FFMPEG_BIN`), AddOn per
  Composer-Pfad-Repository; Aufträge laufen über `bin/console video:work` oder den Cronjob `video_editor_work`.
- Nach neuen Attribut-Klassen (`#[AsCommand]`, `#[AsApiFunction]` …) `bin/console cache:clear`.
