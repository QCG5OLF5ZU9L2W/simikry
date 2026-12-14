<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

use Simikry\Treiber\Ergebnis;

/** Arbeitet die Warteschlange ab: senden, wiederholen, Statusmeldungen, aufräumen (G18). */
final class Arbeiter
{
    private bool $laeuft = true;
    /** @var array<string, float> Gerät => Zeitpunkt der letzten Sendung */
    private array $zuletzt = [];
    private int $aufgeraeumt = 0;

    public function __construct(private App $app)
    {
    }

    public function anhalten(): void
    {
        $this->laeuft = false;
    }

    /** Läuft, bis anhalten() gerufen wird. */
    public function lauf(): void
    {
        Protokoll::schreibe('Arbeiter gestartet, Version ' . App::version());
        while ($this->laeuft) {
            if ($this->runde() === 0) {
                usleep(500000);
            }
            if (function_exists('pcntl_signal_dispatch')) {
                pcntl_signal_dispatch();
            }
        }
        Protokoll::schreibe('Arbeiter beendet');
    }

    /** Eine Runde: höchstens eine Sendung und eine Statusmeldung. Gibt die Anzahl der Arbeiten zurück. */
    public function runde(): int
    {
        $arbeiten = 0;
        if (time() - $this->aufgeraeumt >= 60) {
            $this->aufgeraeumt = time();
            $abgebrochen = $this->app->warteschlange->abgebrocheneMelden();
            if ($abgebrochen > 0) {
                Protokoll::schreibe('abgebrochen gemeldet: ' . $abgebrochen);
            }
            $this->app->warteschlange->aufraeumen($this->app->konfig->zahl('allgemein', 'aufbewahrung_tage', 30));
        }
        $nachricht = $this->app->warteschlange->naechste($this->gesperrteGeraete());
        if ($nachricht !== null) {
            $this->sende($nachricht);
            $arbeiten++;
        }
        $meldung = $this->app->warteschlange->naechsteMeldung();
        if ($meldung !== null) {
            $this->melde($meldung);
            $arbeiten++;
        }
        return $arbeiten;
    }

    /** @return list<string> */
    private function gesperrteGeraete(): array
    {
        $gesperrt = [];
        $jetzt = microtime(true);
        foreach ($this->zuletzt as $geraet => $zeit) {
            if (($jetzt - $zeit) * 1000 < $this->app->geraete->abstandMs($geraet)) {
                $gesperrt[] = $geraet;
            }
        }
        return $gesperrt;
    }

    /** @param array<string, mixed> $nachricht */
    private function sende(array $nachricht): void
    {
        $mandant = $this->app->mandanten->nachId((int) $nachricht['mandant_id']);
        $geraet = (string) ($mandant['geraet'] ?? '');
        try {
            $ergebnis = $this->app->geraete->treiber($geraet)->senden($nachricht);
        } catch (\Throwable $fehler) {
            Protokoll::schreibe('Treiberfehler ' . $fehler::class . ' bei ' . $nachricht['id']);
            $ergebnis = Ergebnis::ausfall('treiberfehler');
        }
        $this->zuletzt[$geraet] = microtime(true);

        $kurz = $nachricht['id'] . ' teile=' . $nachricht['teile'] . ' versuch=' . $nachricht['versuche'];
        if ($ergebnis->voruebergehend && $this->app->warteschlange->zurueckstellen($nachricht)) {
            Protokoll::schreibe('zurückgestellt ' . $kurz . ' fehler=' . $ergebnis->fehlercode);
            return;
        }
        $this->app->warteschlange->ergebnis(
            (string) $nachricht['id'],
            $ergebnis->status,
            $ergebnis->geraeteId,
            $ergebnis->fehlercode,
        );
        Protokoll::schreibe($ergebnis->status . ' ' . $kurz
            . ($ergebnis->fehlercode !== null ? ' fehler=' . $ergebnis->fehlercode : ''));
    }

    /** @param array<string, mixed> $meldung */
    private function melde(array $meldung): void
    {
        $nachricht = $this->app->warteschlange->hole((string) $meldung['nachricht_id']);
        $mandant = $nachricht !== null ? $this->app->mandanten->nachId((int) $nachricht['mandant_id']) : null;
        $fassade = $nachricht !== null ? ($this->app->fassaden[$nachricht['fassade']] ?? null) : null;
        $sendung = $mandant !== null && $fassade !== null
            ? $fassade->meldung($nachricht, $mandant, (string) $meldung['status'])
            : null;
        if ($sendung === null) {
            $this->app->warteschlange->meldungErledigt($meldung, true);
            return;
        }
        $erfolg = Meldung::senden($sendung['url'], $sendung['kopf'], $sendung['koerper']);
        $this->app->warteschlange->meldungErledigt($meldung, $erfolg);
        if (!$erfolg) {
            Protokoll::schreibe('Statusmeldung fehlgeschlagen ' . $meldung['nachricht_id']
                . ' versuch=' . ((int) $meldung['versuche'] + 1));
        }
    }
}
