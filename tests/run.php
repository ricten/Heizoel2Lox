<?php
/**
 * Test-Runner ohne Abhaengigkeiten: php tests/run.php   (unter Windows ohne php.ini: php -d extension_dir=<php>/ext -d extension=curl -d extension=openssl tests/run.php)
 * Teil 1: Unit-Tests (Konfiguration, Auswertung der Portalantworten gegen anonymisierte echte Antworten, HTTP-Client gegen den Fake-Server)
 * Teil 2: Ende-zu-Ende: der Dienst (heizoeld.php im Entwicklungsmodus) gegen Fake-Portale und Fake-Broker.
 * Teil 3: Healthcheck, Weboberflaeche mit Attrappen, build.sh und ZIP.
 * Nicht getestet werden koennen hier: LoxBerry-Bibliotheken, das echte Aussehen der Oberflaeche, die echten Portale (die Schnittstellen sind
 * inoffiziell und aendern sich; die Fixtures stammen von einer echten Antwort) und der Dienst auf dem LoxBerry.
 */
$root = dirname(__DIR__);
date_default_timezone_set('Europe/Berlin');
// Gemeinsamer Code direkt aus ../common (im ZIP liegt er in bin/lib)
foreach (['Util', 'Logger', 'MqttClient', 'GatewayInfo'] as $c) {
    require_once $root . '/../common/php/' . $c . '.php';
}
foreach (['AppVersion', 'HeizoelConfig', 'HeizoelHttp', 'HeizoelQuellen', 'HeizoelSammler'] as $c) {
    require_once $root . '/heizoel2lox/bin/lib/' . $c . '.php';
}

$fails = 0;
$count = 0;
function check(string $name, $actual, $expected): void
{
    global $fails, $count;
    $count++;
    if ($actual !== $expected) {
        $fails++;
        echo "FAIL $name: erwartet " . var_export($expected, true) . ", erhalten " . var_export($actual, true) . "\n";
    }
}
function waitFor(callable $f, float $timeout = 10.0): bool
{
    $end = microtime(true) + $timeout;
    while (microtime(true) < $end) {
        if ($f()) {
            return true;
        }
        usleep(100000);
    }
    return false;
}
function startProc(array $cmd, array $env = []): array
{
    $p = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['file', sys_get_temp_dir() . '/hzl_test_out.txt', 'a'], 2 => ['file', sys_get_temp_dir() . '/hzl_test_err.txt', 'a']], $pipes, null, $env ? array_merge(getenv(), $env) : null);
    return [$p, $pipes];
}
function stopProc(array $pp): void
{
    if (!is_resource($pp[0])) {
        return;
    }
    @proc_terminate($pp[0]);
    foreach ($pp[1] as $h) {
        @fclose($h);
    }
    @proc_close($pp[0]);
}
function fixture(string $name): array
{
    return json_decode((string)file_get_contents(__DIR__ . '/fixtures/' . $name . '.json'), true);
}

$dir = sys_get_temp_dir() . '/hzl_test_' . getmypid();
$dir = str_replace('\\', '/', $dir);
@mkdir($dir, 0777, true);

// ---------------------------------------------------------------- Konfiguration
check('cleanPlz: Ziffern, Leerzeichen entfernt, 4 oder 5 Stellen', [HeizoelConfig::cleanPlz('50667'), HeizoelConfig::cleanPlz(' 50 667 '), HeizoelConfig::cleanPlz('1010'), HeizoelConfig::cleanPlz('506'), HeizoelConfig::cleanPlz('abcde'), HeizoelConfig::cleanPlz('506670')], ['50667', '50667', '1010', '', '', '']);
check('mengenListe: Trennzeichen, Grenzen, doppelte und ungueltige entfallen', HeizoelConfig::mengenListe('3000, 1000;3000 99 abc 50000 2000'), [3000, 1000, 2000]);
check('mengenListe: hoechstens sechs', count(HeizoelConfig::mengenListe('500 600 700 800 900 1000 1100 1200')), 6);
check('mengenListe: leer', HeizoelConfig::mengenListe(''), []);
check('cleanMengen und mengeKey', [HeizoelConfig::cleanMengen('3000,1000'), HeizoelConfig::mengeKey(3000)], ['3000, 1000', '3000l']);
$d = HeizoelConfig::defaults();
check('Standard: nur EsyOil, 3000 Liter, 60 Minuten, Befehle gesperrt', [HeizoelConfig::aktiveQuellen($d), $d['mengen'], $d['intervall'], $d['befehle']], [['esyoil'], '3000', 60, false]);
check('problem: ohne Postleitzahl', HeizoelConfig::problem($d), 'Keine gültige Postleitzahl eingetragen (4 oder 5 Ziffern).');
$d['plz'] = '50667';
check('problem: vollstaendig', HeizoelConfig::problem($d), '');
$d2 = $d;
$d2['quellen'] = ['esyoil' => false, 'heizoel24_de' => false, 'heizoel24_at' => false];
check('problem: keine Quelle', HeizoelConfig::problem($d2), 'Keine Preisquelle aktiviert.');
$d2 = $d;
$d2['mengen'] = '';
check('problem: keine Menge', str_starts_with(HeizoelConfig::problem($d2), 'Keine gültige Menge'), true);
Util::jsonSave($dir . '/c.json', ['plz' => '50667', 'mengen' => '99, 3000, x', 'intervall' => 5, 'quellen' => ['esyoil' => '1', 'heizoel24_at' => '1'], 'entladestellen' => 99,
    'esy' => ['sorte' => 'unsinn', 'zahlung' => 'cash', 'schlauch' => 'sixtyMetre'], 'befehle' => 1]);
$l = HeizoelConfig::load($dir . '/c.json');
check('load: Mengen bereinigt, Intervall auf Mindestwert, Entladestellen begrenzt', [$l['mengen'], $l['intervall'], $l['entladestellen']], ['3000', 30, 9]);
check('load: Quellen, EsyOil-Auswahl (ungueltig = Standard), Befehle', [HeizoelConfig::aktiveQuellen($l), $l['esy']['sorte'], $l['esy']['zahlung'], $l['esy']['schlauch'], $l['esy']['lieferzeit'], $l['befehle']], [['esyoil', 'heizoel24_at'], 'normal', 'cash', 'sixtyMetre', 'normal', true]);
Util::jsonSave($dir . '/c2.json', ['intervall' => 99999]);
check('load: Intervall nach oben begrenzt, fehlende Datei = Standard', [HeizoelConfig::load($dir . '/c2.json')['intervall'], HeizoelConfig::load($dir . '/gibtsnicht.json') == HeizoelConfig::defaults()], [1440, true]);
$old = HeizoelConfig::defaults();
$old['mqtt']['passwort'] = 'altespasswort';
$post = ['plz' => ' 50 667', 'mengen' => '2000 ,1000', 'intervall' => '120', 'quellen' => ['heizoel24_de' => '1'], 'entladestellen' => '2',
    'esy' => ['sorte' => 'premium', 'zahlung' => 'unsinn', 'lieferzeit' => 'twoWorkingDays', 'schlauch' => 'eightyMetre', 'tankwagen' => 'withoutTrailer'], 'befehle' => '1'];
