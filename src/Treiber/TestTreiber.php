<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry\Treiber;

/**
 * Testtreiber (G15): sendet nichts. Er nimmt an, zählt und meldet das
 * eingestellte Verhalten. Damit lassen sich Kern und Fassaden ohne Gerät bauen
 * und eine Installation ohne SIM ausprobieren.
 *
 * Einstellungen in [geraet.<name>]:
 *   verhalten = ok | abgelehnt | ausfall
 *   datei     = Pfad; je Sendung eine Zeile mit Kennung und Teilen (ohne Nummer und Text)
 */
final class TestTreiber implements Treiber
{
    /** @param array<string, mixed> $einstellungen */
    public function __construct(private array $einstellungen = [])
    {
    }

    public function senden(array $nachricht): Ergebnis
    {
        $verhalten = (string) ($this->einstellungen['verhalten'] ?? 'ok');
        $datei = (string) ($this->einstellungen['datei'] ?? '');
        if ($datei !== '') {
            $zeile = json_encode([
                'zeit' => time(),
                'id' => $nachricht['id'],
                'teile' => (int) $nachricht['teile'],
                'verhalten' => $verhalten,
            ]);
            file_put_contents($datei, $zeile . "\n", FILE_APPEND | LOCK_EX);
        }
        return match ($verhalten) {
            'abgelehnt' => Ergebnis::abgelehnt('test_abgelehnt'),
            'ausfall' => Ergebnis::ausfall('test_ausfall'),
            default => Ergebnis::gesendet('test-' . substr((string) $nachricht['id'], 0, 12)),
        };
    }

    public function zustand(): array
    {
        return ['online' => true, 'signal' => null, 'sim' => null, 'betreiber' => 'Testtreiber'];
    }

    public function faehigkeiten(): array
    {
        return ['zustellbericht' => false, 'eingang' => false, 'alphanum_absender' => false, 'zeitversetzt' => false];
    }
}
