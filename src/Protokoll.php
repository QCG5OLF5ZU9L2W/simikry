<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

/**
 * Protokoll nach stderr (journald beim Arbeiter, Fehlerlog bei PHP-FPM).
 * Hier nie Nummern, Texte oder Zugangsdaten hineinschreiben.
 */
final class Protokoll
{
    public static bool $still = false;

    public static function schreibe(string $zeile): void
    {
        if (!self::$still) {
            error_log('simikry: ' . $zeile);
        }
    }
}
