# AGENTS.md – Regeln für Beiträge (Menschen und KI)

**klxm/video_editor** bearbeitet Videos im Medienpool von REDAXO 6: Analyse, Web-Fassungen, Schneiden, Poster,
Untertitel und Kapitel – mit ffmpeg, als Aufträge im Hintergrund. Composer: `klxm/video_editor`, verlangt nur
`redaxo/core` ^6; auf dem Server ffmpeg/ffprobe ab 4.4. Unabhängig von fluid: die Anbindung an fluid liegt in
fluid_plus – hier kein Code für fluid. Andere AddOns (tiptap, fluid_plus) prüfen mit `class_exists(VideoEditor::class)`.

## Aufbau

- `src/` (Namespace `Klxm\VideoEditor\`): `VideoEditorAddon` (Boot, Extension Points im Medienpool),
  `VideoEditor` (öffentliche API: `html()`, `poster()`, `sources()`, `tracks()`, `trackUrl()`, `transcript()`,
  `frameUrl()`, `versioned()`), `Ffmpeg` (Aufrufe nur über `proc_open` mit Argumentlisten), `Jobs`/`Worker`
  (Auftragswarteschlange mit Sperrdatei), `Analysis`, `Cut`, `Poster`, `Preset`, `Subtitles`, `Tracks`, `Links`.
- Attribute des Cores: `#[AsApiFunction]` (`video_editor`, `video_editor_stream`, `video_editor_track`),
  `#[AsMediaType('video_editor_poster')]`, `#[AsCronjob('video_editor_work')]`, `#[AsCommand]` in `src/Console/`
  (`video:work`, `video:optimize`, `video:poster`, `video:subtitles`).
- `assets/video-editor.js`, `assets/video-editor.css` (direkt gepflegt, kein Build-Schritt), `lang/`;
  Screenshots des README liegen im Zweig `assets`.
- `tests/`: Unit-Tests (Untertitel, Presets), `tests/Integration/` (Rechte, braucht REDAXO + ffmpeg).

## Regeln

- Anmeldung nur über Attribut-Klassen des Cores; eigene Attribute tragen den AddOn-Namen.
- Texte nur über `lang/de_de.lang` und `lang/en_gb.lang` (beide pflegen). Oberfläche und Auftragsmeldungen in der
  Sprache der Redaktion, Besuchertexte (Player, Untertitel) in der Sprache der Seite, **Konsole englisch**.
- Code-Kommentare sind hier bisher deutsch; Commit-Texte englisch; `CHANGELOG.md` und `README.de.md` deutsch,
  `README.md` englisch (beide README gleich halten).
- ffmpeg nie über eine Shell aufrufen, alle Eingaben prüfen; lange Arbeit nur als Auftrag (`Jobs`), nie im Request.
- Backend nur mit Komponenten und Styles des Cores; Medien bleiben im Medienpool (Ausnahme von „Redaktion auf der
  Website“).
- CSP: keine Inline-Skripte, keine `style`-Attribute, keine Inline-Handler.
- Testdateien des Cores (`tests/`, `.tools/fixtures`) nie ändern.
- Paketnamen nie umbenennen, veröffentlichte Tags nie verschieben; neue Version `1.0.0-beta.N`, Release auf
  GitHub mit Text aus `CHANGELOG.md`.
- README: Hinweis „Kompatibel mit fluid“ und Screenshots; GitHub-Beschreibung beginnt mit „REDAXO 6 AddOn :: “.
- Keine Geheimnisse, Kundendaten oder Kundenvideos in Repo, Tests und Commits; Testdaten erzeugt ffmpeg („ve-test“).

## Prüfen vor dem Commit

- `php -l` auf geänderte PHP-Dateien.
- Tests: `REDAXO_BOOTSTRAP=/pfad/.tools/bootstrap.php vendor/bin/phpunit -c phpunit.dist.xml` (ohne Bootstrap laufen
  nur die Unit-Tests; Integrationstests legen „ve-test“-Daten an und räumen auf).
- Aufträge testen: `php bin/console video:optimize film.mp4 web480`, dann `php bin/console video:work --seconds=60`.
- Eintrag in `CHANGELOG.md`, beide README nachziehen.
