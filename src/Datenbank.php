<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

use PDO;

final class Datenbank
{
    private const SCHEMA = [
        1 => [
            'CREATE TABLE mandanten (
                id INTEGER PRIMARY KEY,
                kennung TEXT NOT NULL UNIQUE,
                name TEXT NOT NULL,
                geraet TEXT NOT NULL,
                schluessel_version INTEGER NOT NULL DEFAULT 1,
                aktiv INTEGER NOT NULL DEFAULT 1,
                erstellt INTEGER NOT NULL
            )',
            'CREATE TABLE nachrichten (
                id TEXT PRIMARY KEY,
                mandant_id INTEGER NOT NULL REFERENCES mandanten(id),
                fassade TEXT NOT NULL,
                an TEXT NOT NULL,
                absender TEXT,
                text TEXT NOT NULL,
                teile INTEGER NOT NULL,
                status TEXT NOT NULL,
                referenz TEXT NOT NULL,
                callback_url TEXT,
                versuche INTEGER NOT NULL DEFAULT 0,
                naechster_versuch INTEGER NOT NULL,
                fehlercode TEXT,
                geraete_id TEXT,
                erstellt INTEGER NOT NULL,
                geaendert INTEGER NOT NULL,
                gesendet INTEGER,
                UNIQUE (mandant_id, referenz)
            )',
            'CREATE INDEX nachrichten_offen ON nachrichten (status, naechster_versuch)',
            'CREATE TABLE meldungen (
                id INTEGER PRIMARY KEY,
                nachricht_id TEXT NOT NULL REFERENCES nachrichten(id) ON DELETE CASCADE,
                status TEXT NOT NULL,
                versuche INTEGER NOT NULL DEFAULT 0,
                naechster_versuch INTEGER NOT NULL,
                erledigt INTEGER NOT NULL DEFAULT 0
            )',
            'CREATE INDEX meldungen_offen ON meldungen (erledigt, naechster_versuch)',
        ],
    ];

    public static function oeffnen(string $pfad): PDO
    {
        $pdo = new PDO('sqlite:' . $pfad, null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA busy_timeout = 5000');
        $pdo->exec('PRAGMA journal_mode = WAL');
        $pdo->exec('PRAGMA foreign_keys = ON');
        return $pdo;
    }

    /** Bringt das Schema auf den aktuellen Stand. Gibt die Schema-Nummer zurück. */
    public static function einrichten(PDO $pdo): int
    {
        $stand = (int) $pdo->query('PRAGMA user_version')->fetchColumn();
        foreach (self::SCHEMA as $nummer => $befehle) {
            if ($nummer <= $stand) {
                continue;
            }
            $pdo->exec('BEGIN IMMEDIATE');
            foreach ($befehle as $befehl) {
                $pdo->exec($befehl);
            }
            $pdo->exec('PRAGMA user_version = ' . $nummer);
            $pdo->exec('COMMIT');
            $stand = $nummer;
        }
        return $stand;
    }

    public static function stand(PDO $pdo): int
    {
        return (int) $pdo->query('PRAGMA user_version')->fetchColumn();
    }

    public static function aktuell(): int
    {
        return max(array_keys(self::SCHEMA));
    }
}
