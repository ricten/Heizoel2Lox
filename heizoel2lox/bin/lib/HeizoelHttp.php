<?php
/**
 * HTTP-Client (curl) fuer die Preisportale. HTTPS wird gegen die Zertifikate des Systems geprueft.
 * Eigene Zeitgrenzen, damit ein haengendes Portal den Dienst nicht lange blockiert.
 */
final class HeizoelHttp
{
    private const MAX_BYTES = 4194304;

    /** Browser-aehnliche Kennung brauchen die Portale nicht; das Plugin meldet sich ehrlich. */
    public static function userAgent(): string
    {
        return 'Heizoel2Lox/' . AppVersion::CURRENT . ' (LoxBerry-Plugin; +https://github.com/ricten/Heizoel2Lox)';
    }

    /**
     * POST mit JSON-Koerper.
     * @param list<string> $kopfzeilen zusaetzliche Kopfzeilen ("Name: Wert")
     * @return array{status:int,body:string,error:string}  status 0 = keine Antwort (error nennt den Grund)
     */
    public static function postJson(string $url, string $json, array $kopfzeilen = [], float $verbindungsZeit = 8.0, float $zeit = 25.0): array
    {
        if (!function_exists('curl_init')) {
            return ['status' => 0, 'body' => '', 'error' => 'Die PHP-Erweiterung curl fehlt'];
        }
        $ch = curl_init($url);
        $body = '';
        $zuGross = false;
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json', 'Accept: application/json'], $kopfzeilen),
            CURLOPT_USERAGENT => self::userAgent(),
            CURLOPT_CONNECTTIMEOUT_MS => (int)($verbindungsZeit * 1000),
            CURLOPT_TIMEOUT_MS => (int)($zeit * 1000),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_ENCODING => '',                     // gzip/deflate annehmen
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => function ($ch, string $teil) use (&$body, &$zuGross): int {
                $body .= $teil;
                if (strlen($body) > self::MAX_BYTES) {
                    $zuGross = true;
                    return 0;                           // Abbruch
                }
                return strlen($teil);
            },
        ]);
        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $msg = curl_error($ch);
        if ($zuGross) {
            return ['status' => 0, 'body' => '', 'error' => 'Antwort zu groß'];
        }
        if ($ok === false && $status === 0) {
            return ['status' => 0, 'body' => '', 'error' => self::fehlertext($errno, $msg)];
        }
        return ['status' => $status, 'body' => $body, 'error' => ''];
    }

    private static function fehlertext(int $errno, string $msg): string
    {
        // libcurl-Fehlernummern: 28 Zeitueberschreitung, 6 Name nicht aufloesbar, 7 keine Verbindung, 35/51/58/59/60/77/82/83 TLS und Zertifikat
        if ($errno === 28) {
            return 'Zeitüberschreitung: das Portal antwortet nicht';
        }
        if ($errno === 6) {
            return 'Der Name des Portals lässt sich nicht auflösen (Internet und DNS des LoxBerry prüfen)';
        }
        if ($errno === 7) {
            return 'Verbindung zum Portal nicht möglich (Internet prüfen)';
        }
        if (in_array($errno, [35, 51, 58, 59, 60, 77, 82, 83], true)) {
            return 'TLS-Verbindung zum Portal fehlgeschlagen (Zertifikat oder Systemzeit prüfen)';
        }
        return 'Verbindung zum Portal fehlgeschlagen' . ($msg !== '' ? ' (' . preg_replace('/[^ -~]/', '', $msg) . ')' : '');
    }
}