$new = HeizoelConfig::fromPost($old, $post);
check('fromPost: Postleitzahl, Mengen, Intervall, Entladestellen', [$new['plz'], $new['mengen'], $new['intervall'], $new['entladestellen']], ['50667', '2000, 1000', 120, 2]);
check('fromPost: nur angehakte Quellen (EsyOil aus), Befehle an', [HeizoelConfig::aktiveQuellen($new), $new['befehle']], [['heizoel24_de'], true]);
check('fromPost: EsyOil-Auswahl, ungueltig = Standard', $new['esy'], ['sorte' => 'premium', 'zahlung' => 'ec', 'lieferzeit' => 'twoWorkingDays', 'schlauch' => 'eightyMetre', 'tankwagen' => 'withoutTrailer']);
check('fromPost: ohne Abschnitt aendert nichts', HeizoelConfig::fromPost($new, []), $new);
check('fromPost: ohne Haken sind Befehle aus', HeizoelConfig::fromPost($new, ['plz' => '50667'])['befehle'], false);
$new2 = HeizoelConfig::fromPost($new, ['mqtt' => ['eigener_broker' => '1', 'host' => 'broker.lan', 'port' => '1884', 'benutzer' => 'u', 'passwort' => '']]);
$new2['mqtt']['passwort'] = 'altespasswort';
check('fromPost: MQTT-Abschnitt, andere Abschnitte unveraendert', [HeizoelConfig::ownBroker($new2), $new2['plz']], [['broker.lan', 1884, 'u', 'altespasswort'], '50667']);
check('secrets: nur Passwoerter ab 4 Zeichen', [HeizoelConfig::secrets($old), HeizoelConfig::secrets(HeizoelConfig::defaults())], [['altespasswort'], []]);

// ---------------------------------------------------------------- Auswertung der Portalantworten (anonymisierte echte Antworten)
$esy = HeizoelQuellen::auswerten('esyoil', 201, (string)json_encode(fixture('esyoil_3000')));
check('EsyOil: ok, sechs Angebote', [$esy['ok'], count($esy['angebote'])], [true, 6]);
$b = $esy['angebote'][0];
check('EsyOil: bestes Angebot (bei gleichem Preis die kuerzeste Lieferfrist)', [$b['preis_100l'], $b['gesamt'], $b['lieferfrist_tage'], $b['bewertung_prozent'], str_starts_with($b['anbieter'], 'Kann Mineral')], [163.99, 4919.82, 15, 97.7, true]);
$pr = array_column($esy['angebote'], 'preis_100l');
$sort = $pr;
sort($sort);
check('EsyOil: nach Preis aufsteigend sortiert', $pr, $sort);
$h = HeizoelQuellen::auswerten('heizoel24_de', 200, (string)json_encode(fixture('heizoel24_3000')));
$b = $h['angebote'][0];
check('Heizoel24: ok, sechs Angebote, bestes Angebot (Preis auf Cent gerundet)', [$h['ok'], count($h['angebote']), $b['preis_100l'], $b['gesamt'], $b['lieferfrist_tage'], $b['bewertung_prozent'], $b['anbieter']], [true, 6, 163.77, 4913.03, 20, 93.0, 'DS EMOVA GmbH']);
check('Fehler 422/400: keine Angebote, mit Hinweis', [HeizoelQuellen::auswerten('esyoil', 422, '{}')['art'], HeizoelQuellen::auswerten('esyoil', 400, '')['ok']], ['keine_angebote', false]);
check('Fehler 429: zu viele Anfragen', HeizoelQuellen::auswerten('esyoil', 429, '')['art'], 'zu_viele');
check('Fehler 5xx: Server', [HeizoelQuellen::auswerten('heizoel24_de', 503, '')['art'], HeizoelQuellen::auswerten('heizoel24_de', 500, '')['fehler']], ['server', 'Das Portal meldet einen Serverfehler (HTTP 500). Das Plugin versucht es später erneut.']);
check('Fehler 404/302: abgelehnt, Hinweis auf geaenderte Schnittstelle', [HeizoelQuellen::auswerten('esyoil', 404, '')['art'], str_contains(HeizoelQuellen::auswerten('esyoil', 302, '')['fehler'], 'Schnittstelle geändert')], ['abgelehnt', true]);
check('Fehler: kein JSON (Wartungsseite)', HeizoelQuellen::auswerten('esyoil', 200, '<html>Wartung</html>')['art'], 'antwort');
check('Fehler: JSON in unbekanntem Format', [HeizoelQuellen::auswerten('esyoil', 200, '{"foo":1}')['art'], HeizoelQuellen::auswerten('heizoel24_at', 200, '{"data":[]}')['art']], ['antwort', 'antwort']);
check('Fehler: leere Angebotsliste', [HeizoelQuellen::auswerten('esyoil', 200, '{"data":[]}')['art'], HeizoelQuellen::auswerten('heizoel24_de', 200, '{"Items":[]}')['art']], ['keine_angebote', 'keine_angebote']);
check('Angebote ohne Preis werden ausgelassen', count(HeizoelQuellen::auswerten('heizoel24_de', 200, '{"Items":[{"Name":"A","UnitPrice":0},{"Name":"B","UnitPrice":150.5,"TotalPrice":4515}]}')['angebote']), 1);
check('text: Steuerzeichen, Leerzeichen und Laenge', [HeizoelQuellen::text("  A\tB\nC  "), mb_strlen(HeizoelQuellen::text(str_repeat('x', 100)))], ['A B C', 60]);
$cfg = HeizoelConfig::defaults();
$cfg['entladestellen'] = 2;
$cfg['esy']['sorte'] = 'premium';
$j = json_decode(HeizoelQuellen::koerper('esyoil', '50667', 3000, $cfg), true);
check('Anfrage EsyOil: Postleitzahl, Menge, Entladestellen und Auswahl', [$j['zipcode'], $j['amount'], $j['unloading_points'], $j['prod'], $j['payment_type'], $j['hose'], $j['short_vehicle'], $j['deliveryTimes']], ['50667', 3000, 2, 'premium', 'ec', 'fortyMetre', 'withTrailer', 'normal']);
$jd = json_decode(HeizoelQuellen::koerper('heizoel24_de', '50667', 1000, $cfg), true);
$ja = json_decode(HeizoelQuellen::koerper('heizoel24_at', '1010', 1000, $cfg), true);
check('Anfrage Heizoel24: Land und Produkt (DE 1, AT 6), Menge, Postleitzahl, Stationen', [$jd['CountryId'], $jd['Product']['Id'], $jd['Amount'], $jd['ZipCode'], $jd['Stations'], $ja['CountryId'], $ja['Product']['Id'], $ja['ZipCode']], [1, 1, 1000, '50667', 2, 2, 6, '1010']);
check('Adressen der Portale (Betrieb)', [HeizoelQuellen::url('esyoil'), HeizoelQuellen::url('heizoel24_de'), HeizoelQuellen::url('heizoel24_at')], [HeizoelQuellen::ESY_URL, HeizoelQuellen::H24_URL_DE, HeizoelQuellen::H24_URL_AT]);
check('Adressen: HTTPS', [str_starts_with(HeizoelQuellen::ESY_URL, 'https://'), str_starts_with(HeizoelQuellen::H24_URL_DE, 'https://'), str_starts_with(HeizoelQuellen::H24_URL_AT, 'https://')], [true, true, true]);

