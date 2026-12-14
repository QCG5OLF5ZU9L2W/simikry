<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

use PDO;

final class Mandanten
{
    public function __construct(private PDO $pdo, private string $geheimnis)
    {
    }

    /** @return array<string, mixed> */
    public function anlegen(string $name, string $geraet): array
    {
        $kennung = bin2hex(random_bytes(16));
        $this->pdo->prepare(
            'INSERT INTO mandanten (kennung, name, geraet, erstellt) VALUES (?, ?, ?, ?)'
        )->execute([$kennung, $name, $geraet, time()]);
        return $this->finde($kennung);
    }

    /** @return array<string, mixed>|null */
    public function finde(string $kennung): ?array
    {
        $abfrage = $this->pdo->prepare('SELECT * FROM mandanten WHERE kennung = ?');
        $abfrage->execute([strtolower($kennung)]);
        return $abfrage->fetch() ?: null;
    }

    /** @return array<string, mixed>|null */
    public function nachId(int $id): ?array
    {
        $abfrage = $this->pdo->prepare('SELECT * FROM mandanten WHERE id = ?');
        $abfrage->execute([$id]);
        return $abfrage->fetch() ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function liste(): array
    {
        return $this->pdo->query('SELECT * FROM mandanten ORDER BY id')->fetchAll();
    }

    /**
     * Schlüssel eines Mandanten (S2): abgeleitet, nicht gespeichert.
     * 32 Hex-Zeichen, damit er in jedes Anbieterformat passt.
     *
     * @param array<string, mixed> $mandant
     */
    public function schluessel(array $mandant): string
    {
        $stoff = $mandant['kennung'] . '|' . $mandant['schluessel_version'];
        return substr(hash_hmac('sha256', $stoff, $this->geheimnis), 0, 32);
    }

    /**
     * Prüft Kennung und Schlüssel. Auch bei unbekannter Kennung wird gerechnet
     * und verglichen, damit die Antwortzeit nichts verrät.
     *
     * @return array<string, mixed>|null
     */
    public function pruefe(string $kennung, string $schluessel): ?array
    {
        $mandant = preg_match('/^[0-9a-fA-F]{32}$/', $kennung) === 1 ? $this->finde($kennung) : null;
        $soll = $this->schluessel($mandant ?? ['kennung' => str_repeat('0', 32), 'schluessel_version' => 0]);
        $gleich = hash_equals($soll, $schluessel);
        if ($mandant === null || !$gleich || (int) $mandant['aktiv'] !== 1) {
            return null;
        }
        return $mandant;
    }

    public function schluesselErneuern(string $kennung): bool
    {
        $befehl = $this->pdo->prepare(
            'UPDATE mandanten SET schluessel_version = schluessel_version + 1 WHERE kennung = ?'
        );
        $befehl->execute([strtolower($kennung)]);
        return $befehl->rowCount() === 1;
    }

    public function aktivSetzen(string $kennung, bool $aktiv): bool
    {
        $befehl = $this->pdo->prepare('UPDATE mandanten SET aktiv = ? WHERE kennung = ?');
        $befehl->execute([$aktiv ? 1 : 0, strtolower($kennung)]);
        return $befehl->rowCount() === 1;
    }
}
