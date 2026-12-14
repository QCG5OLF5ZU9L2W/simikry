<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

/** Schickt eine Statusmeldung an die Adresse, die der Client mitgegeben hat. */
final class Meldung
{
    public static function adresseGueltig(string $url, bool $nurHttps = false): bool
    {
        if (strlen($url) > 2000 || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $teile = parse_url($url);
        $schema = strtolower((string) ($teile['scheme'] ?? ''));
        if (empty($teile['host']) || isset($teile['user']) || isset($teile['pass'])) {
            return false;
        }
        return $schema === 'https' || (!$nurHttps && $schema === 'http');
    }

    /**
     * @param array<string, string> $kopf
     * @return bool true bei einer Antwort mit 2xx
     */
    public static function senden(string $url, array $kopf, string $koerper, int $zeitlimit = 10): bool
    {
        $zeilen = [];
        foreach ($kopf as $name => $wert) {
            $zeilen[] = $name . ': ' . $wert;
        }
        $verbindung = curl_init($url);
        curl_setopt_array($verbindung, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $koerper,
            CURLOPT_HTTPHEADER => $zeilen,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => $zeitlimit,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_USERAGENT => 'SIMIKRY',
        ]);
        curl_exec($verbindung);
        $code = (int) curl_getinfo($verbindung, CURLINFO_RESPONSE_CODE);
        return $code >= 200 && $code < 300;
    }
}
