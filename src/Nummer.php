<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

final class Nummer
{
    /**
     * Bringt eine Rufnummer in E.164 mit führendem +.
     * Erlaubt sind + oder 00 als Vorsatz sowie Leerzeichen, Bindestriche,
     * Punkte und Klammern als Trenner. Nationale Schreibweisen (0152…) werden
     * abgelehnt, weil das Land nicht feststeht.
     */
    public static function e164(string $eingabe): ?string
    {
        $roh = preg_replace('/[\s\-.()\/]/', '', trim($eingabe)) ?? '';
        if (str_starts_with($roh, '00')) {
            $roh = '+' . substr($roh, 2);
        }
        if (preg_match('/^\+[1-9][0-9]{7,14}$/', $roh) !== 1) {
            return null;
        }
        return $roh;
    }
}
