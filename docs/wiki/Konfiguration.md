# Konfiguration

Reiter der Plugin-Oberfläche: **Einstellungen · MQTT · Einbindung in Loxone · Preise · Test · Logdateien**. Änderungen wirken ohne Neustart; jeder Reiter speichert nur seine eigenen Einstellungen. Nach einer Änderung von Postleitzahl, Mengen, Quellen, Entladestellen oder EsyOil-Auswahl fragt der Dienst sofort neu ab.

## Einstellungen

| Einstellung | Standard | Beschreibung |
|---|---|---|
| Postleitzahl | leer | 4 (Österreich) oder 5 Ziffern der Lieferadresse; ohne Postleitzahl fragt das Plugin nichts ab |
| Menge in Litern | 3000 | 500 bis 30000, mehrere mit Komma, höchstens sechs (jede Menge ist eine Anfrage je Quelle). Darunter liefert EsyOil keine Angebote |
| Entladestellen | 1 | Zahl der Tanks, die an einer Adresse befüllt werden (1–9) |
| Abfragen alle … Minuten | 60 | 30–1440. Die Preise ändern sich nur wenige Male am Tag; seltener ist besser für die Portale |
| Quellen | EsyOil | EsyOil, Heizöl24 Deutschland, Heizöl24 Österreich einzeln schaltbar |
| Angaben für EsyOil | normal, EC-Karte, ohne Wunsch, 40 m, mit Anhänger | Sorte, Zahlungsart, Liefertermin, Schlauchlänge, Tankwagen; gelten nur für EsyOil. Heizöl24 nutzt nur Postleitzahl, Menge und Entladestellen (Standardlieferung, Standard-Heizöl) |
| Befehle freigeben | aus | Erlaubt die Befehle `menge` und `abruf` aus Loxone |

Die Angaben bestimmen den Preis: Er gilt für genau diese Postleitzahl, Menge und Auswahl, brutto in Euro.

## MQTT-Broker (Reiter MQTT)

Oben zeigt ein farbiges Feld das **Gateway-Abo** (grün ab einem passenden Abo, rot nur ohne Abo).

| Einstellung | Standard | Beschreibung |
|---|---|---|
| Eigenen MQTT-Broker verwenden | aus | Aus: Broker des LoxBerry (Zugangsdaten verwaltet LoxBerry) |
| Host/IP, Port | - / 1883 | Eigener Broker (ohne TLS) |
| Benutzer, Passwort | leer | Optional; das Passwort wird nie angezeigt oder geloggt |

Mit eigenem Broker erreichen die Werte den Miniserver nur, wenn das MQTT-Gateway diesen Broker abonniert.

## Preise, Test und Logdateien

| Seite | Wirkung |
|---|---|
| Preise | Die zehn günstigsten Angebote je Quelle und Menge (Händler, € je 100 l, Gesamtpreis, Lieferfrist, Bewertung) vom laufenden Dienst; „Jetzt abrufen“ stößt einen Abruf an, wartet bis zum Ende der Runde (höchstens 30 s) und zeigt dann die neuen Preise |
| Test → Selbstprüfung | Einstellungen, PHP (Version, curl, openssl), je aktiver Quelle eine echte Abfrage (erste Menge, höchstens alle 30 Sekunden), Broker, Gateway-Abo, Dienst |
| Test → Jetzt abrufen (Dienst) | Wie „Jetzt abrufen“ unter Preise, danach zeigt die Seite den Reiter Preise |
| Test → Dienst neu starten | Beendet und startet den Dienst |
| Logdateien | Die letzten Zeilen der Logdatei |

Der Loglevel wird in der LoxBerry-Plugin-Verwaltung eingestellt (Debug zeigt auch jede einzelne Anfrage).
