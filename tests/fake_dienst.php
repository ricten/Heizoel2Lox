<?php
// Spielt den Dienst bei „Jetzt abrufen“ nach (nur für Tests): php fake_dienst.php <abruf.flag> <status.json>
// Wartet auf die Anforderung der Weboberfläche, holt sie ab, meldet zuerst den alten Stand (alte Runde beendet), dann die laufende und schließlich die beendete neue Runde.
[, $flag, $statusDatei] = $argv;
$bis = microtime(true) + 15;
while (!is_file($flag) && microtime(true) < $bis) {
    usleep(50000);
}
usleep(300000);
@unlink($flag);
$st = json_decode((string)file_get_contents($statusDatei), true);
$st['time'] = time();
$st['runde_beginn'] = time() - 600; // alte Runde beendet, neue noch nicht begonnen
$st['offen'] = 0;
file_put_contents($statusDatei, json_encode($st));
sleep(1);
$st['time'] = time();
$st['runde_beginn'] = time();
$st['offen'] = 2;                    // neue Runde läuft
file_put_contents($statusDatei, json_encode($st));
sleep(1);
$st['time'] = time();
$st['offen'] = 0;                    // Runde beendet
file_put_contents($statusDatei, json_encode($st));
