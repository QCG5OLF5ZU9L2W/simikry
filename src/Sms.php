<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

final class Sms
{
    public const MAX_ZEICHEN = 1600;

    private const GSM7 = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?"
        . "¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";
    private const GSM7_ERWEITERT = "\f^{}\\[~]|€";

    public static function zeichen(string $text): int
    {
        return mb_strlen($text, 'UTF-8');
    }

    /** Anzahl der SMS-Teile, in die das Netz den Text zerlegt. */
    public static function teile(string $text): int
    {
        if ($text === '') {
            return 1;
        }
        $septette = self::septette($text);
        if ($septette !== null) {
            return $septette <= 160 ? 1 : (int) ceil($septette / 153);
        }
        // UCS-2: gezählt wird in UTF-16-Einheiten (Emoji belegen zwei).
        $einheiten = intdiv(strlen(mb_convert_encoding($text, 'UTF-16BE', 'UTF-8')), 2);
        return $einheiten <= 70 ? 1 : (int) ceil($einheiten / 67);
    }

    /** Länge in GSM-7-Septetten oder null, wenn der Text UCS-2 braucht. */
    private static function septette(string $text): ?int
    {
        $anzahl = 0;
        foreach (mb_str_split($text, 1, 'UTF-8') as $zeichen) {
            if (mb_strpos(self::GSM7, $zeichen, 0, 'UTF-8') !== false) {
                $anzahl += 1;
            } elseif (mb_strpos(self::GSM7_ERWEITERT, $zeichen, 0, 'UTF-8') !== false) {
                $anzahl += 2;
            } else {
                return null;
            }
        }
        return $anzahl;
    }
}