// ---------------------------------------------------------------- Prozesse (Fake-Portale, Fake-Broker)
$php = PHP_BINARY;
$phpOpt = [];
if (PHP_OS_FAMILY === 'Windows' && !php_ini_loaded_file()) {
    $phpOpt = ['-d', 'extension_dir=' . ini_get('extension_dir'), '-d', 'extension=openssl', '-d', 'extension=curl'];       // ohne php.ini sind die Erweiterungen nicht geladen
}
$curlOk = function_exists('curl_init') || PHP_OS_FAMILY === 'Windows';
if (!$curlOk) {
    $fails++;
    $count++;
    echo "FEHLT: PHP-Erweiterung curl; Tests mit den Fake-Portalen uebersprungen\n";
}
$mqPort = 18881;
$poPort = 18882;
$mlog = fn() => (string)@file_get_contents($dir . '/mqtt.log');
$plog = fn() => (string)@file_get_contents($dir . '/portale.log');
$has = fn(string $topic, string $val) => (bool)preg_match('/' . preg_quote($topic, '/') . "\t" . preg_quote($val, '/') . '(\r?\n|$)/', $mlog());
$inject = fn(string $zeilen) => file_put_contents($dir . '/inject.txt', $zeilen);
$ctl = fn(array $c) => file_put_contents($dir . '/portale.ctl', json_encode($c));
$url = fn(string $pfad) => "http://127.0.0.1:$poPort$pfad";
if ($curlOk) {
    $mqProc = startProc([$php, __DIR__ . '/fake_mqtt.php', (string)$mqPort, $dir]);
    $poProc = startProc(array_merge([$php], [__DIR__ . '/fake_portale.php', (string)$poPort, $dir]));
    foreach ([$mqPort, $poPort] as $pt) {
        waitFor(fn() => @stream_socket_client("tcp://127.0.0.1:$pt", $e, $es, 1) !== false, 8);
    }

    // ---------------------------------------------------------------- HTTP-Client gegen den Fake-Server
    if (function_exists('curl_init')) {
        $r = HeizoelHttp::postJson($url('/esy'), '{"amount":3000,"zipcode":"50667"}');
        check('HTTP: POST, Status, JSON-Antwort', [$r['status'], $r['error'], isset(json_decode($r['body'], true)['data'])], [201, '', true]);
        check('HTTP: ehrlicher User-Agent mit Version, keine Browserkennung', [str_contains($plog(), "\tHeizoel2Lox/" . AppVersion::CURRENT . ' (LoxBerry-Plugin'), str_contains($plog(), 'Mozilla')], [true, false]);
        $ctl(['modus' => '429', 'pfad' => '/esy', 'anfragen' => 1]);
        $r = HeizoelHttp::postJson($url('/esy'), '{}');
        check('HTTP: Fehlerstatus kommt mit Koerper an (kein Verbindungsfehler)', [$r['status'], $r['error']], [429, '']);
        $ctl(['modus' => 'stumm', 'pfad' => '/esy', 'anfragen' => 1]);
        $r = HeizoelHttp::postJson($url('/esy'), '{}');
        check('HTTP: Verbindung ohne Antwort geschlossen = status 0 mit Text', [$r['status'], str_starts_with($r['error'], 'Verbindung zum Portal fehlgeschlagen')], [0, true]);
        $r = HeizoelHttp::postJson('http://127.0.0.1:18899/x', '{}', [], 2.0, 4.0);
        check('HTTP: nichts am Port = Verbindung nicht moeglich', [$r['status'], $r['error']], [0, 'Verbindung zum Portal nicht möglich (Internet prüfen)']);
        $ctl(['langsam' => 3]);
        $t0 = microtime(true);
        $r = HeizoelHttp::postJson($url('/esy'), '{}', [], 2.0, 1.0);
        $dauer = microtime(true) - $t0;
        check('HTTP: Zeitgrenze (1 s) wird eingehalten, Text', [$dauer < 2.5, $r['status'], $r['error']], [true, 0, 'Zeitüberschreitung: das Portal antwortet nicht']);
        sleep(3);
        $ctl(['langsam' => 0]);
        HeizoelHttp::postJson($url('/esy'), '{}');       // liest die Steuerung (langsam 0)
    }
    @unlink($dir . '/portale.log');

    // ---------------------------------------------------------------- Ende-zu-Ende: Dienst
    $e2e = $dir . '/e2e';
    @mkdir($e2e, 0777, true);
    $conf = HeizoelConfig::defaults();
    $conf['plz'] = '50667';
    $conf['mengen'] = '3000, 1000';
    $conf['intervall'] = 3;                    // im Test zaehlt eine "Minute" eine Sekunde (HZL_DEV_SEKUNDEN)
    $conf['quellen'] = ['esyoil' => true, 'heizoel24_de' => true, 'heizoel24_at' => false];
    $conf['mqtt']['passwort'] = 'brokerpasswort77';
    Util::jsonSave($e2e . '/heizoel.json', $conf);
    @unlink($dir . '/mqtt.log');
    $dienstEnv = ['HZL_DEV_DIR' => $e2e, 'HZL_DEV_MQTT' => "127.0.0.1:$mqPort", 'HZL_DEV_LOGLEVEL' => 'debug', 'HZL_DEV_SEKUNDEN' => '1',
        'HZL_DEV_ESY' => $url('/esy'), 'HZL_DEV_H24DE' => $url('/h24de'), 'HZL_DEV_H24AT' => $url('/h24at')];
    $svc = startProc(array_merge([$php], $phpOpt, [dirname(__DIR__) . '/heizoel2lox/bin/heizoeld.php']), $dienstEnv);
    $bl = fn() => (string)@file_get_contents($e2e . '/heizoel.log');
    $stat = fn() => Util::jsonLoad($e2e . '/run/status.json');

    check('Dienst: Letzter Wille fuer status/ok beim Broker angemeldet', waitFor(fn() => str_contains($mlog(), "CONNECT\theizoel_heizoel2lox\theizoel/status/ok"), 12), true);
    check('EsyOil 3000 l: bester Preis, Gesamtpreis, Anbieter, Lieferfrist, Bewertung', waitFor(fn() => $has('heizoel/esyoil/3000l/preis_100l', '163.99') && $has('heizoel/esyoil/3000l/preis_gesamt', '4919.82')
        && $has('heizoel/esyoil/3000l/lieferfrist_tage', '15') && $has('heizoel/esyoil/3000l/bewertung_prozent', '97.7') && str_contains($mlog(), "heizoel/esyoil/3000l/anbieter\tKann Mineral"), 25), true);
    check('EsyOil 3000 l: Angebote, Mittel, hoechster Preis, ok, Abrufzeit', waitFor(fn() => $has('heizoel/esyoil/3000l/angebote', '6') && $has('heizoel/esyoil/3000l/ok', '1') && (bool)preg_match('/heizoel\/esyoil\/3000l\/preis_mittel_100l\t16\d\.\d+/', $mlog())
        && (bool)preg_match('/heizoel\/esyoil\/3000l\/preis_max_100l\t16\d/', $mlog()) && (bool)preg_match('/heizoel\/esyoil\/3000l\/abruf_ts\t\d{10}/', $mlog()), 10), true);
    check('EsyOil 1000 l: Menge wird an die Quelle weitergegeben (Gesamtpreis = ein Drittel)', waitFor(fn() => $has('heizoel/esyoil/1000l/preis_gesamt', '1639.94') && $has('heizoel/esyoil/1000l/preis_100l', '163.99'), 15), true);
    check('Heizoel24 3000 l: bester Preis, Anbieter ohne Leerzeichen am Ende, Lieferfrist, Bewertung', waitFor(fn() => $has('heizoel/heizoel24_de/3000l/preis_100l', '163.77') && $has('heizoel/heizoel24_de/3000l/anbieter', 'DS EMOVA GmbH')
        && $has('heizoel/heizoel24_de/3000l/lieferfrist_tage', '20') && $has('heizoel/heizoel24_de/3000l/bewertung_prozent', '93'), 15), true);
    check('Bester ueber alle Quellen: Heizoel24 ist guenstiger, Quelle genannt', waitFor(fn() => $has('heizoel/bester/3000l/preis_100l', '163.77') && $has('heizoel/bester/3000l/quelle', 'heizoel24_de') && $has('heizoel/bester/3000l/anbieter', 'DS EMOVA GmbH')
        && $has('heizoel/bester/3000l/preis_gesamt', '4913.03') && $has('heizoel/bester/1000l/preis_100l', '163.77'), 15), true);
    check('Heizoel24 AT ist nicht aktiv: keine Topics und keine Anfragen', [str_contains($mlog(), 'heizoel24_at'), str_contains($plog(), '/h24at')], [false, false]);
    check('Lebenszeichen und status/ok = 1', waitFor(fn() => $has('heizoel/status/ok', '1') && (bool)preg_match('/heizoel\/status\/zaehler\t\d+/', $mlog()) && (bool)preg_match('/heizoel\/status\/ts\t\d{10}/', $mlog()), 12), true);
    $pl = $plog();
    check('Anfragen: Postleitzahl und Mengen, EsyOil und Heizoel24 getrennt, ehrlicher User-Agent', [str_contains($pl, "/esy\t3000\t50667\tHeizoel2Lox/"), str_contains($pl, "/esy\t1000\t50667"), str_contains($pl, "/h24de\t3000\t50667"), str_contains($pl, "/h24de\t1000\t50667"),
        str_contains($pl, 'Mozilla')], [true, true, true, true, false]);
    $s = $stat();
    check('status.json: laeuft, ok, Quellen mit Angeboten, Version', [$s['service'] ?? '', $s['ok'] ?? null, $s['quellen']['esyoil']['3000l']['anzahl'] ?? null, $s['quellen']['heizoel24_de']['1000l']['ok'] ?? null,
        $s['quellen']['esyoil']['3000l']['angebote'][0]['preis_100l'] ?? null, $s['version'] ?? ''], ['running', 1, 6, true, 163.99, AppVersion::CURRENT]);
    check('status.json: Runde beendet (offen 0), Beginn der Runde fuer die Weboberflaeche', waitFor(fn() => ($stat()['offen'] ?? null) === 0 && ($stat()['runde_beginn'] ?? 0) > time() - 120, 10), true);
    check('Log: Abruf mit bestem Preis, ohne Zugangsdaten', [str_contains($bl(), 'esyoil 3000l: 6 Angebote, bester Preis 163.99 Euro je 100 Liter'), str_contains($bl(), 'brokerpasswort77')], [true, false]);

    // nur Aenderungen
    @unlink($dir . '/mqtt.log');
    sleep(4);
    check('Nur Aenderungen: gleiche Preise werden nicht erneut gesendet', [str_contains($mlog(), "heizoel/esyoil/3000l/preis_100l\t"), str_contains($mlog(), "heizoel/bester/3000l/preis_100l\t")], [false, false]);

    // Preisaenderung
    $ctl(['preis_faktor' => 0.9]);
    check('Preisaenderung kommt an (EsyOil 147.59, bester 147.39)', waitFor(fn() => $has('heizoel/esyoil/3000l/preis_100l', '147.59') && $has('heizoel/bester/3000l/preis_100l', '147.39'), 20), true);
    $ctl(['preis_faktor' => 1.0]);
    check('Preisrueckgang wieder auf 163.99', waitFor(fn() => $has('heizoel/esyoil/3000l/preis_100l', '163.99'), 20), true);

    // Fehler einer Quelle
    @unlink($dir . '/mqtt.log');
    $ctl(['modus' => '500', 'pfad' => '/esy', 'anfragen' => 3]);
    check('Quelle faellt aus (HTTP 500): ok 0 fuer die Menge und status/ok 0', waitFor(fn() => (bool)preg_match('/heizoel\/esyoil\/(3000|1000)l\/ok\t0/', $mlog()) && $has('heizoel/status/ok', '0'), 20), true);
    check('Fehler steht im Log (Warnung mit Wiederholung), nicht als Absturz', [str_contains($bl(), 'Das Portal meldet einen Serverfehler (HTTP 500)'), str_contains($bl(), 'Neuer Versuch in'), str_contains($bl(), 'Fehler in der Hauptschleife')], [true, true, false]);
    check('Letzter Preis bleibt stehen (kein leerer Wert)', str_contains($mlog(), "heizoel/esyoil/3000l/preis_100l\t\n"), false);
    check('Quelle kommt wieder: ok 1 und status/ok 1', waitFor(fn() => $has('heizoel/esyoil/3000l/ok', '1') && $has('heizoel/esyoil/1000l/ok', '1') && $has('heizoel/status/ok', '1'), 40), true);
    check('status.json: Heizoel24 war die ganze Zeit in Ordnung', $stat()['quellen']['heizoel24_de']['3000l']['ok'] ?? null, true);

    // Befehle: ab Werk gesperrt
    $q = function (string $befehl): array {
        global $mlog;
        preg_match_all('#heizoel/befehl/' . preg_quote($befehl, '#') . "/quittung\t([^\r\n]*)#", $mlog(), $m);
        return $m[1];
    };
    $inject("heizoel/befehl/menge\t2000\n");
    check('Befehl menge ohne Freigabe: abgelehnt, gesperrt', waitFor(fn() => in_array('abgelehnt: Befehle sind gesperrt (im Plugin unter Einstellungen freigeben)', $q('menge'), true), 8), true);
    check('Befehl ohne Freigabe loest keine Anfrage mit 2000 Litern aus', str_contains($plog(), "\t2000\t"), false);
    sleep(1);
    $conf['befehle'] = true;
    Util::jsonSave($e2e . '/heizoel.json', $conf);
    check('Konfigurationsaenderung wird ohne Neustart uebernommen', waitFor(fn() => str_contains($bl(), 'Konfiguration geladen'), 5), true);
    @unlink($dir . '/mqtt.log');
    $inject("heizoel/befehl/menge\t100\n");
    check('Befehl menge 100: abgelehnt, ungueltige Menge', waitFor(fn() => in_array('abgelehnt: ungültige Menge (500 bis 30000 Liter)', $q('menge'), true), 8), true);
    $inject("heizoel/befehl/menge\tabc\n");
    check('Befehl menge abc: abgelehnt', waitFor(fn() => count($q('menge')) >= 2, 8), true);
    $inject("heizoel/befehl/menge\t2000\n");
    check('Befehl menge 2000: angenommen, dann ausgefuehrt', waitFor(fn() => in_array('angenommen', $q('menge'), true) && in_array('ausgefuehrt', $q('menge'), true), 25), true);
    check('Menge 2000: Preise je Quelle unter "dynamisch", Gesamtpreis passend, Menge als Topic', waitFor(fn() => $has('heizoel/esyoil/dynamisch/preis_gesamt', '3279.88') && $has('heizoel/heizoel24_de/dynamisch/preis_100l', '163.77')
        && $has('heizoel/dynamisch/menge_l', '2000') && $has('heizoel/bester/dynamisch/preis_100l', '163.77'), 15), true);
    check('Menge 2000 wurde bei beiden Quellen abgefragt', [str_contains($plog(), "/esy\t2000\t"), str_contains($plog(), "/h24de\t2000\t")], [true, true]);
    $inject("heizoel/befehl/abruf\t1\n");
    check('Befehl abruf: angenommen, dann ausgefuehrt', waitFor(fn() => in_array('angenommen', $q('abruf'), true) && in_array('ausgefuehrt', $q('abruf'), true), 30), true);
    $inject("heizoel/befehl/abruf\t1\n");
    check('Befehl abruf gleich nochmal: zu schnell', waitFor(fn() => in_array('abgelehnt: zu schnell (höchstens alle 5 Minuten)', $q('abruf'), true), 8), true);
    $inject("heizoel/befehl/abruf\t0\n");
    check('Befehl abruf mit 0: abgelehnt', waitFor(fn() => in_array('abgelehnt: ungültiger Wert (1 erwartet)', $q('abruf'), true), 8), true);
    $inject("heizoel/befehl/neustart\t1\n");
    check('Unbekannter Befehl: abgelehnt (es gibt weder Neustart noch sonst etwas)', waitFor(fn() => in_array('abgelehnt: unbekannter Befehl', $q('neustart'), true), 8), true);

    // Neustart: die dynamische Menge bleibt
    stopProc($svc);
    sleep(1);
    check('Dynamische Menge ist in data/dynamisch.json gespeichert', Util::jsonLoad($e2e . '/data/dynamisch.json')['menge'] ?? null, 2000);
    @unlink($dir . '/mqtt.log');
    @unlink($e2e . '/run/run.lock');
    $svc = startProc(array_merge([$php], $phpOpt, [dirname(__DIR__) . '/heizoel2lox/bin/heizoeld.php']), $dienstEnv);
    check('Nach dem Neustart: dynamische Menge wird weiter abgefragt', waitFor(fn() => $has('heizoel/dynamisch/menge_l', '2000') && $has('heizoel/esyoil/dynamisch/preis_100l', '163.99'), 30), true);

    // Einstellungen unvollstaendig
    sleep(1);
    $conf2 = $conf;
    $conf2['plz'] = '';
    Util::jsonSave($e2e . '/heizoel.json', $conf2);
    @unlink($dir . '/mqtt.log');
    @unlink($dir . '/portale.log');
    check('Ohne Postleitzahl: status/ok 0, Grund in status.json und Log', waitFor(fn() => $has('heizoel/status/ok', '0') && str_contains((string)($stat()['fehler'] ?? ''), 'Postleitzahl') && str_contains($bl(), 'unvollständig'), 15), true);
    sleep(4);
    check('Ohne Postleitzahl: keine Anfragen an die Portale', $plog(), '');
    check('Lebenszeichen laeuft trotzdem weiter', waitFor(fn() => (bool)preg_match('/heizoel\/status\/zaehler\t\d+/', $mlog()), 12), true);
    check('Log: keine Zugangsdaten, kein Absturz', [str_contains($bl(), 'brokerpasswort77'), str_contains($bl(), 'abgestuerzt')], [false, false]);
    stopProc($svc);
    stopProc($poProc);
    stopProc($mqProc);
}

