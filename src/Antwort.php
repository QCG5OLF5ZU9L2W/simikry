<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

final class Antwort
{
    /** @param array<string, string> $kopf */
    public function __construct(
        public readonly int $status,
        public readonly string $koerper = '',
        public readonly array $kopf = [],
    ) {
    }

    /** @param array<string, mixed> $daten @param array<string, string> $kopf */
    public static function json(int $status, array $daten, array $kopf = []): self
    {
        return new self(
            $status,
            json_encode($daten, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ['Content-Type' => 'application/json; charset=utf-8'] + $kopf,
        );
    }

    /** @return array<string, mixed> */
    public function daten(): array
    {
        return json_decode($this->koerper, true, 16, JSON_THROW_ON_ERROR);
    }

    public function ausgeben(): void
    {
        http_response_code($this->status);
        foreach ($this->kopf as $name => $wert) {
            header($name . ': ' . $wert);
        }
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo $this->koerper;
    }
}
