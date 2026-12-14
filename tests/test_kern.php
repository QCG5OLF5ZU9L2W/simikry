<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

require __DIR__ . '/lib.php';

use Simikry\Datenbank;
use Simikry\Meldung;
use Simikry\Nummer;
use Simikry\Sms;
use Simikry\Status;
use Simikry\Ueberlauf;

function test_nummer_e164(): void
{
    gleich('+4915200000001', Nummer::e164('+4915200000001'));
    gleich('+4915200000001', Nummer::e164('0049 1520 0000001'));
    gleich('+4915200000001', Nummer::e164('+49 (1520) 000-0001'));
    gleich(null, Nummer::e164('015200000001'), 'nationale Schreibweise');
    gleich(null, Nummer::e164('+49'));
    gleich(null, Nummer::e164('+0123456789'));
    gleich(null, Nummer::e164('+49152000000012345678'));
    gleich(null, Nummer::e164('+4915200x00001'));
    gleich(null, Nummer::e164(''));
}

function test_sms_teile(): void
{
    gleich(1, Sms::teile('Hallo'));
    gleich(1, Sms::teile(str_repeat('a', 160)));
    gleich(2, Sms::teile(str_repeat('a', 161)));
    gleich(2, Sms::teile(str_repeat('a', 306)));
    gleich(3, Sms::teile(str_repeat('a', 307)));
    gleich(1, Sms::teile('Grüße aus Köln, Straße 5 – nein: ä ö ü ß'), 'Gedankenstrich braucht UCS-2, 41 Zeichen');
    gleich(1, Sms::teile(str_repeat('ä', 160)), 'Umlaute sind GSM-7');
    gleich(2, Sms::teile(str_repeat('€', 81)), 'Euro zählt doppelt');
    gleich(1, Sms::teile(str_repeat('€', 80)));
    gleich(1, Sms::teile(str_repeat('ж', 70)), 'UCS-2');
    gleich(2, Sms::teile(str_repeat('ж', 71)));
    gleich(2, Sms::teile(str_repeat('😀', 36)), 'Emoji belegt zwei Einheiten');
    gleich(1, Sms::teile(str_repeat('😀', 35)));
}

function test_schema(): void
{
    [$app, $ordner] = umgebung();
    gleich(Datenbank::aktuell(), Datenbank::stand($app->pdo));
    gleich(Datenbank::aktuell(), Datenbank::einrichten($app->pdo), 'zweiter Lauf ändert nichts');
    abbauen($ordner);
}

function test_mandant_schluessel(): void
{
    [$app, $ordner] = umgebung();
    $m = $app->mandanten->anlegen('Praxis Beispiel', 'test');
    $schluessel = $app->mandanten->schluessel($m);
    pruefe(preg_match('/^[0-9a-f]{32}$/', $schluessel) === 1);
    pruefe($app->mandanten->pruefe($m['kennung'], $schluessel) !== null, 'richtiger Schlüssel');
    pruefe($app->mandanten->pruefe(strtoupper($m['kennung']), $schluessel) !== null, 'Kennung groß geschrieben');
    gleich(null, $app->mandanten->pruefe($m['kennung'], str_repeat('0', 32)), 'falscher Schlüssel');
    gleich(null, $app->mandanten->pruefe(str_repeat('a', 32), $schluessel), 'fremde Kennung');
    gleich(null, $app->mandanten->pruefe('', ''), 'leer');

    // Der Schlüssel steht nicht in der Datenbank (S2).
    $roh = file_get_contents($ordner . '/simikry.sqlite') . (string) @file_get_contents($ordner . '/simikry.sqlite-wal');
    pruefe(!str_contains($roh, $schluessel), 'Schlüssel in der Datenbank gefunden');

    $app->mandanten->schluesselErneuern($m['kennung']);
    gleich(null, $app->mandanten->pruefe($m['kennung'], $schluessel), 'alter Schlüssel nach Erneuern');
    $neu = $app->mandanten->schluessel($app->mandanten->finde($m['kennung']));
    pruefe($neu !== $schluessel && $app->mandanten->pruefe($m['kennung'], $neu) !== null);

    $app->mandanten->aktivSetzen($m['kennung'], false);
    gleich(null, $app->mandanten->pruefe($m['kennung'], $neu), 'gesperrter Mandant');
    abbauen($ordner);
}

function test_annehmen_und_idempotenz(): void
{
    [$app, $ordner] = umgebung();
    $a = $app->mandanten->anlegen('A', 'test');
    $b = $app->mandanten->anlegen('B', 'test');
    [$n1, $neu1] = $app->warteschlange->annehmen($a, 'twilio', '+4915200000001', 'Text eins', 'Praxis', 'ref-1');
    [$n2, $neu2] = $app->warteschlange->annehmen($a, 'twilio', '+4915200000001', 'Text eins', 'Praxis', 'ref-1');
    [$n3, $neu3] = $app->warteschlange->annehmen($b, 'twilio', '+4915200000001', 'Text eins', 'Praxis', 'ref-1');
    pruefe($neu1 && !$neu2 && $neu3);
    gleich($n1['id'], $n2['id'], 'gleiche Referenz, gleicher Mandant');
    pruefe($n1['id'] !== $n3['id'], 'gleiche Referenz, anderer Mandant');
    gleich(Status::ANGENOMMEN, $n1['status']);
    gleich(1, $n1['teile']);
    gleich(null, $app->warteschlange->hole($n1['id'], (int) $b['id']), 'fremder Mandant sieht die Nachricht nicht');
    pruefe($app->warteschlange->hole($n1['id'], (int) $a['id']) !== null);
    abbauen($ordner);
}

function test_ueberlauf(): void
{
    [$app, $ordner] = umgebung();
    $m = $app->mandanten->anlegen('A', 'test');
    for ($i = 0; $i < 5; $i++) {
        $app->warteschlange->annehmen($m, 'twilio', '+4915200000001', 'x');
    }
    $geworfen = false;
    try {
        $app->warteschlange->annehmen($m, 'twilio', '+4915200000001', 'x');
    } catch (Ueberlauf) {
        $geworfen = true;
    }
    pruefe($geworfen, 'sechste offene Nachricht muss abgewiesen werden');
    abbauen($ordner);
}

function test_meldung_adresse(): void
{
    pruefe(Meldung::adresseGueltig('https://beispiel.example/status'));
    pruefe(Meldung::adresseGueltig('http://192.0.2.10:8123/api/sms'));
    pruefe(!Meldung::adresseGueltig('http://192.0.2.10/', true), 'nur https');
    pruefe(!Meldung::adresseGueltig('file:///etc/passwd'));
    pruefe(!Meldung::adresseGueltig('gopher://beispiel.example/'));
    pruefe(!Meldung::adresseGueltig('https://nutzer:kennwort@beispiel.example/'));
    pruefe(!Meldung::adresseGueltig('kein-url'));
}

suite_ausfuehren(__FILE__);
