<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

spl_autoload_register(static function (string $klasse): void {
    if (!str_starts_with($klasse, 'Simikry\\')) {
        return;
    }
    $datei = __DIR__ . '/' . str_replace('\\', '/', substr($klasse, 8)) . '.php';
    if (is_file($datei)) {
        require $datei;
    }
});
