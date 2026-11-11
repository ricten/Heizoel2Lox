# Heizoel2Lox – Spezifikation

Stand: 0.1.0 (Beta), 2026-11-11. Ersetzt den ioBroker-Adapter `heizoel` (TA2k). Dieses Dokument hält fest, was das Plugin tut und was die Portale liefern.

## Quellen

| Quelle | Anfrage | Antwort |
|---|---|---|
| EsyOil | POST `https://backbone.esyoil.com/heating-oil-calculator/v1/calculate`, JSON: `zipcode`, `amount`, `unloading_points`, `payment_type`, `prod`, `hose`, `short_vehicle`, `deliveryTimes` | HTTP 201, `data[]` mit `pricing._100L.brutto`, `pricing.total.brutto`, `delivery.durationDays`, `dealer.name`, `dealer.rating.averageRating` (0–5) |
| Heizöl24 Deutschland | POST `https://www.heizoel24.de/api/kalkulation/berechnen`, JSON: `ZipCode`, `Amount`, `Stations`, `Parameters` (Auswahlfelder der Seite), `CountryId` 1, `Product.Id` 1 | HTTP 200, `Items[]` mit `UnitPrice` (€/100 l brutto), `TotalPrice`, `DeliveryPeriodDays`, `Name`, `Rating` (0–100) |
| Heizöl24 Österreich | wie oben auf `www.heizoel24.at`, `CountryId` 2, `Product.Id` 6 | wie oben |

- Beide Rechner antworten ohne Anmeldung und ohne Browserkennung (geprüft mit eigenem User-Agent). Der ioBroker-Adapter gibt sich als Browser aus; das Plugin tut das nicht.
- Fehler: HTTP 422 (EsyOil: keine Angebote für diese Angaben, z. B. unter etwa 500 Litern), 429, 5xx, Antwort ohne `data`/`Items`, kein JSON.
- EsyOil liefert bis zu 20 Angebote, Heizöl24 etwa 19; sortiert wird nach Preis, bei gleichem Preis nach Lieferfrist.

## Werte

Je aktive Quelle und Menge (`<menge>` = Liter plus „l“, z. B. `3000l`; `dynamisch` für die per Befehl gesetzte Menge): `preis_100l`, `preis_gesamt`, `anbieter`, `lieferfrist_tage`, `bewertung_prozent` (EsyOil umgerechnet auf 0–100), `angebote`, `preis_mittel_100l`, `preis_max_100l`, `ok`, `abruf_ts`. Dazu `heizoel/bester/<menge>/{preis_100l,preis_gesamt,anbieter,quelle,lieferfrist_tage}` über alle Quellen mit Ergebnis und `heizoel/dynamisch/menge_l`.

## Verhalten

- Eine Runde (alle aktiven Quellen × Mengen) alle `intervall` Minuten (30–1440, Standard 60), eine Anfrage nach der anderen mit 2 s Pause.
- Fehler einer Anfrage: letzte Werte bleiben stehen, `…/ok` = 0, `status/ok` = 0; Wiederholung nach 5, 10, 20 … Minuten (höchstens im Abstand des Intervalls, bei 429 viermal so lang). Das Lebenszeichen läuft weiter.
- Änderung von Postleitzahl, Mengen, Quellen, Entladestellen oder EsyOil-Auswahl: sofort neue Runde, alte Ergebnisse verworfen.
- Ohne gültige Einstellungen (Postleitzahl, Quelle, Menge): keine Anfragen, `status/ok` = 0 mit Grund in der Oberfläche und im Healthcheck.
- Befehle (Freigabe in den Einstellungen): `menge` (500–30000 l, zusätzliche Menge `dynamisch`, gespeichert in `data/dynamisch.json`) und `abruf`.
