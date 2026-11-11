<?php
/**
 * Konfiguration des Plugins (heizoel.json, Rechte 0600).
 * Enthaelt nur das Passwort eines eigenen MQTT-Brokers als Geheimnis: nie anzeigen, nie loggen, nie per MQTT senden.
 */
final class HeizoelConfig
{
    /** Preisquellen (Kennung = Topic-Name). */
    public const QUELLEN = [
        'esyoil' => 'EsyOil (Vergleichsportal)',
        'heizoel24_de' => 'Heizöl24 Deutschland',
        'heizoel24_at' => 'Heizöl24 Österreich',
    ];
    public const INTERVALL_MIN = 30;       // Minuten; die Quellen sind oeffentliche Portale, nicht haeufiger abfragen
    public const INTERVALL_MAX = 1440;
    public const INTERVALL_STD = 60;
    public const MENGE_MIN = 500;          // Liter (EsyOil liefert darunter keine Angebote)
    public const MENGE_MAX = 30000;
    public const MENGEN_MAX = 6;           // so viele Mengen je Abruf (jede Menge ist eine Anfrage je Quelle)

    public const ESY_SORTE = [
        'normal' => 'Normal (schwefelarm)', 'premium' => 'Premium (schwefelarm)', 'climateNeutralNormal' => 'Klimaneutral Normal',
        'climateNeutralPremium' => 'Klimaneutral Premium', 'bio10' => 'Bio 10', 'bio15' => 'Bio 15', 'bio10Premium' => 'Bio 10 Premium',
    ];
    public const ESY_ZAHLUNG = [
        'ec' => 'EC-Karte', 'cash' => 'Barzahlung', 'guaranteedPayment' => 'Ratenkauf', 'invoice' => 'Rechnung',
        'directDebit' => 'Lastschrift', 'inAdvance' => 'Vorkasse',
    ];
    public const ESY_LIEFERZEIT = [
        'normal' => 'ohne Wunsch', 'weekTimeOne' => '7:00 – 12:00 Uhr', 'weekTimeTwo' => '12:00 – 17:00 Uhr',
        'twoWorkingDays' => '2 Wochentage (Express)', 'threeFiveDays' => '3 – 5 Wochentage', 'fiveTenDays' => '6 – 10 Wochentage',
    ];
    public const ESY_SCHLAUCH = ['fortyMetre' => '40 Meter', 'sixtyMetre' => '60 Meter', 'eightyMetre' => '80 Meter'];
    public const ESY_TANKWAGEN = ['withTrailer' => 'mit Anhänger möglich', 'withoutTrailer' => 'ohne Anhänger'];

    public static function defaults(): array
    {
        return [
            'plz' => '',
            'mengen' => '3000',                  // Liter, mehrere mit Komma
            'intervall' => self::INTERVALL_STD,  // Minuten
            'quellen' => ['esyoil' => true, 'heizoel24_de' => false, 'heizoel24_at' => false],
            'entladestellen' => 1,
            'esy' => ['sorte' => 'normal', 'zahlung' => 'ec', 'lieferzeit' => 'normal', 'schlauch' => 'fortyMetre', 'tankwagen' => 'withTrailer'],
            'befehle' => false,                  // Befehle aus Loxone (ab Werk gesperrt)
            'mqtt' => ['eigener_broker' => false, 'host' => '', 'port' => 1883, 'benutzer' => '', 'passwort' => ''],
        ];
    }

    /** Postleitzahl: 4 oder 5 Ziffern (Deutschland 5, Oesterreich 4); sonst leer. */
    public static function cleanPlz($p): string
    {
        $p = preg_replace('/\s+/', '', (string)$p);
        return preg_match('/^\d{4,5}$/', (string)$p) ? (string)$p : '';
    }

    private static function wahl($v, array $erlaubt, string $std): string
    {
        $v = trim((string)$v);
        return isset($erlaubt[$v]) ? $v : $std;
    }

    private static function bereich($v, int $min, int $max, int $std): int
    {
        $v = (int)$v;
        return $v === 0 ? $std : max($min, min($max, $v));
    }

    /**
     * Mengen aus dem Eingabefeld: "1000, 3000" -> [1000, 3000]. Ungueltige und doppelte Werte entfallen, hoechstens MENGEN_MAX.
     * @return list<int>
     */
    public static function mengenListe(string $text): array
    {
        $out = [];
        foreach (preg_split('/[\s,;]+/', trim($text)) ?: [] as $t) {
            if (!preg_match('/^\d{1,6}$/', $t)) {
                continue;
            }
            $m = (int)$t;
            if ($m >= self::MENGE_MIN && $m <= self::MENGE_MAX && !in_array($m, $out, true)) {
                $out[] = $m;
            }
            if (count($out) >= self::MENGEN_MAX) {
                break;
            }
        }
        return $out;
    }

    /** Eingabefeld sauber zusammensetzen ("3000, 1000"). */
    public static function cleanMengen($text): string
    {
        return implode(', ', self::mengenListe((string)$text));
    }

    /** Menge als Teil des Topics: 3000 -> "3000l". */
    public static function mengeKey(int $liter): string
    {
        return $liter . 'l';
    }

