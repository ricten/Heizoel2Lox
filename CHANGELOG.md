# Changelog

Alle Änderungen an diesem Plugin. Schema: MAJOR.MINOR.PATCH.

## [0.1.3] - 2026-12-08

### Behoben
- „Jetzt abrufen“ (Reiter Preise und Test): Die Seite bat darum, sie neu zu laden, aber Neuladen schickte das Formular noch einmal ab, und im Reiter Test gab es keine Preise zu sehen. Jetzt wartet die Seite, bis der Dienst die ganze Abrufrunde beendet hat (höchstens 30 s, die Anfragen laufen nacheinander mit Pause), und zeigt danach den Reiter Preise. Sind die Einstellungen unvollständig, meldet sie das sofort.
- Nach „Speichern“, „Jetzt abrufen“ und „Dienst neu starten“ leitet die Seite weiter (Post/Redirect/Get): Neuladen zeigt den aktuellen Stand, statt das Formular erneut zu senden.

### Geändert
- `status.json` des Dienstes enthält zusätzlich `offen` (ausstehende Anfragen) und `runde_beginn` (Beginn der letzten Abrufrunde), damit die Weboberfläche auf das Ende der Runde warten kann. Die MQTT-Topics bleiben gleich.

## [0.1.2] - 2026-12-08

### Behoben
- Die Selbstprüfung in der Weboberfläche (Reiter „Test“) meldete PHP 7.4 noch als Fehler, weil sie PHP 8.2 verlangte. Sie verlangt jetzt wie die Installation mindestens PHP 7.4. Der Dienst selbst war nicht betroffen.

## [0.1.1] - 2026-11-12

### Geändert
- **Läuft jetzt auch mit PHP 7.4** (Debian 11 und 12) sowie weiterhin mit PHP 8.2, 8.3 und 8.4: PHP-8-Syntax (Konstruktor-Promotion, `readonly`, `match`, Union-Typen, `mixed`, `catch` ohne Variable) wurde umgebaut, die Funktionen `str_contains`, `str_starts_with`, `str_ends_with` und `array_is_list` haben einen Rückfall. Das Verhalten ist unverändert, die Topics bleiben gleich.
- Installation und Update verlangen jetzt mindestens PHP 7.4 (bisher 8.2). Ältere PHP-Versionen brechen weiterhin mit einer klaren Meldung ab.
- Getestet mit PHP 7.4, 8.2, 8.3 und 8.4.

## [0.1.0] - 2026-11-11

Erste Fassung (Beta). Ersetzt den ioBroker-Adapter `heizoel`. Getestet gegen Fake-Portale mit anonymisierten echten Antworten; die Schnittstellen der Portale sind inoffiziell.

### Neu
- Preisabfrage bei **EsyOil** (Vergleichsportal) und **Heizöl24** (Deutschland und Österreich) in einstellbarem Takt (30 bis 1440 Minuten, Standard 60), für bis zu sechs Mengen und eine Postleitzahl. Jede Anfrage einzeln mit Pause dazwischen, ehrlicher User-Agent.
- Je Quelle und Menge: bester Preis je 100 Liter und Gesamtpreis (brutto), Händler, Lieferfrist, Bewertung, Zahl der Angebote, Durchschnitts- und Höchstpreis, `ok`, Abrufzeit; dazu `bester/<menge>` über alle aktiven Quellen mit Angabe der Quelle.
- Auswahlfelder von EsyOil (Sorte, Zahlungsart, Liefertermin, Schlauchlänge, Tankwagen) und Entladestellen.
- Befehle aus Loxone (ab Werk gesperrt, mit Quittung): `menge` (zusätzlich den Preis für eine beliebige Menge abfragen, bleibt über Neustarts erhalten) und `abruf` (sofort alle Preise abrufen).
- Fehlerfälle: Quelle nicht erreichbar, keine Angebote (HTTP 422), zu viele Anfragen (429), Serverfehler, geänderte Schnittstelle (unbekanntes Format) ergeben `status/ok` = 0 und `…/ok` = 0 der betroffenen Quelle; die letzten Preise bleiben stehen, die Anfrage wird mit wachsendem Abstand wiederholt, das Lebenszeichen läuft weiter.
- Weboberfläche im LoxBerry Design System: Einstellungen, MQTT, Einbindung in Loxone, Preise (Angebotsliste), Test (Selbstprüfung mit echter Abfrage je Quelle), Logdateien. Healthcheck, Autostart, Watchdog, automatische Updates.
- Läuft ab PHP 8.2; Installation und Update prüfen PHP (mit curl und openssl) und brechen sonst mit einer klaren Meldung ab.
