<?php
// Weboberflaeche Heizoel2Lox: Einstellungen · MQTT · Einbindung in Loxone · Preise · Test · Logdateien
// Achtung: LBWeb::lbheader() und mqtt_connectiondetails() ueberschreiben die globale Variable $cfg -> eigene Konfiguration heisst $hcfg.

require_once 'loxberry_system.php';
require_once 'loxberry_web.php';
require_once 'loxberry_io.php';
require_once LBPBINDIR . '/lib/bootstrap.php';

session_start();
if (empty($_SESSION['hzl_token'])) {
    $_SESSION['hzl_token'] = bin2hex(random_bytes(16));
}
$token = $_SESSION['hzl_token'];

function h($s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** Schalter im Stil des LoxBerry Design Systems (Checkbox mit lb-toggle); $text darf feste HTML-Auszeichnung enthalten. */
function schalter(string $name, bool $an, string $text = ''): string
{
    return '<label class="lb-toggle"><input type="checkbox" name="' . h($name) . '" value="1"' . ($an ? ' checked' : '') . '><span class="lb-toggle-slider"></span></label>'
        . ($text !== '' ? ' <span class="hzl-schalter-text">' . $text . '</span>' : '');
}

/** Auswahlfeld aus einer Liste [Wert => Text]. */
function auswahl(string $name, array $liste, string $aktuell): string
{
    $o = '<select class="lb-select" name="' . h($name) . '">';
    foreach ($liste as $k => $t) {
        $o .= '<option value="' . h($k) . '"' . ((string)$k === $aktuell ? ' selected' : '') . '>' . h($t) . '</option>';
    }
    return $o . '</select>';
}

/** Preis in Euro, deutsch. */
function euro($v): string
{
    return $v === null ? '-' : number_format((float)$v, 2, ',', '.') . ' €';
}

$paths = Paths::detect();
$hcfg = HeizoelConfig::load($paths->config);
$tab = $_GET['tab'] ?? 'einstellungen';
if (!in_array($tab, ['einstellungen', 'mqtt', 'loxone', 'preise', 'test', 'logs'], true)) {
    $tab = 'einstellungen';
}
// Meldungen der letzten Aktion (nach der Weiterleitung aus der Sitzung)
$meldungen = isset($_SESSION['hzl_meldungen']) && is_array($_SESSION['hzl_meldungen']) ? $_SESSION['hzl_meldungen'] : [];
unset($_SESSION['hzl_meldungen']);

/**
 * Nach einer Aktion auf einen Reiter weiterleiten (Post/Redirect/Get): Neuladen zeigt dann den aktuellen Stand,
 * statt das Formular noch einmal zu senden. Die Meldungen stehen bis zum nächsten Aufruf in der Sitzung.
 */
function weiterleiten(string $tab, array $meldungen): void
{
    $_SESSION['hzl_meldungen'] = $meldungen;
    session_write_close();
    header('Location: ?tab=' . rawurlencode($tab), true, 303);
    echo '<!--WEITER:' . h($tab) . '-->';
    exit;
}

/**
 * Hat der Dienst seit $start eine ganze Abrufrunde beendet? Ja, wenn er die Anforderung abgeholt hat, die letzte Runde
 * frühestens bei der Anforderung begonnen hat und keine Anfrage mehr aussteht.
 */
function abrufFertig(Paths $paths, int $start): bool
{
    clearstatcache();
    if (is_file($paths->abrufFile())) {
        return false;
    }
    $s = Util::jsonLoad($paths->statusFile());
    return (int)($s['runde_beginn'] ?? 0) >= $start && (int)($s['offen'] ?? 1) === 0;
}

// ------------------------------------------------------------ Aktionen
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($token, (string)($_POST['token'] ?? ''))) {
        http_response_code(403);
        exit('Ungueltiges Formular-Token, Seite neu laden.');
    }
    $aktion = (string)($_POST['aktion'] ?? '');
    $meldungen = [];
    if ($aktion === 'speichern') {
        $neu = HeizoelConfig::fromPost($hcfg, $_POST);
        if (Util::jsonSave($paths->config, $neu)) {
            $meldungen[] = 'Einstellungen gespeichert.';
        } else {
            $meldungen[] = 'FEHLER: Einstellungen konnten nicht gespeichert werden.';
        }
        weiterleiten($tab, $meldungen);
    } elseif ($aktion === 'neustart') {
        exec(escapeshellarg(LBPBINDIR . '/stop.sh') . ' 2>&1');
        exec(escapeshellarg(LBPBINDIR . '/start.sh') . ' 2>&1');
        weiterleiten($tab, ['Dienst neu gestartet.']);
    } elseif ($aktion === 'abrufen') {
        $s = Util::jsonLoad($paths->statusFile());
        if (HeizoelConfig::problem($hcfg) !== '') {
            $meldungen[] = 'FEHLER: ' . HeizoelConfig::problem($hcfg);
        } elseif (isset($s['time']) && time() - (int)$s['time'] <= 10) {
            $start = time();
            if (@file_put_contents($paths->abrufFile(), (string)$start) !== false) {
                // auf die Abrufrunde des Dienstes warten (eine Anfrage nach der anderen mit Pause, höchstens 30 s), dann die Preise zeigen
                $bis = microtime(true) + 30;
                $fertig = false;
                while (!$fertig && microtime(true) < $bis) {
                    usleep(500000);
                    $fertig = abrufFertig($paths, $start);
                }
                $meldungen[] = $fertig ? 'Abruf ausgeführt, die Preise sind aktuell.'
                    : 'Abruf läuft noch (eine Anfrage nach der anderen mit Pause). Die Preise erscheinen in Kürze (Seite neu laden).';
            } else {
                $meldungen[] = 'FEHLER: Der Abruf konnte nicht angefordert werden.';
            }
        } else {
            $meldungen[] = 'FEHLER: Der Dienst läuft nicht. Er wird vom Wächter spätestens nach einer Minute gestartet; „Dienst neu starten“ geht auch sofort.';
        }
        weiterleiten('preise', $meldungen);
    }
}

