<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

use PDO;
use Simikry\Fassade\Fassade;
use Simikry\Fassade\Twilio;

/** Baut den Kern zusammen und verteilt Anfragen an die Fassaden. */
final class App
{
    public readonly PDO $pdo;
    public readonly Mandanten $mandanten;
    public readonly Warteschlange $warteschlange;
    public readonly Geraete $geraete;
    /** @var array<string, Fassade> */
    public readonly array $fassaden;

    public function __construct(public readonly Konfig $konfig)
    {
        $this->pdo = Datenbank::oeffnen($konfig->datenbank());
        $this->mandanten = new Mandanten($this->pdo, $konfig->geheimnis());
        $this->warteschlange = new Warteschlange($this->pdo, $konfig->zahl('allgemein', 'warteschlange_max', 1000));
        $this->geraete = new Geraete($konfig->geraete());
        $nurHttps = (bool) $konfig->wert('allgemein', 'meldung_nur_https', false);
        $twilio = new Twilio($this->mandanten, $this->warteschlange, $nurHttps);
        $this->fassaden = [$twilio->name() => $twilio];
    }

    public static function version(): string
    {
        return trim((string) @file_get_contents(dirname(__DIR__) . '/VERSION')) ?: 'unbekannt';
    }

    public function bearbeite(Anfrage $anfrage): Antwort
    {
        try {
            if ($anfrage->pfad === '/simikry/zustand' && $anfrage->methode === 'GET') {
                $bereit = Datenbank::stand($this->pdo) === Datenbank::aktuell();
                return Antwort::json($bereit ? 200 : 503, ['ok' => $bereit, 'version' => self::version()]);
            }
            foreach ($this->fassaden as $fassade) {
                $antwort = $fassade->bearbeite($anfrage);
                if ($antwort !== null) {
                    return $antwort;
                }
            }
            return Antwort::json(404, ['fehler' => 'nicht gefunden']);
        } catch (\Throwable $fehler) {
            // Nur Art und Ort, nie Inhalte der Anfrage.
            Protokoll::schreibe('Fehler ' . $fehler::class . ' in ' . basename($fehler->getFile()) . ':' . $fehler->getLine());
            return Antwort::json(500, ['fehler' => 'interner Fehler']);
        }
    }
}