// ---------------------------------------------------------------- Healthcheck
$hcDir = $dir . '/hc';
@mkdir("$hcDir/run", 0777, true);
$hc = function (string $arg, ?array $status) use ($php, $root, $hcDir): array {
    $f = "$hcDir/run/status.json";
    @unlink($f);
    if ($status !== null) {
        file_put_contents($f, json_encode($status));
    }
    $p = proc_open([$php, $root . '/heizoel2lox/bin/healthcheck', $arg], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, array_merge(getenv(), ['HZL_DEV_DIR' => $hcDir, 'HZL_DEV_RUN' => "$hcDir/run"]));
    $o = (string)stream_get_contents($pipes[1]);
    stream_get_contents($pipes[2]);
    proc_close($p);
    return [$o, json_decode($o, true)];
};
$res = fn(?array $s) => $hc('check', $s)[1] ?? [];
check('Healthcheck title: nur eine Zeile', trim($hc('title', null)[0]), 'Heizoel2Lox: Dienst, MQTT-Broker und Preisquellen');
check('Healthcheck: ohne Statusdatei = Fehler 3', $res(null)['status'] ?? null, 3);
$basis = ['time' => time(), 'mqtt' => 1, 'mqtt_error' => '', 'version' => AppVersion::CURRENT, 'fehler' => '', 'naechster_abruf' => time() + 60,
    'quellen' => ['esyoil' => ['3000l' => ['ok' => true, 'fehler' => '']], 'heizoel24_de' => ['3000l' => ['ok' => true, 'fehler' => '']]]];
