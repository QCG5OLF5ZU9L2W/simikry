<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry\Treiber;

use Simikry\Status;

final class Ergebnis
{
    /**
     * @param string $status neutraler Status: gesendet oder abgelehnt
     * @param bool $voruebergehend bei Fehlern: Wiederholung sinnvoll (Gerät nicht erreichbar)
     */
    public function __construct(
        public readonly string $status,
        public readonly ?string $geraeteId = null,
        public readonly ?string $fehlercode = null,
        public readonly bool $voruebergehend = false,
    ) {
    }

    public static function gesendet(?string $geraeteId = null): self
    {
        return new self(Status::GESENDET, $geraeteId);
    }

    public static function abgelehnt(string $fehlercode): self
    {
        return new self(Status::ABGELEHNT, null, $fehlercode);
    }

    public static function ausfall(string $fehlercode): self
    {
        return new self(Status::ABGELEHNT, null, $fehlercode, true);
    }
}
