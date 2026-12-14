<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

/** Neutrale Statuswerte des Kerns. Jede Fassade übersetzt sie in ihre eigenen. */
final class Status
{
    public const ANGENOMMEN = 'angenommen';
    public const IN_ARBEIT = 'in_arbeit';
    public const GESENDET = 'gesendet';
    public const ZUGESTELLT = 'zugestellt';
    public const NICHT_ZUGESTELLT = 'nicht_zugestellt';
    public const ABGELEHNT = 'abgelehnt';

    public const OFFEN = [self::ANGENOMMEN, self::IN_ARBEIT];
}
