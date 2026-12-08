<?php
/**
 * Holt die Preise aller aktiven Quellen und Mengen in festem Takt, jeweils eine Anfrage nach der anderen mit Pause dazwischen,
 * und macht daraus die MQTT-Werte. Der Dienst bleibt dabei ansprechbar (tick() erledigt hoechstens eine Anfrage).
 *
 * Fehlerverhalten: Schlaegt eine Anfrage fehl, bleiben die letzten Werte stehen, <quelle>/<menge>/ok wird 0, status/ok wird 0, und die Anfrage wird
 * nach 5, 10, 20 ... Minuten (hoechstens im Abstand des Intervalls) wiederholt. Das Lebenszeichen laeuft immer weiter.
 */
final class HeizoelSammler
{
    private const PAUSE = 2.0;             // Sekunden zwischen zwei Anfragen
    private const REFRESH = 300;           // alle Werte alle 5 Minuten erneut senden
    private const WIEDERHOLUNG = 300;      // erste Wiederholung nach einem Fehler (Sekunden), danach verdoppelt
    private const ABRUF_SPERRE = 300;      // Befehl "abruf": hoechstens alle 5 Minuten

    private array $cfg = [];
    private ?int $dynamisch = null;
    /** @var list<array{0:string,1:string}> Auftraege [quelle, mengeKey] */
    private array $auftraege = [];
    /** @var array<string,array> Ergebnis je "quelle|mengeKey" */
    private array $ergebnis = [];
    /** @var array<string,array{0:int,1:int}> naechste Wiederholung nach Fehler: [Zeitpunkt, Zahl der Fehlversuche] */
    private array $wiederholung = [];
    private int $naechsteRunde = 0;
    private int $rundeBeginn = 0;           // Beginn der letzten Runde (Weboberflaeche wartet darauf)
    private float $frei = 0.0;
    private array $sent = [];
    private array $acks = [];
    /** @var list<array{0:string,1:string}> Befehle, deren Ergebnis noch aussteht: [befehl, auftragsArt] */
    private array $wartend = [];
    private int $letzterAbruf = 0;
    private int $letzteMenge = 0;
    private bool $konfigGeaendert = true;
    private string $signatur = '';

    private Logger $log;
    private ?string $dynamischDatei;

    public function __construct(Logger $log, ?string $dynamischDatei = null)
    {
        $this->log = $log;
        $this->dynamischDatei = $dynamischDatei;
        if ($dynamischDatei !== null) {
            $d = Util::jsonLoad($dynamischDatei);
            $m = (int)($d['menge'] ?? 0);
            $this->dynamisch = $m >= HeizoelConfig::MENGE_MIN && $m <= HeizoelConfig::MENGE_MAX ? $m : null;
        }
    }

    public function configure(array $cfg): void
    {
        $sig = json_encode([$cfg['plz'], $cfg['mengen'], $cfg['quellen'], $cfg['entladestellen'], $cfg['esy']]);
        if ($sig !== $this->signatur) {          // Eingaben geaendert: sofort neu abfragen, alte Ergebnisse verwerfen
            $this->signatur = (string)$sig;
            $this->ergebnis = [];
            $this->wiederholung = [];
            $this->auftraege = [];
            $this->naechsteRunde = 0;
            $this->konfigGeaendert = true;
        }
        $this->cfg = $cfg;
    }

    /** Zeitmassstab: 1 im Betrieb; in Tests (HZL_DEV_SEKUNDEN gesetzt) zaehlt eine "Minute" nur eine Sekunde. */
    private function skala(): float
    {
        return getenv('HZL_DEV_DIR') && getenv('HZL_DEV_SEKUNDEN') ? 1 / 60 : 1.0;
    }

    /** Intervall in Sekunden. */
    private function intervallSek(): int
    {
        return max(1, (int)round((int)$this->cfg['intervall'] * 60 * $this->skala()));
    }

