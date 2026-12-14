<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

// Kleine Testhilfe ohne Fremdpakete. Alle Daten in den Tests sind erfunden.

require dirname(__DIR__) . '/src/autoload.php';

use Simikry\App;
use Simikry\Datenbank;
use Simikry\Konfig;
use Simikry\Protokoll;

Protokoll::$still = true;

// Jede Warnung und jeder Hinweis auf Veraltetes lässt den Test fehlschlagen.
error_reporting(E_ALL);
set_error_handler(static function (int $art, string $text, string $datei, int $zeile): bool {
    if ((error_reporting() & $art) === 0) {
        return false; // mit @ unterdrückt
    }
    throw new ErrorException($text, 0, $art, $datei, $zeile);
});

final class Fehlschlag extends Exception
{
}

function pruefe(bool $bedingung, string $was = ''): void
{
    if (!$bedingung) {
        throw new Fehlschlag($was !== '' ? $was : 'Bedingung nicht erfüllt');
    }
}

function gleich(mixed $soll, mixed $ist, string $was = ''): void
{
    if ($soll !== $ist) {
        throw new Fehlschlag(trim($was . ' – erwartet ' . var_export($soll, true) . ', bekommen ' . var_export($ist, true), ' –'));
    }
}

/** Legt ein leeres Arbeitsverzeichnis mit Konfiguration, Geheimnis und Datenbank an. */
function umgebung(string $zusatz = ''): array
{
    $ordner = sys_get_temp_dir() . '/simikry-test-' . bin2hex(random_bytes(6));
    mkdir($ordner, 0700);
    file_put_contents($ordner . '/geheimnis', bin2hex(random_bytes(32)) . "\n");
    file_put_contents($ordner . '/simikry.ini', <<<INI
        [allgemein]
        datenbank = "$ordner/simikry.sqlite"
        geheimnis_datei = "$ordner/geheimnis"
        warteschlange_max = 5
        aufbewahrung_tage = 30

        [geraet.test]
        treiber = test
        datei = "$ordner/sendungen.log"

        $zusatz
        INI);
    $app = new App(Konfig::laden($ordner . '/simikry.ini'));
    Datenbank::einrichten($app->pdo);
    return [$app, $ordner];
}

function abbauen(string $ordner): void
{
    foreach (glob($ordner . '/*') ?: [] as $datei) {
        is_dir($datei) ? abbauen($datei) : unlink($datei);
    }
    @rmdir($ordner);
}

/** Ruft alle Funktionen der Suite auf, deren Name mit test_ beginnt. */
function suite_ausfuehren(string $datei): never
{
    $namen = array_filter(get_defined_functions()['user'], static fn ($n) => str_starts_with($n, 'test_'));
    $fehler = 0;
    foreach ($namen as $name) {
        try {
            $name();
            echo "  ok    $name\n";
        } catch (Throwable $ausnahme) {
            $fehler++;
            echo "  FEHLER $name: " . $ausnahme::class . ': ' . $ausnahme->getMessage()
                . ' (' . basename($ausnahme->getFile()) . ':' . $ausnahme->getLine() . ")\n";
        }
    }
    echo basename($datei) . ': ' . count($namen) . ' Tests, ' . $fehler . " Fehler\n";
    exit($fehler === 0 ? 0 : 1);
}
