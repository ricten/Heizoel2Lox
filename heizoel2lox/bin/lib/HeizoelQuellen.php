<?php
/**
 * Preisquellen: baut die Anfragen an EsyOil und Heizoel24 und wertet die Antworten aus.
 *
 * Beides sind die oeffentlichen Preisrechner der Portale (inoffizielle Schnittstellen, ohne Anmeldung und ohne Schluessel). Sie koennen sich
 * jederzeit aendern; das Plugin meldet das als Fehler der Quelle. Der Preis ist immer brutto (mit Mehrwertsteuer) in Euro.
 * Normalisiertes Angebot: anbieter, preis_100l (Euro je 100 Liter), gesamt (Euro fuer die ganze Menge), lieferfrist_tage, bewertung_prozent (0-100).
 */
final class HeizoelQuellen
{
    public const ESY_URL = 'https://backbone.esyoil.com/heating-oil-calculator/v1/calculate';
    public const H24_URL_DE = 'https://www.heizoel24.de/api/kalkulation/berechnen';
    public const H24_URL_AT = 'https://www.heizoel24.at/api/kalkulation/berechnen';
    public const MAX_ANGEBOTE = 50;

    /** Adresse der Quelle; in der Entwicklung (HZL_DEV_DIR) per HZL_DEV_ESY, HZL_DEV_H24DE, HZL_DEV_H24AT umlenkbar. */
    public static function url(string $quelle): string
    {
        $dev = getenv('HZL_DEV_DIR') ? [
            'esyoil' => getenv('HZL_DEV_ESY'), 'heizoel24_de' => getenv('HZL_DEV_H24DE'), 'heizoel24_at' => getenv('HZL_DEV_H24AT'),
        ] : [];
        if (!empty($dev[$quelle])) {
            return (string)$dev[$quelle];
        }
        return match ($quelle) {
            'esyoil' => self::ESY_URL,
            'heizoel24_de' => self::H24_URL_DE,
            'heizoel24_at' => self::H24_URL_AT,
            default => '',
        };
    }

    /**
     * Anfragekoerper (JSON) fuer eine Quelle.
     * @param array $cfg Konfiguration (HeizoelConfig)
     */
    public static function koerper(string $quelle, string $plz, int $menge, array $cfg): string
    {
        if ($quelle === 'esyoil') {
            $e = $cfg['esy'];
            return (string)json_encode([
                'zipcode' => $plz, 'amount' => $menge, 'unloading_points' => (int)$cfg['entladestellen'],
                'payment_type' => $e['zahlung'], 'prod' => $e['sorte'], 'hose' => $e['schlauch'],
                'short_vehicle' => $e['tankwagen'], 'deliveryTimes' => $e['lieferzeit'],
            ]);
        }
        // Heizoel24: der Rechner verlangt die Liste der Auswahlfelder der Seite; hier die Standardauswahl (alle Lieferfristen, ganztaegig, bis 40 m, mit Haenger)
        $p = fn(?string $key, int $id, string $name, ?string $kurz = null, ?string $anzeige = null, ?string $rechner = null, bool $icon = false): array => [
            'Key' => $key, 'Id' => $id, 'Modifier' => -1, 'Name' => $name, 'ShortName' => $kurz, 'DisplayName' => $anzeige, 'CalculatorName' => $rechner,
            'SubText' => null, 'HasSpecialView' => false, 'IsUpselling' => false, 'BlackList' => [], 'Selected' => true, 'HasSubItems' => false, 'UseIcon' => $icon,
        ];
        $at = $quelle === 'heizoel24_at';
        return (string)json_encode([
            'ZipCode' => $plz, 'Amount' => $menge, 'Stations' => (int)$cfg['entladestellen'],
            'Parameters' => [
                $p('MaxDelivery', 5, 'maximal', null, 'max. Lieferfrist', 'siehe Angebot'),
                $p(null, 24, 'ganztägig möglich (7-18 Uhr)'),
                $p(null, -2, 'alle'),
                $p(null, 11, 'mit Hänger', 'groß', 'TKW mit Hänger', 'mit Hänger', true),
                $p(null, 9, 'bis 40m', '40m'),
            ],
            'CountryId' => $at ? 2 : 1,
            'Product' => ['Id' => $at ? 6 : 1, 'ClimateNeutral' => false],
            'Cn' => false, 'Ap' => false, 'AppointmentPlus' => false, 'Ordering' => 0, 'UpsellCount' => 0,
        ], JSON_UNESCAPED_UNICODE);
    }

    /** Text fuer Anbieter und Namen: ohne Steuerzeichen, Leerzeichen gekuerzt, begrenzt. */
    public static function text($s, int $max = 60): string
    {
        $s = trim((string)preg_replace('/\s+/u', ' ', (string)preg_replace('/[\x00-\x1f\x7f]/', ' ', (string)$s)));
        return mb_substr($s, 0, $max);
    }

    private static function zahl($v): ?float
    {
        return is_int($v) || is_float($v) || (is_string($v) && is_numeric($v)) ? (float)$v : null;
    }

