<?php
/**
 * Heizoel-Dienst: fragt in festem Takt die Heizoelpreise bei EsyOil und/oder Heizoel24 ab und veroeffentlicht die Werte auf dem
 * MQTT-Broker des LoxBerry (nur Aenderungen). Nimmt, wenn freigegeben, Befehle aus Loxone an (heizoel/befehl/<befehl>).
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
if (!getenv('HZL_DEV_DIR')) {
    require_once 'loxberry_system.php';
    require_once 'loxberry_io.php';
    require_once 'loxberry_log.php';
}
require_once __DIR__ . '/lib/bootstrap.php';

const T = 'heizoel';    // Topic-Wurzel

$paths = Paths::detect();

// Nur eine Instanz
$lock = fopen($paths->lockFile(), 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    exit(0);
}
file_put_contents($paths->pidFile(), (string)getmypid());

$log = new Logger($paths->logfile, 'Dienst', 'Heizoel-Dienst');
/** Loglevel aus der LoxBerry-Pluginverwaltung (im Test HZL_DEV_LOGLEVEL). Wird im Betrieb regelmaessig neu gelesen. */
function applyLogLevel(Logger $log): void
{
    if (getenv('HZL_DEV_DIR')) {
        $log->setLevel(getenv('HZL_DEV_LOGLEVEL') ?: 'debug');
    } elseif (class_exists('LBSystem') && method_exists('LBSystem', 'pluginloglevel')) {
        $lvl = (int)LBSystem::pluginloglevel();
        if ($lvl > 0) {
            $log->setLoxberryLevel($lvl);
        }
    }
}
applyLogLevel($log);
$logLevelCheck = 0;
register_shutdown_function(function () use ($log) {
    $e = error_get_last();
    if ($e && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        $log->error('Dienst abgestuerzt: ' . $e['message'] . ' (' . basename($e['file']) . ':' . $e['line'] . ')');
    }
});
$running = true;
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    $stop = function () use (&$running) {
        $running = false;
    };
    pcntl_signal(SIGTERM, $stop);
    pcntl_signal(SIGINT, $stop);
}

/** Broker-Daten: eigener Broker aus den Einstellungen, sonst LoxBerry-Konfiguration; im Test HZL_DEV_MQTT=host:port. */
function brokerDetails(Logger $log, array $cfg): ?array
{
    $dev = getenv('HZL_DEV_MQTT');
    if ($dev) {
        [$h, $p] = explode(':', $dev, 2) + [1 => '1883'];
        return [$h, (int)$p, '', ''];
    }
    $own = HeizoelConfig::ownBroker($cfg);
    if ($own !== null) {
        return $own;
    }
    if (!function_exists('mqtt_connectiondetails')) {
        $log->error('LoxBerry-Funktion mqtt_connectiondetails() nicht verfuegbar', 'mqtt-details');
        return null;
    }
    $d = mqtt_connectiondetails();     // ueberschreibt die globale Variable $cfg - die Dienstkonfiguration heisst deshalb $hcfg
    $host = is_array($d) ? (string)($d['brokerhost'] ?? '') : '';
    $port = is_array($d) ? (int)($d['brokerport'] ?? 0) : 0;
    if (($host === '' || $port === 0) && is_array($d) && !empty($d['brokeraddress']) && str_contains((string)$d['brokeraddress'], ':')) {
        [$h2, $p2] = explode(':', (string)$d['brokeraddress'], 2);
        $host = $host !== '' ? $host : $h2;
        $port = $port ?: (int)$p2;
    }
    if ($host === '') {
        $log->error('Keine Broker-Daten in der LoxBerry-Konfiguration (MQTT eingerichtet?)', 'mqtt-details');
        return null;
    }
    return [$host, $port ?: 1883, (string)($d['brokeruser'] ?? ''), (string)($d['brokerpass'] ?? '')];
}

/** Befehl aus Loxone: heizoel/befehl/<befehl> = Wert. Erste Quittung sofort, das Ergebnis folgt (takeAcks). */
function handleCommand(string $topic, string $msg, HeizoelSammler $sammler, MqttClient $mqtt, Logger $log): void
{
    if (!preg_match('#^' . T . '/befehl/([a-z0-9_]+)$#', $topic, $m)) {
        return;         // auch alle .../quittung
    }
    $erste = $sammler->befehl($m[1], $msg, time());
    if (str_starts_with($erste, 'abgelehnt')) {
        $log->warn("Befehl {$m[1]} abgelehnt: " . substr($erste, 11));
    } else {
        $log->info("Befehl {$m[1]} angenommen");
    }
    $mqtt->publish($topic . '/quittung', $erste);
}

// ------------------------------------------------------------------ Hauptschleife
$hcfg = HeizoelConfig::load($paths->config);
$cfgMtime = -1;
$sammler = new HeizoelSammler($log, $paths->dynamischFile());
$mqtt = null;
$mqttErr = '';
$mqttBackoff = 2;
$mqttNext = 0;
$mqttSince = 0;
$zaehler = 0;
$lastStatusTopics = 0;
$lastPublish = 0;
$lastStatus = 0;
$ok = 0;
$state = ['ok' => true, 'error' => '', 'quellen' => [], 'naechster_abruf' => 0, 'dynamisch' => null, 'offen' => 0, 'runde_beginn' => 0];
$started = time();
$log->info('Heizoel-Dienst ' . AppVersion::CURRENT . ' gestartet (PID ' . getmypid() . ')');

