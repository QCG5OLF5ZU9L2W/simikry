<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry;

final class Anfrage
{
    public const MAX_KOERPER = 65536;

    /**
     * @param array<string, string> $kopf Namen klein geschrieben
     * @param array<string, mixed> $query
     * @param array<string, mixed> $formular
     */
    public function __construct(
        public readonly string $methode,
        public readonly string $pfad,
        public readonly array $kopf = [],
        public readonly array $query = [],
        public readonly array $formular = [],
        public readonly string $koerper = '',
        public readonly bool $zuGross = false,
    ) {
    }

    public static function ausUmgebung(): self
    {
        $kopf = [];
        foreach ($_SERVER as $name => $wert) {
            if (str_starts_with($name, 'HTTP_')) {
                $kopf[strtolower(str_replace('_', '-', substr($name, 5)))] = (string) $wert;
            }
        }
        if (isset($_SERVER['CONTENT_TYPE'])) {
            $kopf['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        if (!isset($kopf['authorization']) && isset($_SERVER['PHP_AUTH_USER'])) {
            $kopf['authorization'] = 'Basic '
                . base64_encode($_SERVER['PHP_AUTH_USER'] . ':' . ($_SERVER['PHP_AUTH_PW'] ?? ''));
        }
        $laenge = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        $zuGross = $laenge > self::MAX_KOERPER;
        $koerper = $zuGross ? '' : (string) file_get_contents('php://input', false, null, 0, self::MAX_KOERPER + 1);
        if (strlen($koerper) > self::MAX_KOERPER) {
            $zuGross = true;
            $koerper = '';
        }
        $formular = [];
        if (str_starts_with(strtolower($kopf['content-type'] ?? ''), 'application/x-www-form-urlencoded')) {
            parse_str($koerper, $formular);
        }
        $pfad = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
        return new self(
            strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')),
            $pfad === '' ? '/' : $pfad,
            $kopf,
            $_GET,
            $formular,
            $koerper,
            $zuGross,
        );
    }

    /** @return array{0: string, 1: string}|null Benutzer und Kennwort aus Basic Auth */
    public function basicAuth(): ?array
    {
        $wert = $this->kopf['authorization'] ?? '';
        if (stripos($wert, 'basic ') !== 0) {
            return null;
        }
        $klar = base64_decode(trim(substr($wert, 6)), true);
        if ($klar === false || !str_contains($klar, ':')) {
            return null;
        }
        [$benutzer, $kennwort] = explode(':', $klar, 2);
        return [$benutzer, $kennwort];
    }

    public function feld(string $name): ?string
    {
        $wert = $this->formular[$name] ?? null;
        return is_string($wert) ? $wert : null;
    }
}
