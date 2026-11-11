# Installation

## ZIP bauen

```bash
bash build.sh
```

Ergebnis: `heizoel2lox-<version>.zip` und ein gleiches `heizoel2lox.zip` ohne Version im Namen (enthält nur den Inhalt von `heizoel2lox/` plus die gemeinsamen Klassen, keine Tests und keine Doku). Fertige ZIPs gibt es auf der [Release-Seite](https://github.com/ricten/Heizoel2Lox/releases).

**Immer das neueste Release:** Der Link `https://github.com/ricten/Heizoel2Lox/releases/latest/download/heizoel2lox.zip` lädt das ZIP des jeweils letzten Releases (ohne Version im Dateinamen).

## Auf dem LoxBerry installieren

1. LoxBerry-Oberfläche → **Plugin-Verwaltung** → **Plugin installieren**.
2. ZIP hochladen und installieren. Vorher prüft die Installation, ob PHP 8.2 oder neuer mit curl und openssl da ist; sonst bricht sie mit einer Meldung im Installationslog ab. Die Installation startet den Dienst.
3. Plugin **Heizoel2Lox** öffnen, Reiter **Einstellungen**: Postleitzahl, Menge(n) und Quelle(n) eintragen, **Speichern** (siehe [Konfiguration](Konfiguration.md)).
4. Im **MQTT Gateway** das Abo `heizoel/#` eintragen: Beim Gateway V1 macht das die Abo-Datei des Plugins, beim **Gateway V2** muss es von Hand unter „Abonnements“ stehen. Der Reiter **MQTT** zeigt, ob es steht.
5. Reiter **Test** → **Selbstprüfung**: fragt jede aktive Quelle einmal ab.
6. Nach kurzer Zeit erscheinen die Preise im Reiter **Preise** und unter `heizoel/<quelle>/<menge>/…` (siehe [MQTT-Topics](MQTT-Topics.md)).

## Was die Installation einrichtet

| Teil | Ort (von LoxBerry gesetzt) |
|---|---|
| Dienst und Bibliotheken | `bin/plugins/heizoel2lox/` |
| Konfiguration | `config/plugins/heizoel2lox/heizoel.json` (Rechte 0600) |
| Logdatei | `log/plugins/heizoel2lox/heizoel.log` |
| Daten (die per Befehl gesetzte Menge) | `data/plugins/heizoel2lox/` |
| Live-Status (RAM) | `/dev/shm/heizoel2lox/status.json` |
| Autostart | Daemon beim Boot (root → startet als `loxberry`) |
| Watchdog | Cronjob jede Minute startet den Dienst, falls er nicht läuft |

Das Plugin ändert nichts außerhalb seiner eigenen Ordner.

## Sicherheit und Datenschutz

- Das Plugin braucht **keine Zugangsdaten** zu den Portalen. Es sendet nur Postleitzahl und Menge (wie jeder Besucher des Preisrechners) und gibt sich mit Plugin-Name und Version als User-Agent zu erkennen. Die Verbindung ist HTTPS mit geprüftem Zertifikat.
- Das einzige Geheimnis ist das Passwort eines optionalen eigenen MQTT-Brokers. Es steht nur in der Konfigurationsdatei (Rechte 0600) und wird nie angezeigt, geloggt oder per MQTT gesendet.
- Die Befehle sind ab Werk gesperrt und ändern nichts an einem Gerät.

## Update

Beim Update sichern `preupgrade.sh`/`postupgrade.sh` **Konfiguration und Daten** und spielen sie zurück. Neue Konfigurationsschlüssel ergänzt der Dienst beim Laden automatisch mit Standardwerten. Ist PHP zu alt, bleibt die alte Version unverändert erhalten.

### Automatische Updates

Das Plugin nutzt die Update-Funktion der LoxBerry-Plugin-Verwaltung. In der `plugin.cfg` steht der Verweis auf die Datei `release.cfg` im GitHub-Repository (`ricten/Heizoel2Lox`, Zweig `main`). LoxBerry prüft sie täglich.

- **Neue Installationen** stehen in der Plugin-Verwaltung bei „Automatische Updates“ auf **Releases**: eine neuere Version wird selbst heruntergeladen und installiert. Dort lässt sich auch *Aus* oder *Benachrichtigen* wählen.
- Die `release.cfg` zeigt immer auf das ZIP der jeweils letzten Version; sie wird erst nach dem GitHub-Release angepasst.

## Deinstallation

Plugin in der Plugin-Verwaltung entfernen. Der Dienst wird beendet und `/dev/shm/heizoel2lox` gelöscht.