check('Healthcheck: veraltete Statusdatei = Fehler 3', $res(['time' => time() - 120] + $basis)['status'] ?? null, 3);
check('Healthcheck: kein Broker = Warnung 4', $res(['mqtt' => 0, 'mqtt_error' => 'weg'] + $basis)['status'] ?? null, 4);
check('Healthcheck: Einstellungen unvollstaendig = Info 6', $res(['quellen' => [], 'naechster_abruf' => 0, 'fehler' => 'Keine gültige Postleitzahl eingetragen (4 oder 5 Ziffern).'] + $basis)['status'] ?? null, 6);
check('Healthcheck: noch kein Abruf = OK 5', $res(['quellen' => []] + $basis)['status'] ?? null, 5);
$j = $res(['quellen' => ['esyoil' => ['3000l' => ['ok' => false, 'fehler' => 'Zeitüberschreitung: das Portal antwortet nicht']]]] + $basis);
check('Healthcheck: Quelle mit Problem = Warnung 4, Quelle und Grund im Text', [$j['status'] ?? null, str_contains($j['result'] ?? '', 'esyoil 3000l (Zeitüberschreitung: das Portal antwortet nicht)')], [4, true]);
$j = $res($basis);
check('Healthcheck: alles gut = OK 5 mit Zahl der Abrufe und Version', [$j['status'] ?? null, $j['result'] ?? ''], [5, '2 Preisabruf(e) in Ordnung, Version ' . AppVersion::CURRENT]);
check('Healthcheck: ohne Logdatei kein logfile', isset($j['logfile']), false);
file_put_contents($hcDir . '/heizoel.log', "x\n");
check('Healthcheck: mit Logdatei der Pfad', $res($basis)['logfile'] ?? null, $hcDir . '/heizoel.log');
check('Healthcheck: Ausgabe ist genau eine JSON-Zeile', substr_count(rtrim($hc('check', $basis)[0], "\n"), "\n"), 0);

