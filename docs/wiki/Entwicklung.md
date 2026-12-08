# Entwicklung

## Aufbau

```
heizoel2lox/             das Plugin (landet im ZIP)
  plugin.cfg             Name, Version, Autoupdate, Loglevel
  bin/heizoeld.php       Dienst: fragt die Portale ab, veröffentlicht Änderungen, nimmt Befehle an
  bin/lib/               HeizoelHttp (curl), HeizoelQuellen (Anfragen und Auswertung von EsyOil und Heizöl24),
                         HeizoelSammler (Zeitplan, Ergebnisse, Topics, Befehle), HeizoelConfig;
                         Util, Logger, MqttClient, GatewayInfo kommen aus ../common/php
  bin/healthcheck        Healthcheck der LoxBerry-Seite
  webfrontend/htmlauth/  Weboberfläche (LoxBerry Design System)
  daemon, cron, *.sh     Autostart, Watchdog, Installation (mit PHP-Prüfung) und Update
tests/                   Testlauf, Fake-Portale, Fake-Broker, anonymisierte Antworten der Portale
tools/make_logo.py       erzeugt Logo und Icons
docs/                    Wiki-Seiten, Text fürs LoxBerry-Wiki
build.sh                 baut das ZIP
```

## Tests

```bash
php tests/run.php
bash tests/test_phpcheck.sh
```

Unter Windows ohne `php.ini`: `php -d extension_dir=<php>/ext -d extension=curl -d extension=openssl -d extension=mbstring tests/run.php`. Der Lauf dauert etwa eine Minute. Er prüft:

- Konfiguration, Auswertung der Portalantworten (anonymisierte echte Antworten, alle Fehlerfälle), Aufbau der Anfragen, HTTP-Client gegen den Fake-Server
- den Dienst gegen Fake-Portale und Fake-Broker: Werte, Preisänderung, Ausfall und Wiederkehr einer Quelle, Befehle mit Quittung, Neustart mit gemerkter Menge, unvollständige Einstellungen
- Healthcheck, alle Reiter der Weboberfläche mit Attrappen der LoxBerry-Bibliotheken, `build.sh` und ZIP

Nicht getestet werden können: die echten Portale im Testlauf (sie sind inoffiziell; die Fixtures stammen von einer echten Antwort), das echte Aussehen der Oberfläche und der Dienst auf dem LoxBerry. `tests/test_phpcheck.sh` prüft die PHP-Prüfung der Installation mit vorgetäuschten PHP-Versionen.

## Wie die Portale angesprochen werden

Siehe [SPEZIFIKATION.md](../../SPEZIFIKATION.md). Es gibt keine offizielle Dokumentation; die Anfragen entsprechen den Preisrechnern der Webseiten (und dem ioBroker-Adapter `heizoel`). Das Plugin gibt sich nicht als Browser aus.

## Regeln

Siehe [CLAUDE.md](../../CLAUDE.md) und die übergeordneten Konventionen: Topics `<plugin>/<gerät>/<wert>`, keine Leerzeichen, Zahlen mit Punkt, Zustände 0/1, `status/ok|zaehler|ts`, Befehle ab Werk gesperrt und mit Quittung, Läuft ab PHP 7.4.

## Release

1. Version in `heizoel2lox/plugin.cfg` und `heizoel2lox/bin/lib/AppVersion.php` anheben, `CHANGELOG.md` ergänzen, Tests mit PHP 7.4, 8.2, 8.3 und 8.4 laufen lassen.
2. Commit ohne `release.cfg`, Push, Tag `vX.Y.Z`, `gh release create` mit `heizoel2lox-X.Y.Z.zip` **und** `heizoel2lox.zip`.
3. Danach `bash build.sh release-cfg`, `release.cfg` committen und pushen (löst bei Installationen mit Auto-Updates das Update aus; nur nach Rücksprache).
