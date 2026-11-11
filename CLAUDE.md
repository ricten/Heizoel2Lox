# Plugin-Regeln Heizoel2Lox

Ergänzt die Regeln im übergeordneten Ordner (`../CLAUDE.md`, `../README.md`); bei Widerspruch gilt diese Datei.

- Topic-Wurzel `heizoel`, Plugin-Ordner `heizoel2lox`, GitHub `ricten/Heizoel2Lox`.
- Quellen sind die öffentlichen Preisrechner von EsyOil und Heizöl24 (inoffizielle Schnittstellen, ohne Anmeldung, ohne Schlüssel). Sie können sich jederzeit ändern: unbekanntes Format, 4xx/5xx und leere Antworten sind Fehler der Quelle (`status/ok` = 0), nie ein Absturz. Preise sind brutto in Euro.
- Die Portale nicht belasten: Mindestintervall 30 Minuten, eine Anfrage nach der anderen mit Pause, bei Fehlern wachsender Abstand, bei HTTP 429 viermal so lang. Befehle `abruf` (alle 5 Minuten) und `menge` (alle 30 Sekunden) sind begrenzt. Keine Browserkennung vortäuschen (ehrlicher User-Agent mit Plugin-Name und Version).
- Es gibt keine Zugangsdaten außer dem optionalen eigenen MQTT-Broker. Die Postleitzahl ist kein Geheimnis, soll aber in Tests, Doku und Fixtures nur als neutrale Beispiele (50667, 1010) vorkommen, nie die echte Adresse eines Nutzers.
- Befehle (`menge`, `abruf`) sind ab Werk gesperrt und ändern nichts an einem Gerät; sie lösen nur Abfragen aus.
- Fixtures (`tests/fixtures/`) sind anonymisierte Antworten der Portale (ohne IP des Anfragers, Kontaktdaten, Tokens). Neue Fixtures nur so ablegen.
- Läuft ab PHP 8.2 (keine typisierten Klassenkonstanten, siehe `../CLAUDE.md`). curl und openssl müssen geladen sein; `preinstall.sh` und `preupgrade.sh` prüfen das.
- Tests: `php tests/run.php` (unter Windows ohne php.ini: `php -d extension_dir=<php>/ext -d extension=curl -d extension=openssl -d extension=mbstring tests/run.php`); der Fake-Server (`tests/fake_portale.php`) liefert die Fixtures; `bash tests/test_phpcheck.sh` prüft die PHP-Prüfung der Installation.
- Release-Ablauf: Commit ohne `release.cfg`, Push, Tag `vX.Y.Z`, `gh release create` mit beiden ZIPs (`heizoel2lox-X.Y.Z.zip` und `heizoel2lox.zip`), danach `bash build.sh release-cfg`, committen, pushen. **`release.cfg` nur nach Rücksprache mit Rico anlegen oder ändern**: sie löst bei allen Installationen mit aktivierten Auto-Updates sofort ein Update aus.
- Logos und Icons nicht eigenmächtig ändern.
