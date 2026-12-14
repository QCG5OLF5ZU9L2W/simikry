<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// Nimmt Statusmeldungen im Ende-zu-Ende-Test an und schreibt sie in eine Datei.
declare(strict_types=1);

$ziel = getenv('SIMIKRY_TEST_EMPFANG');
file_put_contents($ziel, json_encode([
    'methode' => $_SERVER['REQUEST_METHOD'],
    'uri' => $_SERVER['REQUEST_URI'],
    'signatur' => $_SERVER['HTTP_X_TWILIO_SIGNATURE'] ?? null,
    'typ' => $_SERVER['CONTENT_TYPE'] ?? null,
    'felder' => $_POST,
]) . "\n", FILE_APPEND | LOCK_EX);
http_response_code(204);
