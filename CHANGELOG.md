# Changelog

## 1.6.0

- **Fehler beim ersten Veröffentlichen behoben** („There is no active transaction“ in `rex_sql::transactional()`): Das Plugin `structure/history` gleicht beim ersten Schnappschuss seine Tabelle per `ALTER TABLE` an, und das beendet in MySQL/MariaDB die laufende Transaktion. Die Tabelle wird jetzt vorher geprüft. Endet eine Transaktion trotzdem vorzeitig (DDL aus einem anderen AddOn), wird nicht mehr blind committet oder zurückgerollt, sondern eine Warnung ins Systemlog geschrieben. Bisher waren die Blöcke in diesem Fall meist schon veröffentlicht, aber der Artikel-Cache wurde nicht geleert.
- **Farben aus dem Core**: Leiste, Struktur, Dialog und Ansichtsfenster nutzen die CSS-Variablen des REDAXO-Cores (`--rex-color-*`, REDAXO 6) mit Rückfallwerten für REDAXO 5 – siehe „Styleguide“ in der README. Eigene Dunkel-Regeln entfallen weitgehend.
- **Signalleiste**: Eine offene Arbeitsversion ist in Bernstein (`--rex-color-warning`) gekennzeichnet – Streifen links an der Leiste, zarte Fläche, Etikett „Arbeitsversion“ und eine dünne Linie über dem ganzen Inhaltsbereich. „Veröffentlichen“ in der Akzentfarbe des Cores, „Live“ in der Erfolgsfarbe.
- Screenshots aktualisiert (hell und dunkel, Ansichtsfenster), jetzt unter `docs/assets/`.

## 1.5.0

- **Ansicht im Stil von Linkmap und MediaPlace**: dunkle Kopfzeile mit Umschalter Arbeitsversion / Live / Nebeneinander,
  Desktop/Handy, „Scrollen koppeln“, Vollbild und Schließen; je Seite eine Leiste mit Live- bzw. Arbeitsversion-Kennzeichen
- **Entscheiden im Ansichtsfenster**: unten die passenden Knöpfe – beim Öffnen „weiterbearbeiten“ / „frisch aus Live“
  (mit Hinweis, wenn Live neuer ist), beim Bearbeiten „Verwerfen“ / „Veröffentlichen“
- Hell und dunkel (Backend-Dunkelmodus und Systemeinstellung), Kontraste mindestens 4,5 : 1
- Das Fenster liegt auch über dem Dialog „womit beginnen?“ (modaler Dialog)
- Dunkelmodus: Überschrift im Dialog „womit beginnen?“ war kaum lesbar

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
