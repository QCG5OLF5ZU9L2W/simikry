<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

require __DIR__ . '/lib.php';

use Simikry\Anfrage;
use Simikry\Antwort;
use Simikry\App;
use Simikry\Fassade\Twilio;
use Simikry\Status;

function aufruf(App $app, string $methode, string $pfad, ?array $zugang, array $formular = []): Antwort
{
    $kopf = ['content-type' => 'application/x-www-form-urlencoded'];
    if ($zugang !== null) {
        $kopf['authorization'] = 'Basic ' . base64_encode($zugang[0] . ':' . $zugang[1]);
    }
    return $app->bearbeite(new Anfrage($methode, $pfad, $kopf, [], $formular));
}

/** @return array{0: App, 1: string, 2: array, 3: string, 4: string} */
function aufbau(): array
{
    [$app, $ordner] = umgebung();
    $m = $app->mandanten->anlegen('Praxis Beispiel', 'test');
    $sid = 'AC' . $m['kennung'];
    return [$app, $ordner, [$sid, $app->mandanten->schluessel($m)], "/2010-04-01/Accounts/$sid/Messages.json", $sid];
}

const GUT = ['To' => '+4915200000001', 'From' => '+4915200000099', 'Body' => 'Ihr Termin ist morgen um 9 Uhr.'];

function test_senden(): void
{
    [$app, $ordner, $zugang, $pfad, $sid] = aufbau();
    $antwort = aufruf($app, 'POST', $pfad, $zugang, GUT);
    gleich(201, $antwort->status);
    $d = $antwort->daten();
    pruefe(preg_match('/^SM[0-9a-f]{32}$/', $d['sid']) === 1, 'sid');
    gleich($sid, $d['account_sid']);
    gleich('queued', $d['status']);
    gleich('+4915200000001', $d['to']);
    gleich('+4915200000099', $d['from']);
    gleich(GUT['Body'], $d['body']);
    gleich('1', $d['num_segments']);
    gleich('outbound-api', $d['direction']);
    gleich('2010-04-01', $d['api_version']);
    gleich(null, $d['date_sent']);
    gleich(null, $d['error_code']);
    gleich("/2010-04-01/Accounts/$sid/Messages/{$d['sid']}.json", $d['uri']);
    pruefe(preg_match('/^[A-Z][a-z]{2}, \d{2} [A-Z][a-z]{2} \d{4} \d{2}:\d{2}:\d{2} \+0000$/', $d['date_created']) === 1, 'Datum RFC 2822');
    abbauen($ordner);
}

function test_nummer_wird_vereinheitlicht(): void
{
    [$app, $ordner, $zugang, $pfad] = aufbau();
    $d = aufruf($app, 'POST', $pfad, $zugang, ['To' => '0049 1520 0000001'] + GUT)->daten();
    gleich('+4915200000001', $d['to']);
    abbauen($ordner);
}

function test_anmeldung(): void
{
    [$app, $ordner, $zugang, $pfad, $sid] = aufbau();
    $ohne = aufruf($app, 'POST', $pfad, null, GUT);
    gleich(401, $ohne->status);
    gleich(20003, $ohne->daten()['code']);
    pruefe(isset($ohne->kopf['WWW-Authenticate']));
    gleich(401, aufruf($app, 'POST', $pfad, [$zugang[0], str_repeat('0', 32)], GUT)->status, 'falscher Token');
    gleich(401, aufruf($app, 'POST', $pfad, ['AC' . str_repeat('a', 32), $zugang[1]], GUT)->status, 'fremde Sid');

    // Sid im Pfad und in der Anmeldung müssen gleich sein.
    $fremd = $app->mandanten->anlegen('Fremd', 'test');
    $fremdPfad = '/2010-04-01/Accounts/AC' . $fremd['kennung'] . '/Messages.json';
    gleich(401, aufruf($app, 'POST', $fremdPfad, $zugang, GUT)->status, 'Pfad eines anderen Mandanten');

    $app->mandanten->aktivSetzen(substr($sid, 2), false);
    gleich(401, aufruf($app, 'POST', $pfad, $zugang, GUT)->status, 'gesperrt');
    gleich(0, array_sum($app->warteschlange->zaehlung()), 'nichts angenommen');
    abbauen($ordner);
}

function test_eingabefehler(): void
{
    [$app, $ordner, $zugang, $pfad] = aufbau();
    $faelle = [
        [21604, ['To' => '']],
        [21211, ['To' => '015200000001']],
        [21211, ['To' => 'abc']],
        [21603, ['From' => '']],
        [21602, ['Body' => '']],
        [21617, ['Body' => str_repeat('a', 1601)]],
        [21609, ['StatusCallback' => 'file:///etc/passwd']],
        [21609, ['StatusCallback' => 'kein-url']],
    ];
    foreach ($faelle as [$code, $aenderung]) {
        $antwort = aufruf($app, 'POST', $pfad, $zugang, $aenderung + GUT);
        gleich(400, $antwort->status, "Status bei $code");
        $d = $antwort->daten();
        gleich($code, $d['code']);
        gleich(400, $d['status']);
        pruefe(isset($d['message'], $d['more_info']));
    }
    gleich(201, aufruf($app, 'POST', $pfad, $zugang, ['Body' => str_repeat('a', 1600)] + GUT)->status, '1600 Zeichen gehen');
    gleich(1, array_sum($app->warteschlange->zaehlung()), 'nur die gültige Nachricht steht in der Warteschlange');
    abbauen($ordner);
}

