<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

use PDO;
use PDOException;

final class Warteschlange
{
    /** Wartezeiten vor Versuch 2, 3, 4, 5 in Sekunden (S5). */
    public const WARTEN_SENDEN = [30, 120, 600, 1800];
    public const WARTEN_MELDUNG = [30, 120, 600, 1800, 3600];
    /** Nach so vielen Sekunden gilt „in Arbeit“ als abgebrochen (S4). */
    public const ABBRUCH_NACH = 600;

    public function __construct(private PDO $pdo, private int $maxOffen = 1000)
    {
    }

    /**
     * Nimmt eine Nachricht an. Mit gleicher Referenz desselben Mandanten kommt
     * die schon vorhandene Nachricht zurück (Idempotenz).
     *
     * @param array<string, mixed> $mandant
     * @return array{0: array<string, mixed>, 1: bool} Nachricht und „neu angelegt“
     */
    public function annehmen(
        array $mandant,
        string $fassade,
        string $an,
        string $text,
        ?string $absender = null,
        ?string $referenz = null,
        ?string $callbackUrl = null,
    ): array {
        $mandantId = (int) $mandant['id'];
        if ($referenz !== null) {
            $vorhanden = $this->nachReferenz($mandantId, $referenz);
            if ($vorhanden !== null) {
                return [$vorhanden, false];
            }
        }
        $offen = $this->pdo->prepare(
            "SELECT COUNT(*) FROM nachrichten WHERE mandant_id = ? AND status IN ('angenommen', 'in_arbeit')"
        );
        $offen->execute([$mandantId]);
        if ((int) $offen->fetchColumn() >= $this->maxOffen) {
            throw new Ueberlauf('Zu viele offene Nachrichten');
        }

        $id = bin2hex(random_bytes(16));
        $jetzt = time();
        try {
            $this->pdo->prepare(
                'INSERT INTO nachrichten (id, mandant_id, fassade, an, absender, text, teile, status,
                    referenz, callback_url, naechster_versuch, erstellt, geaendert)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $id, $mandantId, $fassade, $an, $absender, $text, Sms::teile($text), Status::ANGENOMMEN,
                $referenz ?? $id, $callbackUrl, $jetzt, $jetzt, $jetzt,
            ]);
        } catch (PDOException $fehler) {
            // Zwei gleichzeitige Anfragen mit derselben Referenz: die zweite bekommt die erste.
            $vorhanden = $referenz !== null ? $this->nachReferenz($mandantId, $referenz) : null;
            if ($vorhanden === null) {
                throw $fehler;
            }
            return [$vorhanden, false];
        }
        return [$this->hole($id), true];
    }

    /** @return array<string, mixed>|null */
    public function hole(string $id, ?int $mandantId = null): ?array
    {
        $abfrage = $this->pdo->prepare('SELECT * FROM nachrichten WHERE id = ?');
        $abfrage->execute([strtolower($id)]);
        $nachricht = $abfrage->fetch() ?: null;
        if ($nachricht !== null && $mandantId !== null && (int) $nachricht['mandant_id'] !== $mandantId) {
            return null;
        }
        return $nachricht;
    }

    /** @return array<string, mixed>|null */
    private function nachReferenz(int $mandantId, string $referenz): ?array
    {
        $abfrage = $this->pdo->prepare('SELECT * FROM nachrichten WHERE mandant_id = ? AND referenz = ?');
        $abfrage->execute([$mandantId, $referenz]);
        return $abfrage->fetch() ?: null;
    }

    /**
     * Teilt dem Arbeiter die nächste fällige Nachricht zu und setzt sie auf „in Arbeit“.
     *
     * @param list<string> $gesperrteGeraete Geräte, deren Mindestabstand noch läuft
     * @return array<string, mixed>|null
     */
    public function naechste(array $gesperrteGeraete = []): ?array
    {
        $jetzt = time();
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $platzhalter = implode(',', array_fill(0, count($gesperrteGeraete), '?'));
            $abfrage = $this->pdo->prepare(
                "SELECT n.id FROM nachrichten n JOIN mandanten m ON m.id = n.mandant_id
                 WHERE n.status = 'angenommen' AND n.naechster_versuch <= ?"
                . ($platzhalter !== '' ? " AND m.geraet NOT IN ($platzhalter)" : '')
                . ' ORDER BY n.naechster_versuch, n.erstellt LIMIT 1'
            );
            $abfrage->execute([$jetzt, ...$gesperrteGeraete]);
            $id = $abfrage->fetchColumn();
            if ($id === false) {
                $this->pdo->exec('COMMIT');
                return null;
            }
            $this->pdo->prepare(
                "UPDATE nachrichten SET status = 'in_arbeit', versuche = versuche + 1, geaendert = ? WHERE id = ?"
            )->execute([$jetzt, $id]);
            $this->pdo->exec('COMMIT');
        } catch (\Throwable $fehler) {
            $this->pdo->exec('ROLLBACK');
            throw $fehler;
        }
        return $this->hole((string) $id);
    }

    /** Trägt einen Endstand oder Zwischenstand ein und stellt die Statusmeldung ein. */
    public function ergebnis(string $id, string $status, ?string $geraeteId = null, ?string $fehlercode = null): void
    {
        $jetzt = time();
        $this->pdo->exec('BEGIN IMMEDIATE');
        try {
            $this->pdo->prepare(
                'UPDATE nachrichten SET status = ?, geraete_id = COALESCE(?, geraete_id), fehlercode = ?,
                    geaendert = ?, gesendet = CASE WHEN ? THEN ? ELSE gesendet END
                 WHERE id = ?'
            )->execute([
                $status, $geraeteId, $fehlercode, $jetzt,
                $status === Status::GESENDET ? 1 : 0, $jetzt, $id,
            ]);
            $this->pdo->prepare(
                'INSERT INTO meldungen (nachricht_id, status, naechster_versuch)
                 SELECT id, ?, ? FROM nachrichten WHERE id = ? AND callback_url IS NOT NULL'
            )->execute([$status, $jetzt, $id]);
            $this->pdo->exec('COMMIT');
        } catch (\Throwable $fehler) {
            $this->pdo->exec('ROLLBACK');
            throw $fehler;
        }
    }

    /**
     * Stellt eine Nachricht nach einem vorübergehenden Fehler zurück.
     * Gibt false zurück, wenn die Versuche aufgebraucht sind.
     *
     * @param array<string, mixed> $nachricht
     */
    public function zurueckstellen(array $nachricht): bool
    {
        $versuch = (int) $nachricht['versuche'];
        if ($versuch > count(self::WARTEN_SENDEN)) {
            return false;
        }
        $this->pdo->prepare(
            "UPDATE nachrichten SET status = 'angenommen', naechster_versuch = ?, geaendert = ? WHERE id = ?"
        )->execute([time() + self::WARTEN_SENDEN[$versuch - 1], time(), $nachricht['id']]);
        return true;
    }

    /**
     * Nachrichten, die seit einem Absturz „in Arbeit“ hängen, werden abgelehnt (S4).
     *
     * @return int Anzahl
     */
    public function abgebrocheneMelden(): int
    {
        $abfrage = $this->pdo->prepare("SELECT id FROM nachrichten WHERE status = 'in_arbeit' AND geaendert < ?");
        $abfrage->execute([time() - self::ABBRUCH_NACH]);
        $ids = $abfrage->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            $this->ergebnis((string) $id, Status::ABGELEHNT, null, 'abbruch');
        }
        return count($ids);
    }

    /** @return array<string, mixed>|null fällige Statusmeldung samt Nachricht */
    public function naechsteMeldung(): ?array
    {
        $abfrage = $this->pdo->prepare(
            'SELECT * FROM meldungen WHERE erledigt = 0 AND naechster_versuch <= ? ORDER BY id LIMIT 1'
        );
        $abfrage->execute([time()]);
        return $abfrage->fetch() ?: null;
    }

    /** @param array<string, mixed> $meldung */
    public function meldungErledigt(array $meldung, bool $erfolg): void
    {
        $versuch = (int) $meldung['versuche'] + 1;
        if ($erfolg || $versuch > count(self::WARTEN_MELDUNG)) {
            $this->pdo->prepare('UPDATE meldungen SET erledigt = ?, versuche = ? WHERE id = ?')
                ->execute([$erfolg ? 1 : 2, $versuch, $meldung['id']]);
            return;
        }
        $this->pdo->prepare('UPDATE meldungen SET versuche = ?, naechster_versuch = ? WHERE id = ?')
            ->execute([$versuch, time() + self::WARTEN_MELDUNG[$versuch - 1], $meldung['id']]);
    }

    /** Löscht abgeschlossene Nachrichten nach Ablauf der Aufbewahrung (S7). */
    public function aufraeumen(int $tage): int
    {
        $befehl = $this->pdo->prepare(
            "DELETE FROM nachrichten WHERE status NOT IN ('angenommen', 'in_arbeit') AND geaendert < ?"
        );
        $befehl->execute([time() - $tage * 86400]);
        return $befehl->rowCount();
    }

    /** @return array<string, int> Anzahl je Status */
    public function zaehlung(): array
    {
        return $this->pdo->query('SELECT status, COUNT(*) FROM nachrichten GROUP BY status')
            ->fetchAll(PDO::FETCH_KEY_PAIR);
    }
}
