<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

use RuntimeException;

final class Konfig
{
    public const STANDARD_PFAD = '/etc/simikry/simikry.ini';

    /** @param array<string, array<string, mixed>> $werte */
    public function __construct(private array $werte)
    {
    }

    public static function laden(?string $pfad = null): self
    {
        $pfad ??= getenv('SIMIKRY_KONFIG') ?: self::STANDARD_PFAD;
        if (!is_file($pfad) || !is_readable($pfad)) {
            throw new RuntimeException('Konfiguration nicht lesbar: ' . $pfad);
        }
        $werte = parse_ini_file($pfad, true, INI_SCANNER_TYPED);
        if ($werte === false) {
            throw new RuntimeException('Konfiguration fehlerhaft: ' . $pfad);
        }
        return new self($werte);
    }

    public function wert(string $abschnitt, string $name, mixed $standard = null): mixed
    {
        return $this->werte[$abschnitt][$name] ?? $standard;
    }

    public function zahl(string $abschnitt, string $name, int $standard): int
    {
        return (int) $this->wert($abschnitt, $name, $standard);
    }

    /** @return array<string, array<string, mixed>> Gerätename => Einstellungen */
    public function geraete(): array
    {
        $geraete = [];
        foreach ($this->werte as $abschnitt => $einstellungen) {
            if (str_starts_with((string) $abschnitt, 'geraet.') && is_array($einstellungen)) {
                $geraete[substr((string) $abschnitt, 7)] = $einstellungen;
            }
        }
        return $geraete;
    }

    public function datenbank(): string
    {
        return (string) $this->wert('allgemein', 'datenbank', '/var/lib/simikry/simikry.sqlite');
    }

    /** Geheimnis, aus dem die Schlüssel der Mandanten abgeleitet werden (S2). */
    public function geheimnis(): string
    {
        $datei = (string) $this->wert('allgemein', 'geheimnis_datei', '/etc/simikry/geheimnis');
        $inhalt = is_readable($datei) ? trim((string) file_get_contents($datei)) : '';
        if (strlen($inhalt) < 32) {
            throw new RuntimeException('Geheimnis fehlt oder ist zu kurz: ' . $datei);
        }
        return $inhalt;
    }
}
