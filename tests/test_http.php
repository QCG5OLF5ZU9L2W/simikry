<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

// Ende zu Ende: echter HTTP-Server (php -S) vor public/index.php, Arbeiter als
// eigener Prozess über bin/simikry, Empfänger für die Statusmeldung.

require __DIR__ . '/lib.php';

function freier_port(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr(stream_socket_get_name($socket, false), ':'), 1);
    fclose($socket);
    return $port;
}

/** @return resource */
function server(int $port, string $skript, array $umgebung)
{
    $prozess = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:$port", $skript],
        [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
        $rohre,
        null,
        $umgebung + ['PATH' => getenv('PATH')],
    );
    for ($i = 0; $i < 50; $i++) {
        $probe = @fsockopen('127.0.0.1', $port, $nr, $text, 0.2);
        if ($probe !== false) {
            fclose($probe);
            return $prozess;
        }
        usleep(100000);
    }
    throw new RuntimeException('Server startet nicht');
}

/** @return array{0: int, 1: array<string, mixed>|null} */
function http(string $methode, string $url, ?string $zugang = null, ?array $felder = null): array
{
    $c = curl_init($url);
    curl_setopt_array($c, [CURLOPT_CUSTOMREQUEST => $methode, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    if ($zugang !== null) {
        curl_setopt($c, CURLOPT_USERPWD, $zugang);
    }
    if ($felder !== null) {
        curl_setopt($c, CURLOPT_POSTFIELDS, http_build_query($felder));
    }
    $text = (string) curl_exec($c);
    return [(int) curl_getinfo($c, CURLINFO_RESPONSE_CODE), json_decode($text, true)];
}

function cli(string $konfig, string ...$argumente): string
{
    $befehl = 'SIMIKRY_KONFIG=' . escapeshellarg($konfig) . ' ' . escapeshellarg(PHP_BINARY) . ' '
        . escapeshellarg(dirname(__DIR__) . '/bin/simikry');
    foreach ($argumente as $argument) {
        $befehl .= ' ' . escapeshellarg($argument);
    }
    exec($befehl . ' 2>/dev/null', $ausgabe, $code);
    gleich(0, $code, 'simikry ' . implode(' ', $argumente));
    return implode("\n", $ausgabe);
}

function test_ende_zu_ende(): void
{
    [$app, $ordner] = umgebung();
    $konfig = $ordner . '/simikry.ini';
    $empfang = $ordner . '/empfang.log';
    $apiPort = freier_port();
    $zielPort = freier_port();
    $api = server($apiPort, dirname(__DIR__) . '/public/index.php', ['SIMIKRY_KONFIG' => $konfig]);
    $ziel = server($zielPort, __DIR__ . '/empfaenger.php', ['SIMIKRY_TEST_EMPFANG' => $empfang]);
    try {
        // Mandant über die Kommandozeile anlegen, wie es der Betreiber tut.
        $ausgabe = cli($konfig, 'mandant-anlegen', 'Praxis Beispiel');
        pruefe(preg_match('/AccountSid: (AC[0-9a-f]{32})/', $ausgabe, $s) === 1, 'AccountSid in der Ausgabe');
        pruefe(preg_match('/AuthToken:\s+([0-9a-f]{32})/', $ausgabe, $t) === 1, 'AuthToken in der Ausgabe');
        [$sid, $token] = [$s[1], $t[1]];
        $basis = "http://127.0.0.1:$apiPort";
        $callback = "http://127.0.0.1:$zielPort/status?kunde=7";

        [$code, $zustand] = http('GET', "$basis/simikry/zustand");
        gleich(200, $code);
        gleich(true, $zustand['ok']);

        [$code] = http('POST', "$basis/2010-04-01/Accounts/$sid/Messages.json", "$sid:falsch", ['To' => '+4915200000001']);
        gleich(401, $code, 'falscher Token über HTTP');

        [$code, $nachricht] = http('POST', "$basis/2010-04-01/Accounts/$sid/Messages.json", "$sid:$token", [
            'To' => '+49 1520 0000001',
            'From' => '+4915200000099',
            'Body' => 'Grüße – Ihr Termin ist morgen um 9 Uhr.',
            'StatusCallback' => $callback,
        ]);
        gleich(201, $code);
        gleich('queued', $nachricht['status']);
        gleich('+4915200000001', $nachricht['to']);
        gleich('Grüße – Ihr Termin ist morgen um 9 Uhr.', $nachricht['body'], 'Umlaute kommen heil durch');

        // Zu großer Körper wird abgewiesen, bevor etwas in die Warteschlange kommt.
        [$code] = http('POST', "$basis/2010-04-01/Accounts/$sid/Messages.json", "$sid:$token", [
            'To' => '+4915200000001', 'From' => 'x', 'Body' => str_repeat('a', 70000),
        ]);
        pruefe($code === 413 || $code === 400, "zu großer Körper: $code");

        cli($konfig, 'arbeiter', '--einmal');

        [$code, $nach] = http('GET', "$basis/2010-04-01/Accounts/$sid/Messages/{$nachricht['sid']}.json", "$sid:$token");
        gleich(200, $code);
        gleich('sent', $nach['status']);
        pruefe($nach['date_sent'] !== null);

        $zeilen = array_filter(explode("\n", (string) @file_get_contents($empfang)));
        gleich(1, count($zeilen), 'genau eine Statusmeldung');
        $meldung = json_decode($zeilen[0], true);
        gleich('POST', $meldung['methode']);
        gleich('/status?kunde=7', $meldung['uri']);
        pruefe(str_starts_with((string) $meldung['typ'], 'application/x-www-form-urlencoded'));
        gleich('sent', $meldung['felder']['MessageStatus']);
        gleich($nachricht['sid'], $meldung['felder']['MessageSid']);
        gleich($sid, $meldung['felder']['AccountSid']);
        // Der Client rechnet die Signatur mit seinem AuthToken nach.
        // Bewusst hier von Hand und nicht mit der Funktion der Fassade.
        $felder = $meldung['felder'];
        ksort($felder, SORT_STRING);
        $stoff = $callback;
        foreach ($felder as $name => $wert) {
            $stoff .= $name . $wert;
        }
        gleich(base64_encode(hash_hmac('sha1', $stoff, $token, true)), $meldung['signatur'], 'Signatur');

        pruefe(str_contains(cli($konfig, 'zustand'), 'gesendet: 1'), 'zustand zeigt die Zählung');

        // Nach dem Erneuern gilt der alte Token nicht mehr.
        cli($konfig, 'mandant-schluessel-neu', $sid);
        [$code] = http('GET', "$basis/2010-04-01/Accounts/$sid/Messages/{$nachricht['sid']}.json", "$sid:$token");
        gleich(401, $code, 'alter Token nach Erneuern');
    } finally {
        proc_terminate($api);
        proc_terminate($ziel);
        abbauen($ordner);
    }
}

suite_ausfuehren(__FILE__);
