<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry\Treiber;

/**
 * Südseite: Was ein Endgerät können muss. Eingang (eingang_abholen,
 * eingang_parsen) kommt mit Version 0.5.
 */
interface Treiber
{
    /**
     * @param array<string, mixed> $nachricht Felder: id, an (E.164 mit +), text, absender, teile
     */
    public function senden(array $nachricht): Ergebnis;

    /** @return array{online: bool, signal: ?int, sim: ?string, betreiber: ?string} */
    public function zustand(): array;

    /** @return array{zustellbericht: bool, eingang: bool, alphanum_absender: bool, zeitversetzt: bool} */
    public function faehigkeiten(): array;
}
