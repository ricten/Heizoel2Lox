# Heizoel2Lox – LoxBerry-Plugin
<img src="docs/logo/heizoel2lox.png" alt="Heizoel2Lox Logo" width="128">

**Version 0.1.0** · Benötigt LoxBerry 4 (PHP ≥ 8.2) · [Changelog](CHANGELOG.md)

Dokumentation: [docs/wiki/Home.md](docs/wiki/Home.md)

Fragt die aktuellen **Heizölpreise** bei **EsyOil** (Vergleichsportal) und **Heizöl24** (Deutschland und Österreich) ab und veröffentlicht je Quelle und Menge den besten Preis je 100 Liter, den Gesamtpreis, Händler, Lieferfrist und Bewertung per MQTT am LoxBerry-Broker (→ MQTT-Gateway → Loxone). Dazu `bester/<menge>` über alle Quellen. Befehle aus Loxone (ab Werk gesperrt, mit Quittung): Preis für eine beliebige Menge und sofortiger Abruf. Ersetzt den ioBroker-Adapter `heizoel`.

**Beta (0.1.0).** Die Abfragen sind mit den echten Portalen ausprobiert und die Auswertung gegen anonymisierte echte Antworten getestet. Beide Portale bieten **keine offizielle Schnittstelle**: das Plugin nutzt ihre öffentlichen Preisrechner. Sie können sich ändern oder Abfragen begrenzen; das Plugin meldet das dann als Fehler (`status/ok` = 0) und behält die letzten Preise. Das Plugin ist nicht von EsyOil oder Heizöl24, die Preise sind Angebote der Portale (brutto, in Euro), bestellt wird dort.

## Installation
1. `bash build.sh` → `heizoel2lox-<version>.zip` (oder ZIP von den Releases)
2. In LoxBerry → Plugin-Verwaltung → ZIP installieren.
3. Plugin öffnen, Reiter „Einstellungen“: Postleitzahl, Menge(n) und Quelle(n) eintragen, speichern.
4. Im MQTT Gateway das Abo `heizoel/#` eintragen (Gateway V1 über die Abo-Datei des Plugins, **Gateway V2 von Hand**; der Reiter „MQTT“ zeigt es).
5. Reiter „Test“ → „Selbstprüfung“ (fragt jede Quelle einmal ab). Die Preise erscheinen im Reiter „Preise“ und unter `heizoel/<quelle>/<menge>/*`.

**Immer das neueste Release:** `https://github.com/ricten/Heizoel2Lox/releases/latest/download/heizoel2lox.zip` (ZIP ohne Version im Namen). **Automatische Updates:** Neue Installationen stehen in der Plugin-Verwaltung auf „Releases“, LoxBerry prüft täglich auf neuere Versionen.

## Topics (Auszug)
`heizoel/esyoil/3000l/preis_100l`, `preis_gesamt`, `anbieter`, `lieferfrist_tage`, `bewertung_prozent`, `angebote`, `ok`, `heizoel/bester/3000l/preis_100l`, `quelle`, `heizoel/status/ok|zaehler|ts`.
Befehle: `heizoel/befehl/menge`, `heizoel/befehl/abruf`, Quittung unter `…/quittung`.
Vollständige Liste: [docs/wiki/MQTT-Topics.md](docs/wiki/MQTT-Topics.md).

## MQTT-Broker
Standard ist der Broker des LoxBerry (Zugangsdaten verwaltet LoxBerry). Alternativ lässt sich im Reiter „MQTT“ ein eigener Broker eintragen.

## Entwicklung
- Tests: `php tests/run.php` (unter Windows ohne `php.ini`: `php -d extension_dir=<php>/ext -d extension=curl -d extension=openssl -d extension=mbstring tests/run.php`), PHP-Prüfung der Installation: `bash tests/test_phpcheck.sh`
- Details und Regeln: [CLAUDE.md](CLAUDE.md), [docs/wiki/Entwicklung.md](docs/wiki/Entwicklung.md)

## Lizenz
MIT, siehe [LICENSE](LICENSE). EsyOil und Heizöl24 sind Marken ihrer Inhaber; dieses Plugin ist inoffiziell.