// ---------------------------------------------------------------- Weboberflaeche mit Attrappen der LoxBerry-Bibliotheken
// Rendert jeden Reiter (ohne echtes LoxBerry): findet undefinierte Variablen, Syntax- und Laufzeitfehler und prueft Menueleiste,
// Gateway-Abo und UDP-Port. Nicht pruefbar: das echte Aussehen in LoxBerry.
$uiDir = $dir . '/ui';
foreach (['config', 'log', 'data', 'sys', 'dev/run'] as $sub) {
    @mkdir("$uiDir/$sub", 0777, true);
}
@mkdir("$uiDir/sess", 0777, true);
$uiEnv = fn(array $env = []) => array_merge(getenv(), [
    'STUB_INDEX' => $root . '/heizoel2lox/webfrontend/htmlauth/index.php', 'STUB_BIN' => $root . '/heizoel2lox/bin', 'STUB_CONFIG' => "$uiDir/config",
    'STUB_LOG' => "$uiDir/log", 'STUB_DATA' => "$uiDir/data", 'STUB_SYSCONFIG' => "$uiDir/sys", 'HZL_DEV_DIR' => "$uiDir/dev",
    'HZL_DEV_ESY' => "http://127.0.0.1:$poPort/esy", 'HZL_DEV_H24DE' => "http://127.0.0.1:$poPort/h24de", 'HZL_DEV_H24AT' => "http://127.0.0.1:$poPort/h24at",
], $env);
$uiRun = function (string $tab, array $env = []) use ($php, $phpOpt, $root, $uiDir, $uiEnv): array {
    $cmd = array_merge([$php], $phpOpt, ['-d', 'display_errors=1', '-d', 'error_reporting=-1', '-d', 'include_path="' . $root . '/tests/stubs"', '-d', 'session.save_path="' . "$uiDir/sess" . '"', $root . '/tests/ui_page.php', $tab]);
    $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, $uiEnv($env));
    $out = (string)stream_get_contents($pipes[1]);
    $err = (string)stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($p);
    return [$out, $err];
};
$uiPage = fn(string $tab, array $env = []) => $uiRun($tab, $env);
$uiPost = fn(string $aktion, string $tab = 'test') => $uiRun($tab, ['STUB_POST_AKTION' => $aktion]);
$bad = fn(string $o, string $e) => (bool)preg_match('/(Warning|Notice|Fatal error|Deprecated|Parse error|Uncaught)/', $o . $e);
file_put_contents("$uiDir/sys/general.json", json_encode(['Mqtt' => ['Gatewayversion' => 2, 'Udpinport' => '12345']]));
file_put_contents("$uiDir/sys/subscriptions.json", json_encode(['Subscriptions' => [['Id' => 'shellies/#']]]));
file_put_contents("$uiDir/log/test.log", "2026-01-01 <INFO> Testzeile\n");
$uiConf = HeizoelConfig::defaults();
$uiConf['plz'] = '50667';
$uiConf['mengen'] = '3000, 1000';
$uiConf['quellen'] = ['esyoil' => true, 'heizoel24_de' => true, 'heizoel24_at' => false];
$uiConf['befehle'] = true;
$uiConf['mqtt']['passwort'] = 'brokerpasswort77';
Util::jsonSave("$uiDir/dev/heizoel.json", $uiConf);
$schreibeStatus = function (array $extra = []) use ($uiDir): void {
    $esy = HeizoelQuellen::auswerten('esyoil', 201, (string)json_encode(fixture('esyoil_3000')));
    $st = ['service' => 'running', 'time' => time(), 'ok' => 1, 'zaehler' => 5, 'ts' => time(), 'mqtt' => 1, 'mqtt_error' => '', 'version' => AppVersion::CURRENT, 'fehler' => '',
        'naechster_abruf' => time() + 600, 'dynamisch' => 2000,
        'quellen' => ['esyoil' => ['3000l' => ['ok' => true, 'fehler' => '', 'ts' => time() - 30, 'anzahl' => 6, 'angebote' => $esy['angebote']],
            'dynamisch' => ['ok' => false, 'fehler' => 'Zeitüberschreitung: das Portal antwortet nicht', 'ts' => 0, 'anzahl' => 0, 'angebote' => []]]]];
    file_put_contents("$uiDir/dev/run/status.json", json_encode($extra + $st));
};
$schreibeStatus();
foreach (['einstellungen', 'mqtt', 'loxone', 'preise', 'test', 'logs'] as $tab) {
    [$o, $e] = $uiPage($tab, ['STUB_UDP' => '12345']);
    check("UI $tab: ohne PHP-Warnungen und -Fehler", [$bad($o, $e), $e], [false, '']);
    check("UI $tab: Kopf und Fuss", str_contains($o, '<!--HEADER:') && str_contains($o, '<!--FOOTER-->'), true);
    preg_match('/<!--NAVBAR:(.*?)-->/', $o, $m);
    $nav = json_decode($m[1] ?? '[]', true) ?: [];
    check("UI $tab: Menueleiste mit 6 Eintraegen", count($nav), 6);
    check("UI $tab: genau ein aktiver Eintrag, und zwar dieser", [count(array_filter($nav, fn($n) => !empty($n['active']))), array_values(array_filter($nav, fn($n) => !empty($n['active'])))[0]['URL'] ?? null], [1, '?tab=' . $tab]);
    check("UI $tab: Design System (nojqm gesetzt, lb-content, kein jQuery-Mobile-Rest)", [str_contains($o, '<!--NOJQM:1-->'), str_contains($o, 'class="lb-content'), str_contains($o, 'data-role='), str_contains($o, 'data-ajax=')], [true, true, false, false]);
    check("UI $tab: kein Zugangsdatum im HTML", str_contains($o, 'brokerpasswort77'), false);
}
[$o] = $uiPage('einstellungen');
check('UI Einstellungen: Felder, Schalter und Speichern-Knopf im Design System', [str_contains($o, 'name="plz" value="50667"'), str_contains($o, 'name="mengen" value="3000, 1000"'), str_contains($o, 'name="intervall"'), str_contains($o, 'name="quellen[esyoil]" value="1" checked'),
    str_contains($o, 'name="quellen[heizoel24_at]" value="1">'), str_contains($o, 'name="befehle" value="1" checked'), str_contains($o, 'class="lb-toggle"'), str_contains($o, 'lb-btn lb-btn-primary')], [true, true, true, true, true, true, true, true]);
check('UI Einstellungen: EsyOil-Auswahl mit Standardwerten', [str_contains($o, '<option value="normal" selected>'), str_contains($o, '<option value="ec" selected>'), str_contains($o, '<option value="fortyMetre" selected>'), str_contains($o, 'name="entladestellen"')], [true, true, true, true]);
check('UI Einstellungen: Hinweise zu inoffiziellen Schnittstellen, Mindestabstand und gesperrten Befehlen', [str_contains($o, 'inoffizielle Schnittstellen'), str_contains($o, 'Mehr als alle 30 Minuten'), str_contains($o, 'Ab Werk gesperrt')], [true, true, true]);
Util::jsonSave("$uiDir/dev/heizoel.json", HeizoelConfig::defaults());
[$o] = $uiPage('einstellungen');
check('UI Einstellungen: ohne Postleitzahl eine Warnung', str_contains($o, 'Keine gültige Postleitzahl eingetragen'), true);
Util::jsonSave("$uiDir/dev/heizoel.json", $uiConf);
[$o] = $uiPage('loxone', ['STUB_UDP' => '12345']);
check('UI Loxone: Topics fuer Quellen und Mengen, Eingangsnamen, Bester, Status', [str_contains($o, 'heizoel/esyoil/3000l/preis_100l'), str_contains($o, 'heizoel_heizoel24_de_1000l_preis_gesamt'), str_contains($o, 'heizoel/bester/3000l/quelle'), str_contains($o, 'heizoel/status/zaehler'),
    str_contains($o, 'heizoel24_at/')], [true, true, true, true, false]);
check('UI Loxone: Befehle mit UDP-Port, Freigabe, Quittung, kein Neustart', [str_contains($o, '/dev/udp/&lt;LoxBerry-IP&gt;/12345'), str_contains($o, 'Freigegeben'), str_contains($o, 'heizoel/befehl/menge'), str_contains($o, 'heizoel/befehl/abruf'), str_contains($o, 'quittung'),
    str_contains($o, 'befehl/neustart')], [true, true, true, true, true, false]);
[$o] = $uiPage('mqtt', ['STUB_UDP' => '12345']);
check('UI mqtt: Gateway V2, Abo fehlt, mit Anleitung', str_contains($o, 'Gateway V2: Das Abo „heizoel/#“ fehlt'), true);
file_put_contents("$uiDir/sys/subscriptions.json", json_encode(['Subscriptions' => [['Id' => 'heizoel/#']]]));
[$o] = $uiPage('mqtt', ['STUB_UDP' => '12345']);
check('UI mqtt: Gateway V2, Abo eingetragen = gruenes Feld', str_contains($o, 'Gateway V2: eingetragen (heizoel/#)') && str_contains($o, 'gw-abo-ok') && !str_contains($o, 'gw-abo-fehler'), true);
check('UI mqtt: Dienst laeuft, Broker verbunden, Passwort nur als "(gesetzt)"', [str_contains($o, '<span class="ok">läuft</span> (Version ' . AppVersion::CURRENT . ')'), str_contains($o, '<span class="ok">verbunden</span>'), str_contains($o, 'placeholder="(gesetzt)"')], [true, true, true]);
$schreibeStatus();
[$o] = $uiPage('preise');
check('UI Preise: Angebotstabelle mit Haendler, Preis, Gesamtpreis, Lieferfrist und Bewertung', [str_contains($o, 'EsyOil (Vergleichsportal), 3000 Liter'), str_contains($o, 'Kann Mineral'), str_contains($o, '163,99 €'), str_contains($o, '4.919,82 €'), str_contains($o, '15 Tage'), str_contains($o, '98 %')], [true, true, true, true, true, true]);
check('UI Preise: Menge per Befehl mit Fehler der Quelle', [str_contains($o, 'Menge per Befehl (2000 l)'), str_contains($o, '<span class="fehler">Zeitüberschreitung: das Portal antwortet nicht</span>'), str_contains($o, 'noch kein erfolgreicher Abruf'), str_contains($o, 'Nächster Abruf:')], [true, true, true, true]);
check('UI Preise: Knopf Jetzt abrufen', str_contains($o, 'value="abrufen">Jetzt abrufen'), true);
$schreibeStatus(['time' => time() - 120]);
[$o] = $uiPage('preise');
check('UI Preise: Dienst laeuft nicht = Hinweis', str_contains($o, 'Der Dienst läuft nicht'), true);
$schreibeStatus();
@unlink("$uiDir/dev/run/abruf.flag");
$t0 = microtime(true);
[$o, $e] = $uiPost('abrufen');
$dauerAbruf = microtime(true) - $t0;
check('UI: Abruf ohne Antwort des Dienstes: Flag-Datei, wartet hoechstens 30 s, leitet zum Reiter Preise weiter', [$bad($o, $e), file_exists("$uiDir/dev/run/abruf.flag"), $dauerAbruf > 29 && $dauerAbruf < 35, trim($o)],
    [false, true, true, '<!--WEITER:preise-->']);
