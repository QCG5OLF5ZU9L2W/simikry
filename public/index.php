<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

require dirname(__DIR__) . '/src/autoload.php';

use Simikry\Anfrage;
use Simikry\Antwort;
use Simikry\App;
use Simikry\Konfig;

try {
    $app = new App(Konfig::laden());
} catch (Throwable $fehler) {
    error_log('simikry: Start fehlgeschlagen: ' . $fehler::class);
    Antwort::json(503, ['fehler' => 'nicht bereit'])->ausgeben();
    return;
}
$app->bearbeite(Anfrage::ausUmgebung())->ausgeben();
