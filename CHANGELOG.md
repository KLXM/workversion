# Changelog

## 1.4.0

- **Ansicht als Vollbild-Overlay** über dem Backend, schließen mit **X** oder Esc (auch wenn der Fokus in der Vorschau liegt).
  Strg-/Mittelklick öffnet wie bisher einen Tab, dort schließt das X den Tab.
- **Rechte auch in der Vorschau**: Die Arbeitsversion im Frontend (`?rex_version=1`) sieht nur, wer den Artikel bearbeiten darf
  (Kategorie und Sprache). REDAXO selbst prüft dort nur, ob man im Backend angemeldet ist.

## 1.3.0

- **Ansicht**: ein Knopf im Dialog, in der Leiste und in der Erinnerung am Seitenende öffnet (neuer Tab) die Arbeitsversion,
  die Live-Seite oder beide **nebeneinander**, umschaltbar Desktop/Handy, beim Vergleich mit gekoppeltem Scrollen.
  Ersetzt die einzelnen Links „Vorschau“, „Arbeitsversion ansehen“ und „Live-Seite ansehen“.
  Lädt beide Fassungen über den Host des Backends, damit `X-Frame-Options: SAMEORIGIN` den Rahmen erlaubt.

## 1.2.0

- Schutz vor veralteten Arbeitsversionen: Wurde Live nach der Arbeitsversion geändert (z. B. alte Arbeitsversion aus dem
  Core-Plugin „version“), ist **Frisch aus Live beginnen** die empfohlene Wahl und beim Weiterbearbeiten steht ein Hinweis,
  dass die neueren Live-Änderungen beim Veröffentlichen verloren gehen
- Im Dialog liegt der Fokus auf der empfohlenen Wahl

## 1.1.1

- Kennzeichnung in der Struktur dezenter: Punkt und kleine Schrift statt gefülltem Kasten

## 1.1.0

- Rückfrage mit Vorschau: **Arbeitsversion ansehen** und **Live-Seite ansehen** (neuer Tab, der Dialog bleibt offen)
- Zeitangaben in der ersten Stunde als Alter („gerade eben“, „vor 5 Min.“) – auf einen Blick, ob gerade erst jemand daran gearbeitet hat
- `WorkVersion::liveSliceId()`: Live-Id eines Blocks (für Anker, die nach dem Veröffentlichen gelten), null bei neuen Blöcken

## 1.0.0

- Artikel werden grundsätzlich in der Arbeitsversion bearbeitet, Live wird bei Bedarf automatisch geholt
- Rückfrage: vorhandene Arbeitsversion weiterbearbeiten oder frisch aus Live beginnen
- Anzeige, wer wann zuletzt gearbeitet hat (Artikel, Blöcke, Struktur)
- Kennzeichnung und Liste offener Arbeitsversionen in der Struktur, nach Rechten gefiltert
- Veröffentlichen mit gleichbleibenden Block-Ids, Verwerfen, Sicherungen für 90 Tage
- Erinnerung am unteren Rand bei unveröffentlichten Änderungen
- Nachfrage, wenn beim Veröffentlichen noch ein Block geöffnet ist
- Kategorien ohne Arbeitsversion