[$o] = $uiPage('preise', ['STUB_SITZUNG' => '1']);
check('UI: nach der Weiterleitung die Meldung "laeuft noch", beim Neuladen nicht mehr', [str_contains($o, 'Abruf läuft noch'), str_contains($uiPage('preise', ['STUB_SITZUNG' => '1'])[0], 'Abruf läuft noch')], [true, false]);
@unlink("$uiDir/dev/run/abruf.flag");
$schreibeStatus();                     // nach 30 s Warten ist der Status sonst zu alt („Dienst läuft nicht“)
$dienst = startProc([$php, __DIR__ . '/fake_dienst.php', "$uiDir/dev/run/abruf.flag", "$uiDir/dev/run/status.json"]);
$t0 = microtime(true);
[$o, $e] = $uiPost('abrufen', 'preise');
$dauerAbruf = microtime(true) - $t0;
stopProc($dienst);
[$o2] = $uiPage('preise', ['STUB_SITZUNG' => '1']);
check('UI: Abruf, den der Dienst ausfuehrt: wartet das Ende der neuen Runde ab (nicht den alten Stand), Meldung "Preise sind aktuell"', [$bad($o, $e), trim($o), str_contains($o2, 'Abruf ausgeführt, die Preise sind aktuell.'), file_exists("$uiDir/dev/run/abruf.flag"), $dauerAbruf > 2 && $dauerAbruf < 10],
    [false, '<!--WEITER:preise-->', true, false, true]);
$schreibeStatus(['time' => time() - 120]);
@unlink("$uiDir/dev/run/abruf.flag");
[$o] = $uiPost('abrufen');
[$o2] = $uiPage('preise', ['STUB_SITZUNG' => '1']);
check('UI: Abruf anfordern ohne laufenden Dienst = Fehlermeldung, keine Flag-Datei', [file_exists("$uiDir/dev/run/abruf.flag"), trim($o), str_contains($o2, 'Der Dienst läuft nicht. Er wird vom Wächter')], [false, '<!--WEITER:preise-->', true]);
$schreibeStatus();
Util::jsonSave("$uiDir/dev/heizoel.json", ['plz' => ''] + $uiConf);
[$o] = $uiPost('abrufen');
[$o2] = $uiPage('preise', ['STUB_SITZUNG' => '1']);
check('UI: Abruf mit unvollstaendigen Einstellungen = Fehlermeldung, keine Flag-Datei', [file_exists("$uiDir/dev/run/abruf.flag"), str_contains($o2, 'FEHLER') && str_contains($o2, 'Postleitzahl')], [false, true]);
[$o] = $uiPost('speichern', 'einstellungen');
[$o2] = $uiPage('einstellungen', ['STUB_SITZUNG' => '1']);
check('UI: Speichern leitet zum selben Reiter weiter und meldet es dort', [trim($o), str_contains($o2, 'Einstellungen gespeichert.')], ['<!--WEITER:einstellungen-->', true]);
Util::jsonSave("$uiDir/dev/heizoel.json", $uiConf);
[$o] = $uiPage('logs');
check('UI logs: zeigt die Logdatei', str_contains($o, 'Testzeile'), true);
$schreibeStatus();
if ($curlOk) {
    $poProc2 = startProc([$php, __DIR__ . '/fake_portale.php', (string)$poPort, $dir]);
    waitFor(fn() => @stream_socket_client("tcp://127.0.0.1:$poPort", $e, $es, 1) !== false, 8);
    @unlink($dir . '/portale.log');
    [$o, $e] = $uiPost('selbst');
    check('UI Test: Selbstpruefung ohne Warnungen, Einstellungen, PHP, Broker und Gateway-Abo vorhanden', [$bad($o, $e), str_contains($o, '<td>Einstellungen</td>'), str_contains($o, '<td>PHP</td>'), str_contains($o, '<td>Broker</td>'), str_contains($o, '<td>Gateway-Abo</td>'), str_contains($o, '<td>Dienst</td>')],
        [false, true, true, true, true, true]);
    check('UI Test: Selbstpruefung fragt jede aktive Quelle mit der ersten Menge ab und nennt den besten Preis', [str_contains($o, 'EsyOil (Vergleichsportal)'), str_contains($o, '6 Angebote für 3000 Liter, bester Preis 163,99 €'), str_contains($o, 'Heizöl24 Deutschland'), str_contains($o, '163,77 €'), substr_count($plog(), "\t3000\t50667\t")], [true, true, true, true, 2]);
    [$o] = $uiPost('selbst');
    check('UI Test: zweite Selbstpruefung binnen 30 Sekunden fragt die Portale nicht erneut', [str_contains($o, 'Bitte 30 Sekunden warten'), substr_count($plog(), "\t3000\t50667\t")], [true, 2]);
    stopProc($poProc2);
}


// ---------------------------------------------------------------- plugin.cfg, Installationsskripte, Bauen, ZIP
$pcfg = (string)file_get_contents($root . '/heizoel2lox/plugin.cfg');
check('plugin.cfg: Identitaet', [str_contains($pcfg, "NAME=Rico Tengler\nEMAIL=rico@cod-lan.de\n"), str_contains($pcfg, "NAME=heizoel2lox\nFOLDER=heizoel2lox\nTITLE=Heizoel2Lox\n"), str_contains($pcfg, 'VERSION=' . AppVersion::CURRENT . "\n")], [true, true, true]);
check('plugin.cfg: Autoupdate an, RELEASECFG auf raw.githubusercontent.com (main), PRERELEASECFG leer, WEBSITE',
    [str_contains($pcfg, "\nAUTOMATIC_UPDATES=true\n"), str_contains($pcfg, "\nRELEASECFG=https://raw.githubusercontent.com/ricten/Heizoel2Lox/main/release.cfg\n"), str_contains($pcfg, "\nPRERELEASECFG=\n"), str_contains($pcfg, "\nWEBSITE=https://github.com/ricten/Heizoel2Lox\n")], [true, true, true, true]);