function test_ueberlauf_429(): void
{
    [$app, $ordner, $zugang, $pfad] = aufbau();
    for ($i = 0; $i < 5; $i++) {
        gleich(201, aufruf($app, 'POST', $pfad, $zugang, GUT)->status);
    }
    $antwort = aufruf($app, 'POST', $pfad, $zugang, GUT);
    gleich(429, $antwort->status);
    gleich(20429, $antwort->daten()['code']);
    abbauen($ordner);
}

function test_abfragen(): void
{
    [$app, $ordner, $zugang, $pfad, $sid] = aufbau();
    $d = aufruf($app, 'POST', $pfad, $zugang, GUT)->daten();
    $einzel = "/2010-04-01/Accounts/$sid/Messages/{$d['sid']}.json";
    $antwort = aufruf($app, 'GET', $einzel, $zugang);
    gleich(200, $antwort->status);
    gleich($d['sid'], $antwort->daten()['sid']);
    gleich('queued', $antwort->daten()['status']);

    $app->warteschlange->ergebnis(substr($d['sid'], 2), Status::GESENDET, 'test-1');
    $nach = aufruf($app, 'GET', $einzel, $zugang)->daten();
    gleich('sent', $nach['status']);
    pruefe($nach['date_sent'] !== null);

    $app->warteschlange->ergebnis(substr($d['sid'], 2), Status::ABGELEHNT, null, 'test');
    $fehl = aufruf($app, 'GET', $einzel, $zugang)->daten();
    gleich('failed', $fehl['status']);
    gleich(30008, $fehl['error_code']);

    gleich(404, aufruf($app, 'GET', "/2010-04-01/Accounts/$sid/Messages/SM" . str_repeat('0', 32) . '.json', $zugang)->status);
    gleich(401, aufruf($app, 'GET', $einzel, null)->status);

    // Ein anderer Mandant bekommt die Nachricht nicht, auch nicht mit der richtigen Sid der Nachricht.
    $fremd = $app->mandanten->anlegen('Fremd', 'test');
    $fremdSid = 'AC' . $fremd['kennung'];
    $fremdZugang = [$fremdSid, $app->mandanten->schluessel($fremd)];
    gleich(404, aufruf($app, 'GET', "/2010-04-01/Accounts/$fremdSid/Messages/{$d['sid']}.json", $fremdZugang)->status);
    abbauen($ordner);
}

function test_methoden_und_pfade(): void
{
    [$app, $ordner, $zugang, $pfad] = aufbau();
    gleich(405, aufruf($app, 'DELETE', $pfad, $zugang)->status);
    gleich(404, aufruf($app, 'GET', '/2010-04-01/Accounts.json', $zugang)->status);
    gleich(404, aufruf($app, 'GET', '/gibt/es/nicht', $zugang)->status);
    $zustand = aufruf($app, 'GET', '/simikry/zustand', null);
    gleich(200, $zustand->status);
    gleich(true, $zustand->daten()['ok']);
    abbauen($ordner);
}

function test_signatur_bekannter_wert(): void
{
    // Von Hand nachgerechnet: HMAC-SHA1 über Adresse + sortierte Felder.
    $url = 'https://beispiel.example/status';
    $felder = ['To' => '+4915200000001', 'MessageStatus' => 'sent', 'AccountSid' => 'AC' . str_repeat('1', 32)];
    $stoff = $url . 'AccountSid' . 'AC' . str_repeat('1', 32) . 'MessageStatus' . 'sent' . 'To' . '+4915200000001';
    gleich(base64_encode(hash_hmac('sha1', $stoff, 'geheim', true)), Twilio::signatur($url, $felder, 'geheim'));
}

function test_meldung_inhalt(): void
{
    [$app, $ordner, $zugang, $pfad, $sid] = aufbau();
    $d = aufruf($app, 'POST', $pfad, $zugang, ['StatusCallback' => 'https://beispiel.example/status?a=1'] + GUT)->daten();
    $nachricht = $app->warteschlange->hole(substr($d['sid'], 2));
    $mandant = $app->mandanten->finde(substr($sid, 2));
    $sendung = $app->fassaden['twilio']->meldung($nachricht, $mandant, Status::GESENDET);
    gleich('https://beispiel.example/status?a=1', $sendung['url']);
    parse_str($sendung['koerper'], $felder);
    gleich($d['sid'], $felder['MessageSid']);
    gleich($d['sid'], $felder['SmsSid']);
    gleich('sent', $felder['MessageStatus']);
    gleich('sent', $felder['SmsStatus']);
    gleich($sid, $felder['AccountSid']);
    gleich('+4915200000001', $felder['To']);
    pruefe(!isset($felder['Body']), 'der Text gehört nicht in die Statusmeldung');
    gleich(Twilio::signatur($sendung['url'], $felder, $zugang[1]), $sendung['kopf']['X-Twilio-Signature']);

    $fehl = $app->fassaden['twilio']->meldung($nachricht, $mandant, Status::ABGELEHNT);
    parse_str($fehl['koerper'], $felderFehl);
    gleich('failed', $felderFehl['MessageStatus']);
    gleich('30008', $felderFehl['ErrorCode']);
    abbauen($ordner);
}

suite_ausfuehren(__FILE__);