    /** Alle Auftraege einer Runde. @return list<array{0:string,1:string}> */
    private function runde(bool $nurDynamisch = false): array
    {
        $out = [];
        $mengen = array_map(fn($m) => HeizoelConfig::mengeKey($m), HeizoelConfig::mengenListe($this->cfg['mengen']));
        if ($this->dynamisch !== null) {
            $mengen[] = 'dynamisch';
        }
        foreach (HeizoelConfig::aktiveQuellen($this->cfg) as $q) {
            foreach ($mengen as $m) {
                if ($nurDynamisch && $m !== 'dynamisch') {
                    continue;
                }
                $out[] = [$q, $m];
            }
        }
        return $out;
    }

    private function liter(string $mengeKey): int
    {
        return $mengeKey === 'dynamisch' ? (int)$this->dynamisch : (int)rtrim($mengeKey, 'l');
    }

    /** Jetzt neue Runde starten (z. B. per Befehl oder Weboberflaeche). */
    public function abrufErzwingen(): void
    {
        $this->naechsteRunde = 0;
    }

    public function tick(int $now): void
    {
        if (HeizoelConfig::problem($this->cfg) !== '') {
            return;
        }
        $jetzt = microtime(true);
        if (!$this->auftraege) {
            if ($now >= $this->naechsteRunde) {
                $this->auftraege = $this->runde();
                $this->naechsteRunde = $now + $this->intervallSek();
                $this->rundeBeginn = $now;
                $this->konfigGeaendert = false;
            } else {
                foreach ($this->wiederholung as $key => [$wann]) {       // fehlgeschlagene Anfrage wiederholen
                    if ($now >= $wann) {
                        [$q, $m] = explode('|', $key, 2);
                        $this->auftraege[] = [$q, $m];
                        unset($this->wiederholung[$key]);
                        break;
                    }
                }
            }
        }
        if ($this->auftraege && $jetzt >= $this->frei) {
            [$q, $m] = array_shift($this->auftraege);
            $this->abfragen($q, $m, $now);
            $this->frei = microtime(true) + ($this->skala() < 1 ? 0.2 : self::PAUSE);
            if (!$this->auftraege) {
                $this->befehleAbschliessen();
            }
        }
    }

    private function abfragen(string $q, string $m, int $now): void
    {
        $liter = $this->liter($m);
        $key = $q . '|' . $m;
        if ($liter < HeizoelConfig::MENGE_MIN) {
            return;
        }
        $r = HeizoelQuellen::abfragen($q, (string)$this->cfg['plz'], $liter, $this->cfg);
        if ($r['ok']) {
            $b = $r['angebote'][0];
            $this->ergebnis[$key] = ['ok' => true, 'fehler' => '', 'ts' => $now, 'angebote' => $r['angebote']];
            $this->log->info(sprintf('%s %s: %d Angebote, bester Preis %.2f Euro je 100 Liter (%s)', $q, $m, count($r['angebote']), $b['preis_100l'], $b['anbieter']));
            unset($this->wiederholung[$key]);
            return;
        }
        $alt = $this->ergebnis[$key] ?? [];
        $this->ergebnis[$key] = ['ok' => false, 'fehler' => $r['fehler'], 'ts' => (int)($alt['ts'] ?? 0), 'angebote' => $alt['angebote'] ?? [], 'art' => $r['art']];
        $n = ($this->wiederholung[$key][1] ?? 0) + 1;
        $basis = (int)round(($r['art'] === 'zu_viele' ? self::WIEDERHOLUNG * 4 : self::WIEDERHOLUNG) * $this->skala());
        $warte = max(1, (int)min($this->intervallSek(), $basis * (2 ** min(6, $n - 1))));
        $this->wiederholung[$key] = [$now + $warte, $n];
        $this->log->warn("$q $m: {$r['fehler']} Neuer Versuch in " . ($warte >= 60 ? intdiv($warte, 60) . ' Minuten' : $warte . ' Sekunden') . '.', 'fehler-' . $key);
    }

    // ------------------------------------------------------------------ Befehle