$status = Util::jsonLoad($paths->statusFile());
$alter = isset($status['time']) ? time() - (int)$status['time'] : null;
$laeuft = $alter !== null && $alter <= 10;
$basis = '?tab=';

$tabs = ['einstellungen' => 'Einstellungen', 'mqtt' => 'MQTT', 'loxone' => 'Einbindung in Loxone', 'preise' => 'Preise', 'test' => 'Test', 'logs' => 'Logdateien'];
// Menüleiste der LoxBerry-Oberfläche: $navbar muss vor lbheader() definiert sein
$navbar = [];
$nr = 10;
foreach ($tabs as $k => $t) {
    $navbar[$nr] = ['Name' => $t, 'URL' => $basis . $k] + ($tab === $k ? ['active' => true] : []);
    $nr += 10;
}
// UDP-Port des Gateways für Befehle aus Loxone (einstellbar, steht in den MQTT-Verbindungsdaten)
$udp = GatewayInfo::udpPort(function_exists('mqtt_connectiondetails') ? mqtt_connectiondetails() : null, GatewayInfo::general());

// 4. Parameter true: LoxBerry Design System (lb-*-Klassen) statt jQuery Mobile
LBWeb::lbheader('Heizoel2Lox ' . AppVersion::CURRENT, '', '', true);
?>
<style>
 .hzl pre { background:var(--lb-gray-100,#f4f4f4); color:var(--lb-text,#222); padding:8px; overflow:auto; max-height:420px; border-radius:var(--lb-radius-sm,4px); }
 .hzl .ok { color:var(--lb-success,#2a8a2a); font-weight:bold; } .hzl .fehler { color:var(--lb-danger,#c0392b); font-weight:bold; }
 .hzl .hinweis { color:var(--lb-text-muted,#666); font-size:90%; }
 .hzl .lb-card { margin:12px 0; padding:4px 16px 12px 16px; }
 .hzl .hzl-opt { margin:6px 0; display:flex; align-items:flex-start; gap:8px; }
 .hzl .hzl-opt .lb-toggle { flex:none; }
 .hzl .lb-table td .lb-input, .hzl .lb-table td .lb-select { width:auto; max-width:100%; }
 .hzl .hzl-schmal { width:90px !important; } .hzl .hzl-mittel { width:200px !important; }
 .hzl .hzl-rechts { text-align:right; white-space:nowrap; }
</style>
<div class="lb-content hzl">
<?php foreach ($meldungen as $m) { echo '<div class="lb-callout' . (str_starts_with($m, 'FEHLER') ? ' lb-callout-warning' : '') . '"><span class="' . (str_starts_with($m, 'FEHLER') ? 'fehler' : 'ok') . '">' . h($m) . '</span></div>'; } ?>

<?php if ($tab === 'einstellungen') {
    $problem = HeizoelConfig::problem($hcfg);
    ?>
<form method="post" action="<?= $basis ?>einstellungen">
<input type="hidden" name="token" value="<?= h($token) ?>">

<?php if ($problem !== '') { ?><div class="lb-callout lb-callout-warning"><span class="fehler"><?= h($problem) ?></span> Ohne vollständige Einstellungen fragt das Plugin keine Preise ab.</div><?php } ?>

<div class="lb-card">
<h3>Wo und wie viel</h3>
<div class="lb-form-row"><label class="lb-form-label" for="plz">Postleitzahl der Lieferadresse</label>
<div class="lb-form-field"><input class="lb-input hzl-schmal" type="text" id="plz" name="plz" value="<?= h($hcfg['plz']) ?>" maxlength="5" inputmode="numeric" placeholder="12345"></div></div>
<div class="lb-form-row"><label class="lb-form-label" for="mengen">Menge in Litern (mehrere mit Komma, <?= HeizoelConfig::MENGE_MIN ?> bis <?= HeizoelConfig::MENGE_MAX ?>, höchstens <?= HeizoelConfig::MENGEN_MAX ?>)</label>
<div class="lb-form-field"><input class="lb-input hzl-mittel" type="text" id="mengen" name="mengen" value="<?= h($hcfg['mengen']) ?>" placeholder="3000, 1000"></div></div>
<div class="lb-form-row"><label class="lb-form-label" for="entladestellen">Entladestellen (Tanks, die an einer Adresse befüllt werden)</label>
<div class="lb-form-field"><?= auswahl('entladestellen', array_combine(range(1, 9), range(1, 9)), (string)$hcfg['entladestellen']) ?></div></div>
<div class="lb-form-row"><label class="lb-form-label" for="intervall">Preise abfragen alle … Minuten (<?= HeizoelConfig::INTERVALL_MIN ?>–<?= HeizoelConfig::INTERVALL_MAX ?>)</label>
<div class="lb-form-field"><input class="lb-input hzl-schmal" type="number" id="intervall" name="intervall" min="<?= HeizoelConfig::INTERVALL_MIN ?>" max="<?= HeizoelConfig::INTERVALL_MAX ?>" value="<?= (int)$hcfg['intervall'] ?>"></div></div>
<p class="hinweis">Jede Menge ist eine Anfrage je Quelle und Abruf. Die Heizölpreise ändern sich nur wenige Male am Tag; ein Abruf pro Stunde genügt. Mehr als alle 30 Minuten fragt das Plugin nicht ab, um die Portale nicht zu belasten.</p>
</div>

<div class="lb-card">
<h3>Quellen</h3>
<?php foreach (HeizoelConfig::QUELLEN as $k => $t) { ?>
<div class="hzl-opt"><?= schalter('quellen[' . $k . ']', !empty($hcfg['quellen'][$k]), h($t)) ?></div>
<?php } ?>
<p class="hinweis">EsyOil vergleicht viele Händler und nutzt alle Auswahlfelder unten. Heizöl24 nutzt nur Postleitzahl, Menge und Entladestellen (Standardlieferung, Standard-Heizöl).
Beides sind die öffentlichen Preisrechner der Portale, <b>inoffizielle Schnittstellen ohne Anmeldung</b>: sie können sich ändern oder die Abfragen begrenzen. Das Plugin ist nicht von EsyOil oder Heizöl24. Angezeigt werden Bruttopreise in Euro.</p>
</div>

<div class="lb-card">
<h3>Angaben für EsyOil</h3>
<div class="lb-table-scroll"><table class="lb-table">
<tr><th>Sorte</th><td><?= auswahl('esy[sorte]', HeizoelConfig::ESY_SORTE, $hcfg['esy']['sorte']) ?></td>
<th>Zahlungsart</th><td><?= auswahl('esy[zahlung]', HeizoelConfig::ESY_ZAHLUNG, $hcfg['esy']['zahlung']) ?></td></tr>
<tr><th>Liefertermin</th><td><?= auswahl('esy[lieferzeit]', HeizoelConfig::ESY_LIEFERZEIT, $hcfg['esy']['lieferzeit']) ?></td>
<th>Schlauchlänge</th><td><?= auswahl('esy[schlauch]', HeizoelConfig::ESY_SCHLAUCH, $hcfg['esy']['schlauch']) ?></td></tr>
<tr><th>Tankwagen</th><td><?= auswahl('esy[tankwagen]', HeizoelConfig::ESY_TANKWAGEN, $hcfg['esy']['tankwagen']) ?></td><td></td><td></td></tr>
</table></div>
</div>

<div class="lb-card">
<h3>Befehle aus Loxone</h3>
<div class="hzl-opt"><?= schalter('befehle', !empty($hcfg['befehle']), 'Befehle freigeben (<code>menge</code> und <code>abruf</code>)') ?></div>
<p class="hinweis">Ab Werk gesperrt. Mit <code>menge</code> fragt das Plugin zusätzlich den Preis für eine beliebige Menge ab (z. B. aus einem Tankinhalt in Loxone berechnet), mit <code>abruf</code> sofort alle Preise. Die Befehle ändern nichts an einem Gerät; sie lösen nur Preisabfragen aus (höchstens alle 5 Minuten bzw. 30 Sekunden).</p>
</div>

<p><button class="lb-btn lb-btn-primary" type="submit" name="aktion" value="speichern">Speichern</button></p>
</form>

<?php } elseif ($tab === 'mqtt') {
    $own = HeizoelConfig::ownBroker($hcfg);
    $d = $own !== null ? ['brokerhost' => $own[0], 'brokerport' => $own[1]] : (function_exists('mqtt_connectiondetails') ? mqtt_connectiondetails() : []);
    $gw = GatewayInfo::subscription('heizoel/#', GatewayInfo::general());
    ?>
<h3>MQTT</h3>
<div class="lb-table-scroll"><table class="lb-table">
<tr><th><?= $own !== null ? 'Broker (eigener, aus den Plugin-Einstellungen)' : 'Broker (aus der LoxBerry-Konfiguration)' ?></th><td><?= h(($d['brokerhost'] ?? '?') . ':' . ($d['brokerport'] ?? '?')) ?></td></tr>
<tr><th>Gateway-Abo</th><td><?= GatewayInfo::feldHtml($gw, 'heizoel/#') ?></td></tr>
<tr><th>Dienst</th><td><?= $laeuft ? '<span class="ok">läuft</span> (Version ' . h($status['version'] ?? '?') . ')' : '<span class="fehler">läuft nicht</span> (der Wächter startet ihn spätestens nach einer Minute)' ?></td></tr>
<tr><th>Broker-Verbindung des Dienstes</th><td><?= !empty($status['mqtt']) ? '<span class="ok">verbunden</span>' : '<span class="fehler">getrennt</span> ' . h($status['mqtt_error'] ?? '') ?></td></tr>
<tr><th>status/ok</th><td><?= isset($status['ok']) ? (int)$status['ok'] : '-' ?></td></tr>
<tr><th>status/zaehler</th><td><?= isset($status['zaehler']) ? (int)$status['zaehler'] : '-' ?></td></tr>
<tr><th>status/ts</th><td><?= !empty($status['ts']) ? h(date('d.m.Y H:i:s', (int)$status['ts'])) : '-' ?></td></tr>
</table></div>
<form method="post" action="<?= $basis ?>mqtt">
<input type="hidden" name="token" value="<?= h($token) ?>">
<h3>MQTT-Broker</h3>
<?php $mq = $hcfg['mqtt']; ?>
<div class="hzl-opt"><?= schalter('mqtt[eigener_broker]', !empty($mq['eigener_broker']), 'Eigenen MQTT-Broker verwenden (statt dem Broker des LoxBerry)') ?></div>
<div class="lb-table-scroll"><table class="lb-table">
<tr><th>Host/IP</th><td><input class="lb-input" type="text" name="mqtt[host]" value="<?= h($mq['host']) ?>"></td>
<th>Port</th><td><input class="lb-input hzl-schmal" type="number" name="mqtt[port]" value="<?= (int)$mq['port'] ?>"></td></tr>
<tr><th>Benutzer</th><td><input class="lb-input hzl-mittel" type="text" name="mqtt[benutzer]" value="<?= h($mq['benutzer']) ?>" autocomplete="off"></td>
<th>Passwort</th><td><input class="lb-input hzl-mittel" type="password" name="mqtt[passwort]" value="" autocomplete="new-password" placeholder="<?= $mq['passwort'] !== '' ? '(gesetzt)' : '' ?>"></td></tr>
</table></div>
<p class="hinweis">Ohne Haken verwendet das Plugin den MQTT-Broker aus der LoxBerry-Konfiguration (empfohlen, Zugangsdaten verwaltet LoxBerry). Mit eigenem Broker erreichen die Werte den Miniserver nur, wenn das MQTT-Gateway diesen Broker abonniert. Ein leeres Passwortfeld behält das gespeicherte Passwort.</p>
<p><button class="lb-btn lb-btn-primary" type="submit" name="aktion" value="speichern">Speichern</button></p>
</form>

<?php } elseif ($tab === 'loxone') {
    $mengenKeys = array_map(fn($m) => HeizoelConfig::mengeKey($m), HeizoelConfig::mengenListe($hcfg['mengen'])) ?: ['3000l'];
    $quellenKeys = HeizoelConfig::aktiveQuellen($hcfg) ?: ['esyoil'];
    $q1 = $quellenKeys[0];
    $m1 = $mengenKeys[0];
    // [Topic (relativ zu heizoel/<quelle>/<menge>/), Einheit, Bedeutung]
    $werte = [
        ['preis_100l', '€/100 l', 'Preis des günstigsten Angebots, brutto, je 100 Liter'],
        ['preis_gesamt', '€', 'Gesamtpreis des günstigsten Angebots für die Menge, brutto'],
        ['anbieter', 'Text', 'Name des Händlers mit dem günstigsten Angebot'],
        ['lieferfrist_tage', 'Tage', 'Lieferfrist dieses Angebots'],
        ['bewertung_prozent', '%', 'Kundenbewertung des Händlers (0–100)'],
        ['angebote', 'Anzahl', 'Zahl der Angebote'],
        ['preis_mittel_100l | preis_max_100l', '€/100 l', 'Durchschnittspreis und höchster Preis aller Angebote'],
        ['ok', '0/1', '1 = letzter Abruf dieser Quelle und Menge war erfolgreich'],
        ['abruf_ts', 's', 'Unix-Zeitstempel des letzten erfolgreichen Abrufs'],
    ];
    ?>
<h3>Einbindung in Loxone</h3>
<p>Der Eingangsname ist das Topic mit _ statt /. Die Werte kommen über das MQTT-Gateway (Abo heizoel/#) als virtuelle Eingänge, z. B. <code>heizoel_<?= h($q1) ?>_<?= h($m1) ?>_preis_100l</code>.
Zahlen sind reine Zahlen mit Punkt. Gesendet werden nur Änderungen und alle 5 Minuten alle Werte. Die Mengenangabe im Topic ist die Literzahl mit „l“ (<code><?= h($m1) ?></code>).</p>
<div class="lb-table-scroll"><table class="lb-table">
<tr><th>Topic</th><th>Eingangsname</th><th>Einheit</th><th>Bedeutung</th><th>retained</th></tr>
<?php
$einzel = fn(string $t) => !preg_match('/[|<]/', $t);
foreach ($quellenKeys as $q) {
    foreach ($mengenKeys as $m) {
        foreach ($werte as $w) {
            $topic = 'heizoel/' . $q . '/' . $m . '/' . $w[0];
            $name = $einzel($w[0]) ? str_replace('/', '_', $topic) : '(Topic mit _ statt /)';
            echo '<tr><td>' . h($topic) . '</td><td>' . h($name) . '</td><td>' . h($w[1]) . '</td><td>' . h($w[2]) . '</td><td>nein</td></tr>';
        }
    }
}
foreach ($mengenKeys as $m) {
    foreach ([['preis_100l', '€/100 l', 'günstigster Preis über alle aktiven Quellen'], ['preis_gesamt', '€', 'Gesamtpreis dieses Angebots'], ['anbieter', 'Text', 'Händler dieses Angebots'],
        ['quelle', 'Text', 'aus welcher Quelle das beste Angebot stammt (esyoil, heizoel24_de, heizoel24_at)'], ['lieferfrist_tage', 'Tage', 'Lieferfrist dieses Angebots']] as $w) {
        $topic = 'heizoel/bester/' . $m . '/' . $w[0];
        echo '<tr><td>' . h($topic) . '</td><td>' . h(str_replace('/', '_', $topic)) . '</td><td>' . h($w[1]) . '</td><td>' . h($w[2]) . '</td><td>nein</td></tr>';
    }
}
foreach ([['heizoel/status/ok', '0/1', 'Alle Abrufe in Ordnung (Quelle nicht erreichbar oder Einstellungen unvollständig ergibt 0; No Cache)'], ['heizoel/status/zaehler', '0–999', 'Lebenszeichen, zählt alle 10 s (No Cache)'],
    ['heizoel/status/ts', 's', 'Unix-Zeitstempel des letzten Lebenszeichens']] as $w) {
    echo '<tr><td>' . h($w[0]) . '</td><td>' . h(str_replace('/', '_', $w[0])) . '</td><td>' . h($w[1]) . '</td><td>' . h($w[2]) . '</td><td>nein</td></tr>';
}
?>
</table></div>
<p class="hinweis">Beim Absturz des Dienstes setzt der Broker heizoel/status/ok per Letzter-Wille-Nachricht auf 0 (retained). Fällt eine Quelle aus, bleiben die letzten Preise stehen; <code>…/ok</code> und <code>status/ok</code> werden 0. Preise sind brutto in Euro und gelten für die Angaben dieser Einstellungen (Postleitzahl, Menge, Sorte …).</p>

<h3>Befehle aus Loxone</h3>
<p><?= !empty($hcfg['befehle']) ? '<span class="ok">Freigegeben</span>' : '<span class="fehler">Gesperrt</span> (im Reiter „Einstellungen“ freigeben)' ?>. Virtueller Ausgang: Adresse <code>/dev/udp/&lt;LoxBerry-IP&gt;/<?= (int)$udp ?></code>,
Befehl bei EIN <code>publish heizoel/befehl/&lt;befehl&gt; &lt;wert&gt;</code> (ohne HTTP-Header/Body, Trennzeichen leer). Die Quittung steht unter <code>heizoel/befehl/&lt;befehl&gt;/quittung</code>:
<code>angenommen</code>, dann <code>ausgefuehrt</code> oder <code>abgelehnt: &lt;grund&gt;</code> (nie retained).</p>
<div class="lb-table-scroll"><table class="lb-table">
<tr><th>Topic</th><th>Wert</th><th>Wirkung</th></tr>
<tr><td>heizoel/befehl/menge</td><td><?= HeizoelConfig::MENGE_MIN ?>–<?= HeizoelConfig::MENGE_MAX ?></td><td>Preise zusätzlich für diese Menge in Litern abfragen (Topics unter <code>heizoel/&lt;quelle&gt;/dynamisch/</code> und <code>heizoel/bester/dynamisch/</code>, Menge in <code>heizoel/dynamisch/menge_l</code>); bleibt über Neustarts erhalten; höchstens alle 30 Sekunden</td></tr>
<tr><td>heizoel/befehl/abruf</td><td>1</td><td>alle Preise sofort abrufen; höchstens alle 5 Minuten</td></tr>
</table></div>

<?php } elseif ($tab === 'preise') {
    $quellen = is_array($status['quellen'] ?? null) ? $status['quellen'] : [];
    ?>
<h3>Preise</h3>
<form method="post" action="<?= $basis ?>preise">
<input type="hidden" name="token" value="<?= h($token) ?>">
<p><button class="lb-btn lb-btn-primary" type="submit" name="aktion" value="abrufen">Jetzt abrufen</button>
<span class="hinweis"> Nächster Abruf: <?= !empty($status['naechster_abruf']) && $laeuft ? h(date('H:i:s', (int)$status['naechster_abruf'])) : '-' ?></span></p>
</form>
<?php
if (!$laeuft) {
    echo '<p class="fehler">Der Dienst läuft nicht (der Wächter startet ihn spätestens nach einer Minute).</p>';
} elseif (!$quellen) {
    echo '<p>' . (($status['fehler'] ?? '') !== '' ? '<span class="fehler">' . h($status['fehler']) . '</span>' : 'Noch keine Preise abgerufen. Der erste Abruf folgt nach dem Start des Dienstes.') . '</p>';
}
foreach ($quellen as $q => $mengen) {
    foreach ($mengen as $m => $r) {
        $titel = (HeizoelConfig::QUELLEN[$q] ?? $q) . ', ' . ($m === 'dynamisch' ? 'Menge per Befehl (' . (int)($status['dynamisch'] ?? 0) . ' l)' : rtrim($m, 'l') . ' Liter');
        echo '<h4>' . h($titel) . '</h4>';
        echo '<p class="hinweis">Stand: ' . (!empty($r['ts']) ? h(date('d.m.Y H:i:s', (int)$r['ts'])) : 'noch kein erfolgreicher Abruf') . ' · '
            . (!empty($r['ok']) ? '<span class="ok">in Ordnung</span>' : '<span class="fehler">' . h($r['fehler'] ?? 'Fehler') . '</span>') . ' · ' . (int)($r['anzahl'] ?? 0) . ' Angebote</p>';
        if (empty($r['angebote'])) {
            continue;
        }
        echo '<div class="lb-table-scroll"><table class="lb-table"><tr><th>Händler</th><th class="hzl-rechts">€ je 100 l</th><th class="hzl-rechts">Gesamt</th><th class="hzl-rechts">Lieferfrist</th><th class="hzl-rechts">Bewertung</th></tr>';
        foreach ($r['angebote'] as $a) {
            echo '<tr><td>' . h($a['anbieter']) . '</td><td class="hzl-rechts">' . h(euro($a['preis_100l'])) . '</td><td class="hzl-rechts">' . h(euro($a['gesamt'] ?? null)) . '</td><td class="hzl-rechts">'
                . (isset($a['lieferfrist_tage']) ? (int)$a['lieferfrist_tage'] . ' Tage' : '-') . '</td><td class="hzl-rechts">' . (isset($a['bewertung_prozent']) ? h(number_format((float)$a['bewertung_prozent'], 0, ',', '')) . ' %' : '-') . '</td></tr>';
        }
        echo '</table></div>';
    }
}
?>
<p class="hinweis">Gezeigt werden die zehn günstigsten Angebote je Quelle und Menge, Bruttopreise in Euro. Das sind Angebote der Portale und keine Bestellung; bestellt wird dort.</p>

<?php } elseif ($tab === 'test') { ?>
<h3>Test</h3>
<form method="post" action="<?= $basis ?>test">
<input type="hidden" name="token" value="<?= h($token) ?>">
<button class="lb-btn lb-btn-primary" type="submit" name="aktion" value="selbst">Selbstprüfung</button>
<button class="lb-btn" type="submit" name="aktion" value="abrufen">Jetzt abrufen (Dienst)</button>
<button class="lb-btn lb-btn-danger" type="submit" name="aktion" value="neustart">Dienst neu starten</button>
</form>
<?php
    $a = (string)($_POST['aktion'] ?? '');
    if ($a === 'selbst') {
        $zeile = function (string $name, bool $ok, string $text): void {
            echo '<tr><td>' . h($name) . '</td><td class="' . ($ok ? 'ok' : 'fehler') . '">' . ($ok ? 'OK' : 'Fehler') . '</td><td>' . h($text) . '</td></tr>';
        };
        echo '<div class="lb-table-scroll"><table class="lb-table"><tr><th>Prüfung</th><th>Ergebnis</th><th>Details</th></tr>';
        $problem = HeizoelConfig::problem($hcfg);
        $zeile('Einstellungen', $problem === '', $problem === '' ? 'Postleitzahl ' . $hcfg['plz'] . ', Mengen ' . $hcfg['mengen'] . ' Liter, ' . count(HeizoelConfig::aktiveQuellen($hcfg)) . ' Quelle(n)' : $problem);
        $zeile('PHP', PHP_VERSION_ID >= 70400 && function_exists('curl_init') && extension_loaded('openssl'), 'PHP ' . PHP_VERSION . ', curl ' . (function_exists('curl_init') ? 'vorhanden' : 'fehlt') . ', openssl ' . (extension_loaded('openssl') ? 'vorhanden' : 'fehlt'));
        if ($problem === '') {
            // eine echte Abfrage je Quelle (erste Menge); hoechstens alle 30 Sekunden, damit niemand die Portale mit dem Knopf belastet
            $liter = HeizoelConfig::mengenListe($hcfg['mengen'])[0];
            if (time() - (int)($_SESSION['hzl_live'] ?? 0) < 30) {
                $zeile('Abruf der Portale', false, 'Bitte 30 Sekunden warten (Schutz der Portale vor zu vielen Anfragen).');
            } else {
                $_SESSION['hzl_live'] = time();
                foreach (HeizoelConfig::aktiveQuellen($hcfg) as $q) {
                    $r = HeizoelQuellen::abfragen($q, $hcfg['plz'], $liter, $hcfg);
                    $zeile(HeizoelConfig::QUELLEN[$q], $r['ok'], $r['ok']
                        ? count($r['angebote']) . ' Angebote für ' . $liter . ' Liter, bester Preis ' . euro($r['angebote'][0]['preis_100l']) . ' je 100 l (' . $r['angebote'][0]['anbieter'] . ')'
                        : $r['fehler']);
                }
            }
        }
        $own = HeizoelConfig::ownBroker($hcfg);
        $d = $own !== null ? ['brokerhost' => $own[0], 'brokerport' => $own[1], 'brokeruser' => $own[2], 'brokerpass' => $own[3]] : (function_exists('mqtt_connectiondetails') ? mqtt_connectiondetails() : []);
        $mq = new MqttClient((string)($d['brokerhost'] ?? 'localhost'), (int)($d['brokerport'] ?? 1883), (string)($d['brokeruser'] ?? ''), (string)($d['brokerpass'] ?? ''), 'heizoel_test_' . $paths->folder, 'heizoel/status/test');
        $okm = $mq->connect();
        $zeile('Broker', $okm, $okm ? 'Verbindung möglich' : $mq->lastError());
        $mq->close();
        $gw = GatewayInfo::subscription('heizoel/#', GatewayInfo::general());
        $zeile('Gateway-Abo', $gw['state'] === 'ok', $gw['text']);
        $zeile('Dienst', $laeuft, $laeuft ? 'läuft, letzte Statusmeldung vor ' . $alter . ' s' : 'keine aktuelle Statusmeldung');
        echo '</table></div>';
    }
} elseif ($tab === 'logs') {
    echo '<h3>Logdateien</h3>';
    $dateien = glob(LBPLOGDIR . '/*.log') ?: [];
    if (!$dateien) {
        echo '<p>Noch keine Logdatei vorhanden.</p>';
    }
    foreach ($dateien as $f) {
        $size = (int)filesize($f);
        $text = (string)@file_get_contents($f, false, null, max(0, $size - 20000));   // nur das Ende lesen
        $zeilen = array_slice(explode("\n", $text), -200);
        // Beim allerersten Start meldet die LoxBerry-Logbibliothek, dass die neue Logdatei noch nicht in ihrer Datenbank steht. Harmlos, nicht anzeigen.
        $zeilen = array_filter($zeilen, fn($z) => !str_contains($z, 'log_db_queryid: Could not find database entry'));
        echo '<h4>' . h(basename($f)) . ' (letzte Zeilen)</h4><pre>' . h(implode("\n", $zeilen)) . '</pre>';
    }
}
?>
</div>
<?php LBWeb::lbfooter(); ?>
