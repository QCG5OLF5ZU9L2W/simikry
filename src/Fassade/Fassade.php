<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry\Fassade;

use Simikry\Anfrage;
use Simikry\Antwort;

/** Nordseite: bildet die Schnittstelle eines Anbieters nach (G3). */
interface Fassade
{
    public function name(): string;

    /** Beantwortet die Anfrage oder gibt null zurück, wenn der Pfad nicht zu dieser Fassade gehört. */
    public function bearbeite(Anfrage $anfrage): ?Antwort;

    /**
     * Statusmeldung im Format des Anbieters.
     *
     * @param array<string, mixed> $nachricht
     * @param array<string, mixed> $mandant
     * @return array{url: string, kopf: array<string, string>, koerper: string}|null
     */
    public function meldung(array $nachricht, array $mandant, string $status): ?array;
}
