<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

use RuntimeException;
use Simikry\Treiber\TestTreiber;
use Simikry\Treiber\Treiber;

/** Geräte aus der Konfiguration. Neue Treiber werden in TREIBER eingetragen. */
final class Geraete
{
    /** @var array<string, class-string<Treiber>> */
    public const TREIBER = [
        'test' => TestTreiber::class,
    ];

    /** @var array<string, Treiber> */
    private array $offen = [];

    /** @param array<string, array<string, mixed>> $einstellungen Gerätename => Einstellungen */
    public function __construct(private array $einstellungen)
    {
    }

    public function gibt(string $name): bool
    {
        return isset($this->einstellungen[$name]);
    }

    /** @return list<string> */
    public function namen(): array
    {
        return array_keys($this->einstellungen);
    }

    public function treiber(string $name): Treiber
    {
        if (isset($this->offen[$name])) {
            return $this->offen[$name];
        }
        $einstellungen = $this->einstellungen[$name] ?? throw new RuntimeException('Gerät unbekannt: ' . $name);
        $art = (string) ($einstellungen['treiber'] ?? '');
        $klasse = self::TREIBER[$art] ?? throw new RuntimeException('Treiber unbekannt: ' . $art);
        return $this->offen[$name] = new $klasse($einstellungen);
    }

    /** Für Tests: einen fertigen Treiber einsetzen. */
    public function setze(string $name, Treiber $treiber): void
    {
        $this->einstellungen[$name] ??= ['treiber' => 'test'];
        $this->offen[$name] = $treiber;
    }

    /** Mindestabstand zwischen zwei Sendungen in Millisekunden (S6). */
    public function abstandMs(string $name): int
    {
        return max(0, (int) ($this->einstellungen[$name]['abstand_ms'] ?? 0));
    }
}