    /** @return string erste Quittung ("angenommen" oder "abgelehnt: ...") */
    public function befehl(string $befehl, string $wert, int $now): string
    {
        if (empty($this->cfg['befehle'])) {
            return 'abgelehnt: Befehle sind gesperrt (im Plugin unter Einstellungen freigeben)';
        }
        $wert = trim($wert);
        if ($befehl === 'abruf') {
            if ($wert !== '1') {
                return 'abgelehnt: ungültiger Wert (1 erwartet)';
            }
            if ($now - $this->letzterAbruf < (int)round(self::ABRUF_SPERRE * $this->skala())) {
                return 'abgelehnt: zu schnell (höchstens alle 5 Minuten)';
            }
            if (HeizoelConfig::problem($this->cfg) !== '') {
                return 'abgelehnt: ' . HeizoelConfig::problem($this->cfg);
            }
            $this->letzterAbruf = $now;
            $this->abrufErzwingen();
            $this->wartend[] = ['abruf', 'alle'];
            return 'angenommen';
        }
        if ($befehl === 'menge') {
            if (!preg_match('/^\d{1,6}$/', $wert) || (int)$wert < HeizoelConfig::MENGE_MIN || (int)$wert > HeizoelConfig::MENGE_MAX) {
                return 'abgelehnt: ungültige Menge (' . HeizoelConfig::MENGE_MIN . ' bis ' . HeizoelConfig::MENGE_MAX . ' Liter)';
            }
            if (HeizoelConfig::problem($this->cfg) !== '') {
                return 'abgelehnt: ' . HeizoelConfig::problem($this->cfg);
            }
            if ($now - $this->letzteMenge < (int)round(30 * $this->skala())) {
                return 'abgelehnt: zu schnell (höchstens alle 30 Sekunden)';
            }
            $this->letzteMenge = $now;
            $this->dynamisch = (int)$wert;
            if ($this->dynamischDatei !== null) {
                Util::jsonSave($this->dynamischDatei, ['menge' => $this->dynamisch]);
            }
            foreach (array_keys($this->ergebnis) as $k) {            // alte dynamische Ergebnisse gelten nicht mehr
                if (str_ends_with($k, '|dynamisch')) {
                    unset($this->ergebnis[$k]);
                }
            }
            foreach (HeizoelConfig::aktiveQuellen($this->cfg) as $q) {
                $this->auftraege[] = [$q, 'dynamisch'];
            }
            $this->wartend[] = ['menge', 'dynamisch'];
            return 'angenommen';
        }
        return 'abgelehnt: unbekannter Befehl';
    }

    private function befehleAbschliessen(): void
    {
        foreach ($this->wartend as [$befehl, $art]) {
            $fehler = [];
            foreach ($this->ergebnis as $k => $e) {
                if (!$e['ok'] && ($art === 'alle' || str_ends_with($k, '|dynamisch'))) {
                    $fehler[] = $e['fehler'];
                }
            }
            $this->acks[] = [$befehl, $fehler ? 'abgelehnt: ' . $fehler[0] : 'ausgefuehrt'];
        }
        $this->wartend = [];
    }

    /** @return list<array{0:string,1:string}> [befehl, text] */
    public function takeAcks(): array
    {
        $a = $this->acks;
        $this->acks = [];
        return $a;
    }

    // ------------------------------------------------------------------ Werte

    /** Beste Angebote je Menge ueber alle Quellen. @return array<string,array> */
    private function beste(): array
    {
        $out = [];
        foreach ($this->ergebnis as $key => $e) {
            if (empty($e['angebote'])) {
                continue;
            }
            [$q, $m] = explode('|', $key, 2);
            $b = $e['angebote'][0];
            $b['quelle'] = $q;
            if (!isset($out[$m]) || $b['preis_100l'] < $out[$m]['preis_100l']
                || ($b['preis_100l'] === $out[$m]['preis_100l'] && ($b['lieferfrist_tage'] ?? 9999) < ($out[$m]['lieferfrist_tage'] ?? 9999))) {
                $out[$m] = $b;
            }
        }
        return $out;
    }

    private static function zahl(float $v): string
    {
        return rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.');
    }

