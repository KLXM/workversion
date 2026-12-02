# Arbeitsversion

REDAXO-AddOn: Artikel werden grundsätzlich in einer Arbeitsversion bearbeitet. Die Live-Version ändert sich erst mit „Veröffentlichen“.
Baut auf dem Core-Plugin `structure/version` auf und ersetzt dessen Leiste.

![Artikel in der Arbeitsversion mit Leiste: zuletzt bearbeitet, Ansicht, Verwerfen, Veröffentlichen](docs/artikel.png)

## So arbeitet man damit

- **Bearbeiten** öffnet immer die Arbeitsversion. Gibt es noch keine, wird die Live-Version automatisch geholt.
- Liegt bereits eine Arbeitsversion vor, gibt es genau eine Frage: **weiterbearbeiten** oder **frisch aus Live beginnen**. Dabei steht, wer wann zuletzt daran gearbeitet hat.
- **Veröffentlichen** überträgt die Arbeitsversion nach Live, **Verwerfen** stellt den Live-Stand wieder her.
- Sobald es Änderungen gibt, erinnert beim Scrollen eine Leiste am unteren Rand ans Veröffentlichen. Sie erscheint nicht, solange ein Block bearbeitet wird.
- In der **Struktur** tragen Artikel und Kategorien mit offenen Arbeitsversionen eine Kennzeichnung, dazu kommt eine Liste „Offene Arbeitsversionen“. Jeder sieht nur die Artikel, die er bearbeiten darf.

### Womit beginnen?

**Ansicht** öffnet ein Fenster im Stil von Linkmap und MediaPlace (schließen mit X oder Esc) mit der Arbeitsversion, die Live-Seite oder beide **nebeneinander**, jeweils als **Desktop** oder **Handy**, beim Vergleich mit gekoppeltem Scrollen. Der Dialog bleibt offen, so lässt sich erst vergleichen und dann entscheiden. Die Arbeitsversion sehen nur Nutzer, die den Artikel bearbeiten dürfen, auch über die Vorschau-Adresse im Frontend. Unten im Fenster lässt sich gleich entscheiden: weiterbearbeiten oder frisch aus Live, beim Bearbeiten verwerfen oder veröffentlichen. Denselben Knopf gibt es in der Leiste über dem Artikel.

Wurde Live **nach** der Arbeitsversion geändert (etwa bei einer alten Arbeitsversion aus dem Core-Plugin), ist **Frisch aus Live beginnen** die empfohlene Wahl, und beim Weiterbearbeiten steht der Hinweis, dass die neueren Live-Änderungen beim Veröffentlichen verloren gingen.

![Rückfrage beim Bearbeiten: Arbeitsversion weiterbearbeiten oder frisch aus Live beginnen](docs/dialog.png)

### Offene Arbeitsversionen in der Struktur

![Struktur mit gekennzeichneten Artikeln und der Liste offener Arbeitsversionen](docs/struktur.png)

### Erinnerung beim Scrollen

![Leiste am unteren Rand: noch nicht veröffentlicht](docs/erinnerung.png)

### Keine Freigabe

Eine Freigabe gibt es nicht: Wer den Artikel bearbeiten darf, darf auch veröffentlichen.

## Was im Hintergrund passiert

- Nur geöffnet heißt nicht geändert: Eine Arbeitsversion gilt erst als offen, wenn sich ihr Inhalt von Live unterscheidet. Unberührte Kopien werden bei Änderungen an Live nachgezogen und nach einem Tag entfernt.
- Beim Veröffentlichen behalten die Live-Blöcke ihre Ids, Anker und Verweise bleiben also gültig. Ist das Plugin `structure/history` aktiv, wird vorher ein Schnappschuss angelegt.
- Ersetzte und verworfene Arbeitsversionen bleiben 90 Tage gesichert und lassen sich von Administratoren zurückholen.
- Wird der letzte Block einer Arbeitsversion gelöscht, wird Live wieder geholt. Soll ein Artikel nichts mehr zeigen, Blöcke oder Artikel offline stellen.

## Einstellungen

Unter „Arbeitsversion“ (nur Administratoren) lassen sich **Kategorien ohne Arbeitsversion** auswählen. Dort wird direkt live gearbeitet. Sinnvoll ist das für Newsletter-Artikel, deren Versand die Live-Version verwendet, und für Module, die Block-Ids speichern.

## Installation

1. AddOn `structure` mit den Plugins `content` und `version` aktivieren.
2. „Arbeitsversion“ im Installer laden, installieren und aktivieren.
3. Bei Bedarf unter „Arbeitsversion“ Kategorien ausnehmen.

Beim Deinstallieren werden die Tabellen des AddOns samt Sicherungen gelöscht. Offene Arbeitsversionen vorher veröffentlichen oder verwerfen.

## Voraussetzungen

REDAXO ab 5.18, PHP ab 8.1, `structure/content` und `structure/version`. Optional: `structure/history`.

## Lizenz

[MIT](LICENSE.md), KLXM Crossmedia GmbH