    /**
     * Antwort einer Quelle auswerten.
     * @return array{ok:bool,fehler:string,art:string,angebote:list<array>}  art: '' | 'keine_angebote' | 'zu_viele' | 'server' | 'antwort' | 'abgelehnt'
     */
    public static function auswerten(string $quelle, int $status, string $body): array
    {
        $fehl = fn(string $art, string $text): array => ['ok' => false, 'fehler' => $text, 'art' => $art, 'angebote' => []];
        if ($status === 422 || $status === 400) {
            return $fehl('keine_angebote', 'Das Portal hat für diese Angaben keine Angebote (Postleitzahl, Menge und Lieferoptionen prüfen; EsyOil braucht mindestens etwa 500 Liter).');
        }
        if ($status === 429) {
            return $fehl('zu_viele', 'Das Portal meldet zu viele Anfragen (HTTP 429). Das Plugin wartet länger.');
        }
        if ($status >= 500) {
            return $fehl('server', 'Das Portal meldet einen Serverfehler (HTTP ' . $status . '). Das Plugin versucht es später erneut.');
        }
        if ($status < 200 || $status >= 300) {
            return $fehl('abgelehnt', 'Das Portal hat die Anfrage abgelehnt (HTTP ' . $status . '). Möglicherweise hat sich die Schnittstelle geändert.');
        }
        $j = json_decode($body, true);
        if (!is_array($j)) {
            return $fehl('antwort', 'Unverständliche Antwort des Portals (kein JSON). Möglicherweise hat sich die Schnittstelle geändert.');
        }
        $liste = $quelle === 'esyoil' ? self::esyAngebote($j) : self::h24Angebote($j);
        if ($liste === null) {
            return $fehl('antwort', 'Die Antwort des Portals hat ein unbekanntes Format. Möglicherweise hat sich die Schnittstelle geändert.');
        }
        if (!$liste) {
            return $fehl('keine_angebote', 'Das Portal hat für diese Angaben keine Angebote (Postleitzahl, Menge und Lieferoptionen prüfen).');
        }
        usort($liste, fn($a, $b) => [$a['preis_100l'], $a['lieferfrist_tage'] ?? 9999, $a['anbieter']] <=> [$b['preis_100l'], $b['lieferfrist_tage'] ?? 9999, $b['anbieter']]);
        return ['ok' => true, 'fehler' => '', 'art' => '', 'angebote' => array_slice($liste, 0, self::MAX_ANGEBOTE)];
    }

    /** @return list<array>|null null = unbekanntes Format */
    private static function esyAngebote(array $j): ?array
    {
        if (!isset($j['data']) || !is_array($j['data'])) {
            return null;
        }
        $out = [];
        foreach ($j['data'] as $o) {
            if (!is_array($o)) {
                continue;
            }
            $p100 = self::zahl($o['pricing']['_100L']['brutto'] ?? null);
            $ges = self::zahl($o['pricing']['total']['brutto'] ?? null);
            if ($p100 === null || $p100 <= 0) {
                continue;
            }
            $d = $o['dealer'] ?? [];
            $bew = self::zahl($d['rating']['averageRating'] ?? null);
            $tage = self::zahl($o['delivery']['durationDays'] ?? null);
            $out[] = [
                'anbieter' => self::text($d['name'] ?? ($d['shortName'] ?? '')),
                'preis_100l' => round($p100, 2),
                'gesamt' => $ges !== null ? round($ges, 2) : null,
                'lieferfrist_tage' => $tage !== null ? (int)$tage : null,
                'bewertung_prozent' => $bew !== null && $bew > 0 ? round(min(5.0, $bew) * 20, 1) : null,
            ];
        }
        return $out;
    }

    /** @return list<array>|null null = unbekanntes Format */
    private static function h24Angebote(array $j): ?array
    {
        if (!isset($j['Items']) || !is_array($j['Items'])) {
            return null;
        }
        $out = [];
        foreach ($j['Items'] as $o) {
            if (!is_array($o)) {
                continue;
            }
            $p100 = self::zahl($o['UnitPrice'] ?? null);
            $ges = self::zahl($o['TotalPrice'] ?? null);
            if ($p100 === null || $p100 <= 0) {
                continue;
            }
            $bew = self::zahl($o['Rating'] ?? null);
            $tage = self::zahl($o['DeliveryPeriodDays'] ?? null);
            $out[] = [
                'anbieter' => self::text($o['Name'] ?? ''),
                'preis_100l' => round($p100, 2),
                'gesamt' => $ges !== null ? round($ges, 2) : null,
                'lieferfrist_tage' => $tage !== null && $tage > 0 ? (int)$tage : null,
                'bewertung_prozent' => $bew !== null && $bew > 0 ? round(min(100.0, $bew), 1) : null,
            ];
        }
        return $out;
    }

    /** Eine Anfrage senden und auswerten. @return array{ok:bool,fehler:string,art:string,angebote:list<array>} */
    public static function abfragen(string $quelle, string $plz, int $menge, array $cfg): array
    {
        $r = HeizoelHttp::postJson(self::url($quelle), self::koerper($quelle, $plz, $menge, $cfg));
        if ($r['status'] === 0) {
            return ['ok' => false, 'fehler' => $r['error'], 'art' => 'verbindung', 'angebote' => []];
        }
        return self::auswerten($quelle, $r['status'], $r['body']);
    }
}
