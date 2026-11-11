# Heizoel2Lox

![Logo](../logo/heizoel2lox.png)

**Heizoel2Lox** ist ein LoxBerry-Plugin, das die aktuellen **Heizölpreise** bei **EsyOil** und **Heizöl24** abfragt und die Werte an den MQTT-Broker des LoxBerry veröffentlicht. Über das LoxBerry-MQTT-Gateway gelangen sie als virtuelle Eingänge in den Loxone Miniserver, etwa für eine Anzeige „Heizöl jetzt günstig?“ oder eine Erinnerung zum Nachbestellen. Es ersetzt den ioBroker-Adapter `heizoel`.

> **Stand: Beta (0.1.0).** Die Abfragen sind mit den echten Portalen ausprobiert. Beide Portale haben **keine offizielle Schnittstelle**: das Plugin nutzt ihre öffentlichen Preisrechner. Sie können sich ändern oder Abfragen begrenzen; das Plugin meldet das als Fehler und behält die letzten Preise. Rückmeldungen sind willkommen.

## Was kann das Plugin?

- Fragt **EsyOil** (viele Händler), **Heizöl24 Deutschland** und **Heizöl24 Österreich** ab, einzeln aktivierbar
- Eine **Postleitzahl**, bis zu **sechs Mengen** (z. B. 1000 und 3000 Liter), Entladestellen und die Auswahlfelder von EsyOil (Sorte, Zahlungsart, Liefertermin, Schlauchlänge, Tankwagen)
- Je Quelle und Menge: **bester Preis je 100 Liter**, **Gesamtpreis**, Händler, Lieferfrist, Bewertung, Zahl der Angebote, Durchschnitts- und Höchstpreis (brutto, in Euro)
- **`bester/<menge>`** über alle aktiven Quellen, mit Angabe der Quelle
- **Befehle aus Loxone** (ab Werk gesperrt, mit Quittung): Preis für eine **beliebige Menge** (z. B. den Tankinhalt, der in Loxone fehlt) und **sofortiger Abruf**
- Abfrage alle 30 bis 1440 Minuten (Standard 60), eine Anfrage nach der anderen, bei Fehlern wachsender Abstand
- Veröffentlicht nur **Änderungen** (alle 5 Minuten alle Werte); fällt eine Quelle aus, bleiben die letzten Preise stehen
- MQTT-Broker des LoxBerry oder **eigener Broker**
- Lebenszeichen `heizoel/status/ok|zaehler|ts` für die Ausfallerkennung in Loxone, Healthcheck
- Weboberfläche mit Einstellungen, Preisliste, MQTT-Reiter (Gateway-Abo), Topic- und Befehlstabelle, Selbstprüfung und Log

## Seiten

1. [Installation](Installation.md)
2. [Konfiguration](Konfiguration.md)
3. [MQTT-Topics](MQTT-Topics.md)
4. [Loxone-Anbindung](Loxone-Anbindung.md)
5. [Fehlersuche](Fehlersuche.md)
6. [Entwicklung](Entwicklung.md)

## Voraussetzungen

- LoxBerry ≥ 4.0 mit aktivem MQTT-Broker (Mosquitto) und MQTT-Gateway (oder eigener Broker) und Internetzugang
- PHP ≥ 8.2 mit den Erweiterungen curl und openssl (Kommandozeile und Web). Das hat LoxBerry 4.0 auf Debian 13 (Trixie); auf Debian 11 und 12 ist meist PHP 7.4 aktiv, dann zuerst die Debian-Version anheben ([Anleitung im LoxBerry-Wiki](https://wiki.loxberry.de/installation_von_loxberry/upgrade_distribution/start)). Die Installation prüft das und bricht sonst mit einem Hinweis ab

## Lizenz

MIT, siehe [LICENSE](../../LICENSE). EsyOil und Heizöl24 sind Marken ihrer Inhaber; dieses Plugin ist inoffiziell und nicht von den Portalen.