check('plugin.cfg: Loglevel-Auswahl der Plugin-Verwaltung frei', str_contains($pcfg, "\nCUSTOM_LOGLEVELS=true\n"), true);
check('Plugin-Icons als PNG in allen vier Groessen, kein icon.svg, keine release.cfg im Plugin', [is_file($root . '/heizoel2lox/icons/icon_64.png') && is_file($root . '/heizoel2lox/icons/icon_128.png') && is_file($root . '/heizoel2lox/icons/icon_256.png') && is_file($root . '/heizoel2lox/icons/icon_512.png'),
    is_file($root . '/heizoel2lox/icons/icon.svg'), is_file($root . '/heizoel2lox/release.cfg')], [true, false, false]);
check('Abo-Datei: ein Topic je Zeile', file_get_contents($root . '/heizoel2lox/config/mqtt_subscriptions.cfg'), "heizoel/#\n");
$hart = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/heizoel2lox', FilesystemIterator::SKIP_DOTS)) as $f) {
    if (str_ends_with($f->getFilename(), '.png')) {
        continue;           // Bilddateien sind Binaerdaten (enthalten zufaellig CRLF-Bytes)
    }
    $t = (string)file_get_contents($f->getPathname());
    if (str_contains($t, '/opt/loxberry')) {
        $hart[] = $f->getFilename();
    }
    if (str_contains($t, "\r\n")) {
        $hart[] = 'CRLF:' . $f->getFilename();
    }
}
check('Keine festen /opt/loxberry-Pfade, nur LF-Zeilenenden im Plugin', $hart, []);
$typisiert = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/heizoel2lox', FilesystemIterator::SKIP_DOTS)) as $f) {
    if (str_ends_with($f->getFilename(), '.php') && preg_match('/\bconst\s+(string|int|array|float|bool)\s+[A-Z_]+\s*=/', (string)file_get_contents($f->getPathname()))) {
        $typisiert[] = $f->getFilename();
    }
}
check('Keine typisierten Klassenkonstanten (erst ab PHP 8.3, das Plugin laeuft ab PHP 7.4)', $typisiert, []);
$alles = '';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
    $p = $f->getPathname();
    if (str_contains($p, DIRECTORY_SEPARATOR . 'tmp' . DIRECTORY_SEPARATOR) || str_contains($p, DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR) || preg_match('/\.(png|zip)$/', $p)) {
        continue;
    }
    $alles .= (string)file_get_contents($p);
}
check('Repo: keine private IP-Adresse (nur 192.0.2.x und 127.0.0.1)', (bool)preg_match('/\b(192\.168|10\.\d+|172\.(1[6-9]|2\d|3[01]))\.\d+\.\d+\b/', $alles), false);

$bashOk = false;
$pr = @proc_open(['bash', '-c', 'command -v python3 >/dev/null 2>&1 || command -v python >/dev/null 2>&1'], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pp);
if (is_resource($pr)) {
    stream_get_contents($pp[1]);
    stream_get_contents($pp[2]);
    $bashOk = proc_close($pr) === 0;
}
if ($bashOk) {
    // build.sh in einer Kopie des Repos (sonst entstuende eine echte release.cfg bzw. ein ZIP im Repo)
    $rc = $dir . '/rc';
    $copy = function (string $from, string $to) use (&$copy): void {
        @mkdir($to, 0777, true);
        foreach (scandir($from) as $f) {
            if ($f === '.' || $f === '..') {
                continue;
            }
            is_dir("$from/$f") ? $copy("$from/$f", "$to/$f") : copy("$from/$f", "$to/$f");
        }
    };
    @mkdir("$rc/heizoel", 0777, true);
    copy($root . '/build.sh', "$rc/heizoel/build.sh");
    copy($root . '/CHANGELOG.md', "$rc/heizoel/CHANGELOG.md");
    $copy($root . '/heizoel2lox', "$rc/heizoel/heizoel2lox");
    $copy(dirname($root) . '/common', "$rc/common");
    $ver = AppVersion::CURRENT;
    $bs = function (string $arg = '') use ($rc): string {
        $cmd = $arg !== '' ? ['bash', 'build.sh', $arg] : ['bash', 'build.sh'];
        $p = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, "$rc/heizoel");
        $o = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        proc_close($p);
        return $o;
    };
    $bs();
    check('build.sh: baut beide ZIPs (mit und ohne Version), ohne release.cfg zu schreiben', [file_exists("$rc/heizoel/heizoel2lox-$ver.zip"), file_exists("$rc/heizoel/heizoel2lox.zip"), file_exists("$rc/heizoel/release.cfg")], [true, true, false]);
    check('build.sh: die beiden ZIPs sind gleich', md5_file("$rc/heizoel/heizoel2lox-$ver.zip"), md5_file("$rc/heizoel/heizoel2lox.zip"));
    $bs('release-cfg');
    $cfgtxt = (string)@file_get_contents("$rc/heizoel/release.cfg");
    check('build.sh release-cfg: Version, ZIP-Link des Release-Anhangs, Info-Link, LF', [str_contains($cfgtxt, "[AUTOUPDATE]\n"), str_contains($cfgtxt, "\nVERSION=$ver\n"),
        str_contains($cfgtxt, "\nARCHIVEURL=https://github.com/ricten/Heizoel2Lox/releases/download/v$ver/heizoel2lox-$ver.zip\n"), str_contains($cfgtxt, "\nINFOURL=https://github.com/ricten/Heizoel2Lox/releases/tag/v$ver\n"), str_contains($cfgtxt, "\r")], [true, true, true, true, false]);
    $zp = proc_open(['bash', '-c', 'P=$(command -v python3 || command -v python); "$P" -c "import sys,zipfile;z=zipfile.ZipFile(sys.argv[1]);print(chr(10).join(z.namelist()));print(chr(0));print(sum(1 for n in z.namelist() if b\'brokerpasswort77\' in z.read(n)))" "$1"', 'x', "$rc/heizoel/heizoel2lox-$ver.zip"],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $zpp);
    $zout = str_replace("\r\n", "\n", stream_get_contents($zpp[1]));
    stream_get_contents($zpp[2]);
    proc_close($zp);
    [$zl, $zs] = array_pad(explode("\n\0\n", $zout, 2), 2, '');
    $namen = explode("\n", $zl);
    check('ZIP: plugin.cfg zuerst, Dienst, Healthcheck, gemeinsame Klassen, Weboberflaeche, Installationspruefung', [$namen[0] ?? '', in_array('bin/heizoeld.php', $namen, true), in_array('bin/healthcheck', $namen, true), in_array('bin/lib/MqttClient.php', $namen, true),
        in_array('bin/lib/GatewayInfo.php', $namen, true), in_array('webfrontend/htmlauth/index.php', $namen, true), in_array('uninstall/uninstall', $namen, true), in_array('preinstall.sh', $namen, true)], ['plugin.cfg', true, true, true, true, true, true, true]);
    check('ZIP: keine release.cfg, vier PNG-Icons und kein icon.svg, keine Tests, keine Fixtures', [in_array('release.cfg', $namen, true), count(array_filter($namen, fn($n) => preg_match('#^icons/icon_(64|128|256|512)\.png$#', $n))), in_array('icons/icon.svg', $namen, true),
        count(array_filter($namen, fn($n) => str_contains($n, 'tests/') || str_contains($n, 'fixtures')))], [false, 4, false, 0]);
    check('ZIP: keine Zugangsdaten in den Dateien', trim($zs), '0');
    file_put_contents("$rc/heizoel/release.cfg", str_replace("VERSION=$ver", 'VERSION=0.0.1', $cfgtxt));
    check('build.sh: abweichende release.cfg nur als Hinweis (kein Fehler)', str_contains($bs(), 'Hinweis: release.cfg zeigt auf 0.0.1'), true);
} else {
    echo "Hinweis: bash/python fehlen, build.sh-Tests uebersprungen\n";
}

echo "\n$count Pruefungen, $fails Fehler\n";
exit($fails ? 1 : 0);