while ($running) {
    try {
        $now = time();
        if ($now >= $logLevelCheck) {      // Loglevel-Aenderung der Pluginverwaltung ohne Neustart uebernehmen
            $logLevelCheck = $now + 30;
            applyLogLevel($log);
        }

        // Konfiguration neu laden, wenn sich die Datei geaendert hat
        clearstatcache(true, $paths->config);
        $mt = is_file($paths->config) ? (int)filemtime($paths->config) : 0;
        if ($mt !== $cfgMtime) {
            $cfgMtime = $mt;
            $oldMqtt = $hcfg['mqtt'];
            $hcfg = HeizoelConfig::load($paths->config);
            if ($oldMqtt != $hcfg['mqtt'] && $mqtt !== null) {      // Broker geaendert: neu verbinden
                $mqtt->close();
                $mqtt = null;
                $mqttNext = 0;
                $mqttBackoff = 2;
            }
            foreach (HeizoelConfig::secrets($hcfg) as $sec) {
                $log->addSecret($sec);
            }
            $sammler->configure($hcfg);
            $problem = HeizoelConfig::problem($hcfg);
            $log->info('Konfiguration geladen: ' . ($problem === '' ? count(HeizoelConfig::aktiveQuellen($hcfg)) . ' Quelle(n), Mengen ' . $hcfg['mengen'] . ' Liter, alle ' . $hcfg['intervall'] . ' Minuten' : 'unvollständig (' . $problem . ')'));
        }
        if (is_file($paths->abrufFile())) {      // Wunsch der Weboberflaeche: sofort abrufen
            @unlink($paths->abrufFile());
            $sammler->abrufErzwingen();
            $log->info('Sofortiger Abruf angefordert (Weboberfläche)');
        }

        // MQTT zum LoxBerry-Broker (mit wachsendem Abstand bei Fehlern)
        if (($mqtt === null || !$mqtt->connected()) && $now >= $mqttNext) {
            $bd = brokerDetails($log, $hcfg);
            if ($bd === null) {
                $mqttErr = 'Keine Broker-Daten';
                $mqttNext = $now + 30;
            } else {
                $mqtt = new MqttClient($bd[0], $bd[1], $bd[2], $bd[3], 'heizoel_' . $paths->folder, T . '/status/ok');
                $log->addSecret($bd[3]);
                $mqtt->subscribe(T . '/befehl/#');
                if ($mqtt->connect()) {
                    $log->info("MQTT verbunden ({$bd[0]}:{$bd[1]})");
                    $mqttErr = '';
                    $mqttSince = $now;
                    $mqttBackoff = 2;
                    $sammler->vergesseGesendet();
                    $lastStatusTopics = 0;
                } else {
                    $mqttErr = $mqtt->lastError();
                    $log->error('MQTT: ' . $mqttErr, 'mqtt-connect');
                    $mqttNext = $now + $mqttBackoff;
                    $mqttBackoff = min(60, $mqttBackoff * 2);
                }
            }
        }
        $mqttOk = $mqtt !== null && $mqtt->connected();
        if ($mqttOk && !$mqtt->loop()) {
            $mqttErr = $mqtt->lastError();
            $mqttOk = false;
            $log->warn('MQTT getrennt: ' . $mqttErr, 'mqtt-lost');
        }
        if ($mqttOk) {
            foreach ($mqtt->takeMessages() as [$topic, $payload]) {
                handleCommand($topic, $payload, $sammler, $mqtt, $log);
            }
        }

        // Preise abfragen (hoechstens eine Anfrage je Durchlauf)
        $sammler->tick($now);
        if ($mqttOk) {
            foreach ($sammler->takeAcks() as [$befehl, $text]) {
                $mqtt->publish(T . '/befehl/' . $befehl . '/quittung', $text);
            }
        }

        // Geaenderte Werte hoechstens einmal pro Sekunde senden
        if ($now !== $lastPublish) {
            $lastPublish = $now;
            $state = $sammler->status($now);
            $ok = $state['ok'] ? 1 : 0;
            if ($mqttOk) {
                $sammler->veroeffentlichen($mqtt, $now);
            }
        }
        if ($mqttOk && $now - $lastStatusTopics >= 10) {     // Lebenszeichen alle 10 s
            $lastStatusTopics = $now;
            if ($state['error'] !== '' && HeizoelConfig::problem($hcfg) !== '') {
                $log->warn('Einstellungen unvollständig: ' . $state['error'], 'config-problem');
            }
            $zaehler = ($zaehler + 1) % 1000;
            $mqtt->publish(T . '/status/ok', (string)$ok);
            $mqtt->publish(T . '/status/zaehler', (string)$zaehler);
            $mqtt->publish(T . '/status/ts', (string)time());
            $log->rotateCheck();
        }

        if ($now !== $lastStatus) {      // Status hoechstens einmal pro Sekunde (liegt im RAM, /dev/shm)
            $lastStatus = $now;
            Util::jsonSave($paths->statusFile(), [
                'service' => 'running', 'time' => $now, 'started' => $started,
                'ok' => $ok, 'zaehler' => $zaehler, 'ts' => $lastStatusTopics,
                'mqtt' => $mqttOk ? 1 : 0, 'mqtt_error' => $mqttErr, 'mqtt_seit' => $mqttSince,
                'fehler' => $state['error'], 'quellen' => $state['quellen'], 'naechster_abruf' => $state['naechster_abruf'],
                'dynamisch' => $state['dynamisch'], 'offen' => $state['offen'], 'runde_beginn' => $state['runde_beginn'], 'version' => AppVersion::CURRENT,
            ]);
        }
    } catch (Throwable $e) {
        $log->error('Fehler in der Hauptschleife: ' . $e->getMessage() . ' (' . basename($e->getFile()) . ':' . $e->getLine() . ')', 'loop');
    }
    usleep(200000);
}

if ($mqtt !== null && $mqtt->connected()) {
    $mqtt->publish(T . '/status/ok', '0');
    $mqtt->close();
}
$log->info('Heizoel-Dienst beendet');
$log->end();
@unlink($paths->pidFile());
