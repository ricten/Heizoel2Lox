# Fehlersuche

Zuerst im Plugin den Reiter **Test**: *Selbstprüfung* zeigt, was funktioniert (Einstellungen, PHP, eine echte Abfrage je Quelle, Broker, Gateway-Abo, Dienst). Die Logdatei steht im Reiter **Logdateien**; den Loglevel stellt man in der LoxBerry-Plugin-Verwaltung ein.

| Symptom | Ursache / Lösung |
|---|---|
| Installation bricht ab: „Dieses Plugin braucht PHP 8.2 oder neuer …“ | Auf dem LoxBerry läuft ein älteres PHP (auf Debian 11/12 meist 7.4) oder curl/openssl fehlen. Debian-Upgrade siehe [Anleitung im LoxBerry-Wiki](https://wiki.loxberry.de/installation_von_loxberry/upgrade_distribution/start) |
| „Keine gültige Postleitzahl eingetragen“ / „Keine Preisquelle aktiviert“ | Einstellungen vervollständigen; ohne sie fragt das Plugin nichts ab, `status/ok` = 0 |
| „Das Portal hat für diese Angaben keine Angebote“ | Postleitzahl, Menge oder Lieferoptionen prüfen. EsyOil braucht mindestens etwa 500 Liter; nicht jede Auswahl (z. B. „2 Wochentage Express“) wird überall angeboten. Heizöl24 Österreich nur mit österreichischer Postleitzahl |
| „Das Portal meldet zu viele Anfragen (HTTP 429)“ | Abfrageintervall erhöhen. Das Plugin wartet in diesem Fall von selbst länger |
| „Das Portal meldet einen Serverfehler“ / „Zeitüberschreitung“ | Das Portal ist gestört oder überlastet; das Plugin versucht es mit wachsendem Abstand erneut. Die letzten Preise bleiben stehen |
| „Der Name des Portals lässt sich nicht auflösen“ / „Verbindung zum Portal nicht möglich“ | Der LoxBerry hat keinen Internetzugang oder keinen DNS. Im Netz prüfen |
| „TLS-Verbindung zum Portal fehlgeschlagen“ | Systemzeit des LoxBerry oder die Zertifikate des Systems prüfen |
| „Unverständliche Antwort“ / „… unbekanntes Format. Möglicherweise hat sich die Schnittstelle geändert“ | Das Portal hat seinen Preisrechner geändert. Bitte ein Issue im [Repository](https://github.com/ricten/Heizoel2Lox/issues) anlegen |
| Befehl: „abgelehnt: Befehle sind gesperrt“ | Im Reiter Einstellungen freigeben |
| Befehl: „abgelehnt: zu schnell“ | `abruf` höchstens alle 5 Minuten, `menge` höchstens alle 30 Sekunden |
| Keine Werte in Loxone, aber in MQTT | Gateway V2: Abo `heizoel/#` von Hand eintragen; der Reiter MQTT zeigt, ob es steht |
| Preis weicht vom Portal im Browser ab | Der Preis gilt für die Angaben im Plugin (Postleitzahl, Menge, Sorte, Zahlungsart …); Heizöl24 wird mit Standardauswahl abgefragt. Preise ändern sich auch laufend |
| `status/ok` = 0 | Eine Quelle ist ausgefallen oder die Einstellungen sind unvollständig. Grund im Reiter Preise und im Log |
| In `start-error.log` steht einmal „log_db_queryid: Could not find database entry“ | Harmlos: Beim allerersten Start kennt die LoxBerry-Logbibliothek die neue Logdatei noch nicht |
