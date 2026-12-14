<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

require __DIR__ . '/lib.php';

function test_paket_inhalt(): void
{
    $wurzel = dirname(__DIR__);
    exec('bash ' . escapeshellarg($wurzel . '/werkzeuge/paket-bauen.sh') . ' 2>&1', $ausgabe, $code);
    gleich(0, $code, 'paket-bauen.sh: ' . implode(' ', $ausgabe));
    $paket = trim((string) end($ausgabe));
    pruefe(is_file($paket), 'Paket fehlt');

    exec('dpkg-deb --field ' . escapeshellarg($paket) . ' Package Version Architecture Depends', $felder);
    $kopf = implode("\n", $felder);
    pruefe(str_contains($kopf, 'Package: simikry'));
    pruefe(str_contains($kopf, 'Version: ' . trim((string) file_get_contents($wurzel . '/VERSION'))));
    pruefe(str_contains($kopf, 'php8.6-fpm') && str_contains($kopf, 'php8.6-sqlite3'), 'PHP 8.6 als Abhängigkeit (G13)');

    exec('dpkg-deb --contents ' . escapeshellarg($paket), $zeilen);
    $inhalt = [];
    foreach ($zeilen as $zeile) {
        $teile = preg_split('/\s+/', $zeile, 6);
        $inhalt[ltrim($teile[5], '.')] = [$teile[0], $teile[1]];
    }
    // Jede Programmdatei muss im Paket liegen.
    foreach (['src', 'public', 'bin'] as $ordner) {
        $dateien = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$wurzel/$ordner", FilesystemIterator::SKIP_DOTS));
        foreach ($dateien as $datei) {
            $ziel = '/usr/share/simikry/' . substr($datei->getPathname(), strlen($wurzel) + 1);
            pruefe(isset($inhalt[$ziel]), "fehlt im Paket: $ziel");
        }
    }
    foreach ([
        '/usr/bin/simikry', '/usr/share/simikry/VERSION', '/etc/simikry/simikry.ini',
        '/etc/nginx/sites-available/simikry', '/etc/php/8.6/fpm/pool.d/simikry.conf',
        '/usr/lib/systemd/system/simikry-arbeiter.service', '/usr/share/doc/simikry/copyright',
    ] as $pfad) {
        pruefe(isset($inhalt[$pfad]), "fehlt im Paket: $pfad");
    }
    foreach ($inhalt as $pfad => [$rechte, $besitzer]) {
        gleich('root/root', $besitzer, "Besitzer von $pfad");
        pruefe($rechte[8] !== 'w', "für alle schreibbar: $pfad");
    }
    gleich('-rwxr-xr-x', $inhalt['/usr/bin/simikry'][0]);
    pruefe(!isset($inhalt['/etc/simikry/geheimnis']), 'das Geheimnis darf nicht im Paket liegen');
    foreach (array_keys($inhalt) as $pfad) {
        pruefe(!str_contains($pfad, '/tests/') && !str_ends_with($pfad, '.sqlite'), "gehört nicht ins Paket: $pfad");
    }

    $summen = (string) file_get_contents($wurzel . '/dist/SHA256SUMS');
    gleich(hash_file('sha256', $paket) . '  ' . basename($paket) . "\n", $summen, 'SHA256SUMS');
}

function test_ausgelieferte_konfiguration(): void
{
    $ini = parse_ini_file(dirname(__DIR__) . '/paket/etc/simikry/simikry.ini', true, INI_SCANNER_TYPED);
    gleich('/var/lib/simikry/simikry.sqlite', $ini['allgemein']['datenbank']);
    gleich('test', $ini['geraet.test']['treiber']);
    $nginx = (string) file_get_contents(dirname(__DIR__) . '/paket/etc/nginx/sites-available/simikry');
    pruefe(str_contains($nginx, 'listen 127.0.0.1:8750;'), 'nginx nur lokal (S8)');
    pruefe(!preg_match('/listen\s+(\d+\s*;|\[::\]|0\.0\.0\.0|\*)/', $nginx), 'kein Lauschen nach außen');
}

function test_syntax_aller_dateien(): void
{
    // Jede PHP-Datei muss fehlerfrei einlesbar sein.
    $wurzel = dirname(__DIR__);
    foreach (['src', 'public', 'bin', 'tests'] as $ordner) {
        $dateien = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$wurzel/$ordner", FilesystemIterator::SKIP_DOTS));
        foreach ($dateien as $datei) {
            exec(escapeshellarg(PHP_BINARY) . ' -l ' . escapeshellarg($datei->getPathname()) . ' 2>&1', $aus, $code);
            gleich(0, $code, 'Syntax: ' . $datei->getPathname());
        }
    }
}

suite_ausfuehren(__FILE__);
