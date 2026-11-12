<?php
require_once __DIR__ . '/../../common/php/Util.php';    // Rueckfaelle fuer PHP 7.4 (str_contains usw.)
/**
 * Fake-Preisportale fuer die Tests: ein kleiner HTTP-Server (ohne TLS) auf 127.0.0.1.
 * Aufruf: php fake_portale.php <port> <verzeichnis>     (schreibt <verzeichnis>/portale.log, liest <verzeichnis>/portale.ctl)
 * Pfade: POST /esy (EsyOil, Antwort aus fixtures/esyoil_3000.json), POST /h24de und /h24at (Heizoel24, fixtures/heizoel24_3000.json)
 * Steuerung (JSON in portale.ctl, wird bei der naechsten Anfrage gelesen und geloescht):
 *   {"modus":"422","pfad":"/esy","anfragen":1}   die naechsten n Anfragen an den Pfad mit HTTP-Status beantworten (422, 429, 500, 'html', 'leer', 'stumm')
 *   {"preis_faktor":0.9}                        alle Preise mit einem Faktor multiplizieren (Aenderung der Marktpreise)
 *   {"langsam":3}                                jede Antwort um n Sekunden verzoegern
 * Das Protokoll enthaelt je Anfrage: Pfad, Menge, PLZ, User-Agent (nie mehr).
 */
$port = (int)($argv[1] ?? 0);
$dir = $argv[2] ?? sys_get_temp_dir();
$fix = __DIR__ . '/fixtures';
$logf = "$dir/portale.log";
$ctlf = "$dir/portale.ctl";
$srv = @stream_socket_server("tcp://127.0.0.1:$port", $errno, $errstr);
if (!$srv) {
    fwrite(STDERR, "kein Server: $errstr\n");
    exit(1);
}
$esy = json_decode((string)file_get_contents("$fix/esyoil_3000.json"), true);
$h24 = json_decode((string)file_get_contents("$fix/heizoel24_3000.json"), true);
$modus = [];       // pfad => [modus, rest]
$faktor = 1.0;
$langsam = 0;

function logline(string $f, string $s): void
{
    file_put_contents($f, $s . "\n", FILE_APPEND);
}

while (true) {
    $c = @stream_socket_accept($srv, 1);
    if (!$c) {
        continue;
    }
    stream_set_timeout($c, 5);
    $kopf = '';
    while (!str_contains($kopf, "\r\n\r\n") && !feof($c) && strlen($kopf) < 65536) {
        $d = fread($c, 8192);
        if ($d === '' || $d === false) {
            break;
        }
        $kopf .= $d;
    }
    $p = strpos($kopf, "\r\n\r\n");
    if ($p === false) {
        fclose($c);
        continue;
    }
    $head = substr($kopf, 0, $p);
    $body = substr($kopf, $p + 4);
    $cl = preg_match('/Content-Length:\s*(\d+)/i', $head, $m) ? (int)$m[1] : 0;
    while (strlen($body) < $cl && !feof($c)) {
        $d = fread($c, 8192);
        if ($d === '' || $d === false) {
            break;
        }
        $body .= $d;
    }
    if (is_file($ctlf)) {
        $s = json_decode((string)file_get_contents($ctlf), true);
        @unlink($ctlf);
        if (is_array($s)) {
            if (isset($s['modus'])) {
                $modus[(string)($s['pfad'] ?? '/esy')] = [(string)$s['modus'], (int)($s['anfragen'] ?? 1)];
            }
            if (isset($s['preis_faktor'])) {
                $faktor = (float)$s['preis_faktor'];
            }
            if (isset($s['langsam'])) {
                $langsam = (int)$s['langsam'];
            }
        }
    }
    $zeile = explode("\r\n", $head)[0];
    $pfad = preg_match('#^POST (\S+)#', $zeile, $m) ? $m[1] : '';
    $ua = preg_match('/^User-Agent:\s*(.*)$/mi', $head, $m) ? trim($m[1]) : '';
    $j = json_decode($body, true);
    $menge = is_array($j) ? (int)($j['amount'] ?? $j['Amount'] ?? 0) : 0;
    $plz = is_array($j) ? (string)($j['zipcode'] ?? $j['ZipCode'] ?? '') : '';
    logline($logf, "$pfad\t$menge\t$plz\t$ua");
    if ($langsam > 0) {
        sleep($langsam);
    }
    if (!empty($modus[$pfad]) && $modus[$pfad][1] > 0) {
        $m2 = $modus[$pfad][0];
        $modus[$pfad][1]--;
        if ($m2 === 'stumm') {
            fclose($c);
            continue;
        }
        if ($m2 === 'html') {
            $t = '<html><body>Wartung</body></html>';
            fwrite($c, "HTTP/1.1 200 OK\r\nContent-Type: text/html\r\nContent-Length: " . strlen($t) . "\r\nConnection: close\r\n\r\n" . $t);
        } elseif ($m2 === 'leer') {
            $t = $pfad === '/esy' ? '{"data":[]}' : '{"Items":[]}';
            fwrite($c, "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nContent-Length: " . strlen($t) . "\r\nConnection: close\r\n\r\n" . $t);
        } else {
            $t = '{"message":["Fehler"]}';
            fwrite($c, "HTTP/1.1 $m2 X\r\nContent-Type: application/json\r\nContent-Length: " . strlen($t) . "\r\nConnection: close\r\n\r\n" . $t);
        }
        fclose($c);
        continue;
    }
    if ($pfad === '/esy') {
        $d = $esy;
        foreach ($d['data'] as &$o) {
            $o['pricing']['_100L']['brutto'] = round($o['pricing']['_100L']['brutto'] * $faktor, 2);
            $o['pricing']['total']['brutto'] = round($o['pricing']['total']['brutto'] * $faktor * max(1, $menge) / 3000, 2);
        }
        unset($o);
        $out = json_encode($d);
        $status = '201 Created';
    } elseif ($pfad === '/h24de' || $pfad === '/h24at') {
        $d = $h24;
        foreach ($d['Items'] as &$o) {
            $o['UnitPrice'] = round($o['UnitPrice'] * $faktor * ($pfad === '/h24at' ? 1.02 : 1.0), 4);
            $o['TotalPrice'] = round($o['UnitPrice'] * max(1, $menge) / 100, 2);
        }
        unset($o);
        $out = json_encode($d);
        $status = '200 OK';
    } else {
        $out = '{}';
        $status = '404 Not Found';
    }
    fwrite($c, "HTTP/1.1 $status\r\nContent-Type: application/json\r\nContent-Length: " . strlen($out) . "\r\nConnection: close\r\n\r\n" . $out);
    fclose($c);
}