    /** Alle aktuellen Topics (voller Pfad) mit Werten. @return array<string,string> */
    public function werte(): array
    {
        $t = [];
        foreach ($this->ergebnis as $key => $e) {
            [$q, $m] = explode('|', $key, 2);
            $basis = "heizoel/$q/$m";
            $t["$basis/ok"] = $e['ok'] ? '1' : '0';
            if (empty($e['angebote'])) {
                continue;
            }
            $pr = array_column($e['angebote'], 'preis_100l');
            $b = $e['angebote'][0];
            $t["$basis/preis_100l"] = self::zahl($b['preis_100l']);
            if ($b['gesamt'] !== null) {
                $t["$basis/preis_gesamt"] = self::zahl($b['gesamt']);
            }
            $t["$basis/anbieter"] = (string)$b['anbieter'];
            if ($b['lieferfrist_tage'] !== null) {
                $t["$basis/lieferfrist_tage"] = (string)$b['lieferfrist_tage'];
            }
            if ($b['bewertung_prozent'] !== null) {
                $t["$basis/bewertung_prozent"] = self::zahl($b['bewertung_prozent']);
            }
            $t["$basis/angebote"] = (string)count($e['angebote']);
            $t["$basis/preis_mittel_100l"] = self::zahl(array_sum($pr) / count($pr));
            $t["$basis/preis_max_100l"] = self::zahl(max($pr));
            if (!empty($e['ts'])) {
                $t["$basis/abruf_ts"] = (string)$e['ts'];
            }
        }
        foreach ($this->beste() as $m => $b) {
            $basis = "heizoel/bester/$m";
            $t["$basis/preis_100l"] = self::zahl($b['preis_100l']);
            if ($b['gesamt'] !== null) {
                $t["$basis/preis_gesamt"] = self::zahl($b['gesamt']);
            }
            $t["$basis/anbieter"] = (string)$b['anbieter'];
            $t["$basis/quelle"] = (string)$b['quelle'];
            if ($b['lieferfrist_tage'] !== null) {
                $t["$basis/lieferfrist_tage"] = (string)$b['lieferfrist_tage'];
            }
        }
        if ($this->dynamisch !== null) {
            $t['heizoel/dynamisch/menge_l'] = (string)$this->dynamisch;
        }
        return $t;
    }

    /** Geaenderte Werte (und alle 5 Minuten alle) senden. @return int Zahl der gesendeten Topics */
    public function veroeffentlichen(MqttClient $out, int $now): int
    {
        $n = 0;
        foreach ($this->werte() as $key => $v) {
            if (!isset($this->sent[$key]) || $this->sent[$key][0] !== $v || $now - $this->sent[$key][1] >= self::REFRESH) {
                if ($out->publish($key, $v)) {
                    $this->sent[$key] = [$v, $now];
                    $n++;
                }
            }
        }
        return $n;
    }

    /** Beim neuen Verbinden zum Broker alle Werte erneut senden. */
    public function vergesseGesendet(): void
    {
        $this->sent = [];
    }

    // ------------------------------------------------------------------ Zustand

    /**
     * Zustand fuer status.json, Healthcheck und die Weboberflaeche.
     * ok = alle bisher abgefragten Quellen/Mengen waren beim letzten Abruf in Ordnung (noch nicht abgefragte zaehlen nicht); ohne gueltige Einstellungen 0.
     * offen = Anfragen, die noch ausstehen (0 = keine Runde läuft); runde_beginn = Beginn der letzten Runde.
     * @return array{ok:bool,error:string,quellen:array,naechster_abruf:int,dynamisch:?int,offen:int,runde_beginn:int}
     */
    public function status(int $now): array
    {
        $problem = HeizoelConfig::problem($this->cfg);
        $quellen = [];
        $fehler = [];
        foreach ($this->ergebnis as $key => $e) {
            [$q, $m] = explode('|', $key, 2);
            $quellen[$q][$m] = [
                'ok' => $e['ok'], 'fehler' => $e['fehler'], 'ts' => (int)$e['ts'], 'anzahl' => count($e['angebote']),
                'angebote' => array_slice($e['angebote'], 0, 10),
            ];
            if (!$e['ok']) {
                $fehler[] = "$q $m: " . $e['fehler'];
            }
        }
        $error = $problem !== '' ? $problem : ($fehler ? $fehler[0] : '');
        return ['ok' => $problem === '' && !$fehler, 'error' => $error, 'quellen' => $quellen,
            'naechster_abruf' => $problem === '' ? $this->naechsteRunde : 0, 'dynamisch' => $this->dynamisch, 'offen' => count($this->auftraege), 'runde_beginn' => $this->rundeBeginn];
    }
}