    public static function load(string $file): array
    {
        $def = self::defaults();
        $c = Util::jsonLoad($file);
        $out = array_merge($def, $c);
        $out['plz'] = self::cleanPlz($out['plz']);
        $out['mengen'] = self::cleanMengen($out['mengen']);
        $out['intervall'] = self::bereich($out['intervall'], getenv('HZL_DEV_DIR') ? 1 : self::INTERVALL_MIN, self::INTERVALL_MAX, self::INTERVALL_STD);
        $q = [];
        foreach (array_keys(self::QUELLEN) as $k) {
            $q[$k] = !empty(is_array($c['quellen'] ?? null) ? $c['quellen'][$k] ?? $def['quellen'][$k] : $def['quellen'][$k]);
        }
        $out['quellen'] = $q;
        $out['entladestellen'] = self::bereich($out['entladestellen'], 1, 9, 1);
        $e = array_merge($def['esy'], is_array($c['esy'] ?? null) ? $c['esy'] : []);
        $out['esy'] = [
            'sorte' => self::wahl($e['sorte'], self::ESY_SORTE, 'normal'),
            'zahlung' => self::wahl($e['zahlung'], self::ESY_ZAHLUNG, 'ec'),
            'lieferzeit' => self::wahl($e['lieferzeit'], self::ESY_LIEFERZEIT, 'normal'),
            'schlauch' => self::wahl($e['schlauch'], self::ESY_SCHLAUCH, 'fortyMetre'),
            'tankwagen' => self::wahl($e['tankwagen'], self::ESY_TANKWAGEN, 'withTrailer'),
        ];
        $out['befehle'] = !empty($out['befehle']);
        $out['mqtt'] = array_merge($def['mqtt'], is_array($c['mqtt'] ?? null) ? $c['mqtt'] : []);
        return $out;
    }

    /** Eingaben der Weboberflaeche pruefen und mit der bisherigen Konfiguration zusammenfuehren. */
    public static function fromPost(array $old, array $post): array
    {
        $new = $old;
        // Jeder Reiter sendet nur seine Abschnitte; fehlende bleiben unveraendert.
        if (isset($post['plz'])) {
            $new['plz'] = self::cleanPlz($post['plz']);
            $new['mengen'] = self::cleanMengen($post['mengen'] ?? '');
            $new['intervall'] = self::bereich($post['intervall'] ?? self::INTERVALL_STD, getenv('HZL_DEV_DIR') ? 1 : self::INTERVALL_MIN, self::INTERVALL_MAX, self::INTERVALL_STD);
            $q = is_array($post['quellen'] ?? null) ? $post['quellen'] : [];
            foreach (array_keys(self::QUELLEN) as $k) {
                $new['quellen'][$k] = !empty($q[$k]);
            }
            $new['entladestellen'] = self::bereich($post['entladestellen'] ?? 1, 1, 9, 1);
            $e = is_array($post['esy'] ?? null) ? $post['esy'] : [];
            $new['esy'] = [
                'sorte' => self::wahl($e['sorte'] ?? '', self::ESY_SORTE, 'normal'),
                'zahlung' => self::wahl($e['zahlung'] ?? '', self::ESY_ZAHLUNG, 'ec'),
                'lieferzeit' => self::wahl($e['lieferzeit'] ?? '', self::ESY_LIEFERZEIT, 'normal'),
                'schlauch' => self::wahl($e['schlauch'] ?? '', self::ESY_SCHLAUCH, 'fortyMetre'),
                'tankwagen' => self::wahl($e['tankwagen'] ?? '', self::ESY_TANKWAGEN, 'withTrailer'),
            ];
            $new['befehle'] = !empty($post['befehle']);
        }
        if (is_array($post['mqtt'] ?? null)) {
            $m = $post['mqtt'];
            $mpw = (string)($m['passwort'] ?? '');
            $new['mqtt'] = [
                'eigener_broker' => !empty($m['eigener_broker']),
                'host' => (string)preg_replace('/[^A-Za-z0-9_.:-]/', '', trim((string)($m['host'] ?? ''))),
                'port' => max(1, min(65535, (int)($m['port'] ?? 1883))),
                'benutzer' => trim((string)($m['benutzer'] ?? '')),
                'passwort' => $mpw !== '' ? $mpw : (string)$old['mqtt']['passwort'],
            ];
        }
        return $new;
    }

    /** Aktivierte Quellen (Kennungen). @return list<string> */
    public static function aktiveQuellen(array $cfg): array
    {
        return array_values(array_filter(array_keys(self::QUELLEN), fn($k) => !empty($cfg['quellen'][$k])));
    }

    /**
     * Eigener MQTT-Broker aus der Konfiguration (statt dem LoxBerry-Broker).
     * @return array{0:string,1:int,2:string,3:string}|null  [host, port, user, pass]; null = LoxBerry-Broker verwenden
     */
    public static function ownBroker(array $cfg): ?array
    {
        $m = $cfg['mqtt'];
        if (empty($m['eigener_broker']) || trim((string)$m['host']) === '') {
            return null;
        }
        return [trim((string)$m['host']), (int)$m['port'] > 0 ? (int)$m['port'] : 1883, (string)$m['benutzer'], (string)$m['passwort']];
    }

    /** Alle Geheimnisse der Konfiguration (fuer die Maskierung im Log). @return list<string> */
    public static function secrets(array $cfg): array
    {
        return array_values(array_filter([(string)$cfg['mqtt']['passwort']], fn($x) => strlen($x) >= 4));
    }

    /** Pruefung der Einstellungen: Text des Problems oder leer. */
    public static function problem(array $cfg): string
    {
        if ($cfg['plz'] === '') {
            return 'Keine gültige Postleitzahl eingetragen (4 oder 5 Ziffern).';
        }
        if (!self::aktiveQuellen($cfg)) {
            return 'Keine Preisquelle aktiviert.';
        }
        if (!self::mengenListe($cfg['mengen'])) {
            return 'Keine gültige Menge eingetragen (' . self::MENGE_MIN . ' bis ' . self::MENGE_MAX . ' Liter).';
        }
        return '';
    }
}
