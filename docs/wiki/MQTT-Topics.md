# MQTT-Topics

Schema `heizoel/<quelle>/<menge>/<wert>`. Zahlen mit Punkt ohne Einheit, Zustände 0/1, nicht retained. Preise sind **brutto in Euro**. Gesendet werden nur Änderungen und alle 5 Minuten alle Werte. Werte, die ein Angebot nicht liefert (z. B. Lieferfrist), werden nicht gesendet.

- `<quelle>`: `esyoil`, `heizoel24_de`, `heizoel24_at` (nur aktive)
- `<menge>`: die Literzahl mit „l“, z. B. `3000l`; `dynamisch` für die per Befehl gesetzte Menge

## Je Quelle und Menge: `heizoel/<quelle>/<menge>/…`

| Topic | Einheit | Bedeutung |
|---|---|---|
| `preis_100l` | €/100 l | Preis des günstigsten Angebots je 100 Liter |
| `preis_gesamt` | € | Gesamtpreis dieses Angebots für die Menge |
| `anbieter` | Text | Händler des günstigsten Angebots |
| `lieferfrist_tage` | Tage | Lieferfrist dieses Angebots |
| `bewertung_prozent` | % | Kundenbewertung des Händlers (0–100) |
| `angebote` | Anzahl | Zahl der Angebote |
| `preis_mittel_100l` | €/100 l | Durchschnittspreis aller Angebote |
| `preis_max_100l` | €/100 l | höchster Preis |
| `ok` | 0/1 | 1 = letzter Abruf dieser Quelle und Menge war erfolgreich (bei 0 bleiben die letzten Preise stehen) |
| `abruf_ts` | s | Unix-Zeitstempel des letzten erfolgreichen Abrufs |

## Bester über alle Quellen: `heizoel/bester/<menge>/…`

| Topic | Bedeutung |
|---|---|
| `preis_100l`, `preis_gesamt` | günstigster Preis je 100 l und sein Gesamtpreis |
| `anbieter` | Händler dieses Angebots |
| `quelle` | `esyoil`, `heizoel24_de` oder `heizoel24_at` |
| `lieferfrist_tage` | Lieferfrist |

## Weitere

| Topic | Bedeutung |
|---|---|
| `heizoel/dynamisch/menge_l` | die per Befehl `menge` gesetzte Menge in Litern |
| `heizoel/status/ok` | 1 = alle bisherigen Abrufe in Ordnung (eine ausgefallene Quelle oder unvollständige Einstellungen ergeben 0); der Broker setzt 0, wenn der Dienst abbricht |
| `heizoel/status/zaehler` | Lebenszeichen 0–999, zählt alle 10 s |
| `heizoel/status/ts` | Zeitstempel des letzten Lebenszeichens |
| `heizoel/befehl/<befehl>` | Eingang für Befehle (siehe [Loxone-Anbindung](Loxone-Anbindung.md)), Quittung unter `…/quittung` |
