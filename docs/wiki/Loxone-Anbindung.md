# Loxone-Anbindung

## MQTT-Gateway

Das Abonnement `heizoel/#` trägt das Plugin nur beim **Gateway V1** selbst ein. Das **Gateway V2** liest die Abo-Datei von Plugins nicht: Dort `heizoel/#` **von Hand** im MQTT Gateway unter Abonnements eintragen (das Plugin prüft es im Reiter MQTT). `heizoel/status/ok` und `heizoel/status/zaehler` im Gateway auf **No Cache** stellen.

## Virtuelle Eingänge

Das Gateway ersetzt `/` durch `_`: `heizoel/esyoil/3000l/preis_100l` wird zu `heizoel_esyoil_3000l_preis_100l`. Die Tabelle aller Eingänge zeigt das Plugin im Reiter *Einbindung in Loxone*.

| Eingang | Bedeutung |
|---|---|
| `heizoel_bester_3000l_preis_100l` | günstigster Preis je 100 l über alle Quellen |
| `heizoel_bester_3000l_preis_gesamt` | Gesamtpreis dieses Angebots |
| `heizoel_bester_3000l_anbieter`, `…_quelle` | Händler und Quelle (als **virtueller Texteingang** anlegen) |
| `heizoel_esyoil_3000l_preis_100l` | günstigster Preis bei EsyOil |
| `heizoel_esyoil_3000l_ok` | 1 = Abruf in Ordnung |
| `heizoel_status_ok` | 1 = alle Abrufe in Ordnung |
| `heizoel_status_zaehler` | Lebenszeichen für die Ausfallerkennung |

Ideen: Preis in einem Statusbaustein anzeigen, einen Mittelwert über die letzten Tage bilden und bei einem Preis unter dem Durchschnitt eine Meldung senden, `…_preis_100l` mit dem Wert vor 30 Tagen vergleichen. Preise ändern sich nur wenige Male am Tag; ein Abruf pro Stunde genügt. Keine Leerzeichen in Namen verwenden.

## Befehle

Ab Werk gesperrt, im Reiter *Einstellungen* freizugeben. Virtueller Ausgang: Adresse `/dev/udp/<LoxBerry-IP>/<UDP-Port>` (Standard 11884, steht im Plugin im Reiter „Einbindung in Loxone“), Befehl bei EIN `publish heizoel/befehl/<befehl> <wert>` (ohne HTTP-Header/Body).

| Befehl | Wert | Wirkung |
|---|---|---|
| `menge` | 500–30000 | Preise zusätzlich für diese Menge in Litern abfragen: Topics `heizoel/<quelle>/dynamisch/…`, `heizoel/bester/dynamisch/…` und `heizoel/dynamisch/menge_l`; bleibt über Neustarts erhalten, wird bei jeder Runde mit abgefragt; höchstens alle 30 Sekunden |
| `abruf` | 1 | alle Preise sofort abrufen; höchstens alle 5 Minuten |

**Quittung:** Unter `heizoel/befehl/<befehl>/quittung` meldet das Plugin zuerst `angenommen` und dann `ausgefuehrt` oder `abgelehnt: <Grund>`. Gründe: gesperrt (nicht freigegeben), ungültiger Wert, zu schnell, Einstellungen unvollständig, oder der Fehler der Quelle (z. B. keine Angebote für die Menge). Beide Befehle ändern nichts an einem Gerät; sie lösen nur Preisabfragen aus.
