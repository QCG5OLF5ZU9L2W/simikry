<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

namespace Simikry\Fassade;

use Simikry\Anfrage;
use Simikry\Antwort;
use Simikry\Mandanten;
use Simikry\Meldung;
use Simikry\Nummer;
use Simikry\Sms;
use Simikry\Status;
use Simikry\Ueberlauf;
use Simikry\Warteschlange;

/**
 * Twilio-kompatible Schnittstelle (Programmable Messaging, API 2010-04-01).
 *
 *   POST /2010-04-01/Accounts/{AccountSid}/Messages.json   senden
 *   GET  /2010-04-01/Accounts/{AccountSid}/Messages/{Sid}.json   abfragen
 *
 * Zugang: Basic Auth mit AccountSid ("AC" + Kennung des Mandanten) und
 * AuthToken (Schlüssel des Mandanten). Statusmeldungen gehen als Formular an
 * StatusCallback und tragen die Signatur im Kopf X-Twilio-Signature.
 *
 * Nicht nachgebildet: MMS (MediaUrl), Messaging Services, Zeitversand,
 * Listen, Ändern und Löschen, API-Keys (SK…).
 */
final class Twilio implements Fassade
{
    public const API = '2010-04-01';

    private const STATUS = [
        Status::ANGENOMMEN => 'queued',
        Status::IN_ARBEIT => 'sending',
        Status::GESENDET => 'sent',
        Status::ZUGESTELLT => 'delivered',
        Status::NICHT_ZUGESTELLT => 'undelivered',
        Status::ABGELEHNT => 'failed',
    ];

    public function __construct(
        private Mandanten $mandanten,
        private Warteschlange $warteschlange,
        private bool $meldungNurHttps = false,
    ) {
    }

    public function name(): string
    {
        return 'twilio';
    }

    public function bearbeite(Anfrage $anfrage): ?Antwort
    {
        $basis = '#^/' . self::API . '/Accounts/([^/]+)/Messages';
        if (preg_match($basis . '\.json$#', $anfrage->pfad, $treffer) === 1) {
            $mandant = $this->anmelden($anfrage, $treffer[1]);
            if ($mandant === null) {
                return $this->fehler(401, 20003, 'Authenticate');
            }
            return match ($anfrage->methode) {
                'POST' => $this->senden($anfrage, $mandant),
                default => $this->fehler(405, 20004, 'Method not allowed'),
            };
        }
        if (preg_match($basis . '/(SM[0-9a-fA-F]{32})\.json$#', $anfrage->pfad, $treffer) === 1) {
            $mandant = $this->anmelden($anfrage, $treffer[1]);
            if ($mandant === null) {
                return $this->fehler(401, 20003, 'Authenticate');
            }
            if ($anfrage->methode !== 'GET') {
                return $this->fehler(405, 20004, 'Method not allowed');
            }
            $nachricht = $this->warteschlange->hole(substr($treffer[2], 2), (int) $mandant['id']);
            if ($nachricht === null || $nachricht['fassade'] !== $this->name()) {
                return $this->fehler(404, 20404, 'The requested resource ' . $anfrage->pfad . ' was not found');
            }
            return Antwort::json(200, $this->darstellung($nachricht, $mandant));
        }
        if (str_starts_with($anfrage->pfad, '/' . self::API . '/')) {
            return $this->fehler(404, 20404, 'The requested resource ' . $anfrage->pfad . ' was not found');
        }
        return null;
    }

    /** @return array<string, mixed>|null */
    private function anmelden(Anfrage $anfrage, string $sidImPfad): ?array
    {
        $zugang = $anfrage->basicAuth();
        if ($zugang === null || !hash_equals($zugang[0], $sidImPfad) || !str_starts_with($zugang[0], 'AC')) {
            // Trotzdem rechnen, damit die Antwortzeit nichts verrät.
            $this->mandanten->pruefe('', '');
            return null;
        }
        return $this->mandanten->pruefe(substr($zugang[0], 2), $zugang[1]);
    }

    /** @param array<string, mixed> $mandant */
    private function senden(Anfrage $anfrage, array $mandant): Antwort
    {
        if ($anfrage->zuGross) {
            return $this->fehler(413, 21617, 'The concatenated message body exceeds the 1600 character limit');
        }
        $an = $anfrage->feld('To');
        $von = $anfrage->feld('From');
        $text = $anfrage->feld('Body');
        $callback = $anfrage->feld('StatusCallback');

        if ($an === null || $an === '') {
            return $this->fehler(400, 21604, "A 'To' phone number is required.");
        }
        $nummer = Nummer::e164($an);
        if ($nummer === null) {
            return $this->fehler(400, 21211, "The 'To' number is not a valid phone number.");
        }
        if ($von === null || $von === '') {
            return $this->fehler(400, 21603, "A 'From' phone number is required.");
        }
        if (strlen($von) > 64) {
            return $this->fehler(400, 21212, "The 'From' number is not a valid phone number.");
        }
        if ($text === null || $text === '') {
            return $this->fehler(400, 21602, 'Message body is required.');
        }
        if (!mb_check_encoding($text, 'UTF-8') || Sms::zeichen($text) > Sms::MAX_ZEICHEN) {
            return $this->fehler(400, 21617, 'The concatenated message body exceeds the 1600 character limit');
        }
        if ($callback !== null && $callback !== '' && !Meldung::adresseGueltig($callback, $this->meldungNurHttps)) {
            return $this->fehler(400, 21609, "The 'StatusCallback' URL is not a valid URL.");
        }

        try {
            [$nachricht] = $this->warteschlange->annehmen(
                $mandant,
                $this->name(),
                $nummer,
                $text,
                $von,
                null, // S3: Twilio kennt keine eigene Referenz
                $callback !== null && $callback !== '' ? $callback : null,
            );
        } catch (Ueberlauf) {
            return $this->fehler(429, 20429, 'Too Many Requests');
        }
        return Antwort::json(201, $this->darstellung($nachricht, $mandant));
    }

    public function meldung(array $nachricht, array $mandant, string $status): ?array
    {
        $url = (string) ($nachricht['callback_url'] ?? '');
        if ($url === '' || !isset(self::STATUS[$status])) {
            return null;
        }
        $sid = 'SM' . $nachricht['id'];
        $felder = [
            'AccountSid' => 'AC' . $mandant['kennung'],
            'ApiVersion' => self::API,
            'From' => (string) $nachricht['absender'],
            'MessageSid' => $sid,
            'MessageStatus' => self::STATUS[$status],
            'SmsSid' => $sid,
            'SmsStatus' => self::STATUS[$status],
            'To' => (string) $nachricht['an'],
        ];
        if ($status === Status::ABGELEHNT || $status === Status::NICHT_ZUGESTELLT) {
            $felder['ErrorCode'] = '30008';
        }
        return [
            'url' => $url,
            'kopf' => [
                'Content-Type' => 'application/x-www-form-urlencoded; charset=utf-8',
                'X-Twilio-Signature' => self::signatur($url, $felder, $this->mandanten->schluessel($mandant)),
            ],
            'koerper' => http_build_query($felder),
        ];
    }

    /**
     * Signatur wie beim Anbieter: Adresse, dahinter alle Felder nach Namen
     * sortiert als Name und Wert, HMAC-SHA1 mit dem AuthToken, Base64.
     *
     * @param array<string, string> $felder
     */
    public static function signatur(string $url, array $felder, string $authToken): string
    {
        ksort($felder, SORT_STRING);
        $stoff = $url;
        foreach ($felder as $name => $wert) {
            $stoff .= $name . $wert;
        }
        return base64_encode(hash_hmac('sha1', $stoff, $authToken, true));
    }

    /**
     * @param array<string, mixed> $nachricht
     * @param array<string, mixed> $mandant
     * @return array<string, mixed>
     */
    private function darstellung(array $nachricht, array $mandant): array
    {
        $konto = 'AC' . $mandant['kennung'];
        $sid = 'SM' . $nachricht['id'];
        $uri = '/' . self::API . '/Accounts/' . $konto . '/Messages/' . $sid;
        $fehler = $nachricht['status'] === Status::ABGELEHNT || $nachricht['status'] === Status::NICHT_ZUGESTELLT;
        return [
            'account_sid' => $konto,
            'api_version' => self::API,
            'body' => $nachricht['text'],
            'date_created' => self::datum((int) $nachricht['erstellt']),
            'date_sent' => $nachricht['gesendet'] !== null ? self::datum((int) $nachricht['gesendet']) : null,
            'date_updated' => self::datum((int) $nachricht['geaendert']),
            'direction' => 'outbound-api',
            'error_code' => $fehler ? 30008 : null,
            'error_message' => $fehler ? 'Unknown error' : null,
            'from' => $nachricht['absender'],
            'messaging_service_sid' => null,
            'num_media' => '0',
            'num_segments' => (string) $nachricht['teile'],
            'price' => null,
            'price_unit' => null,
            'sid' => $sid,
            'status' => self::STATUS[$nachricht['status']] ?? 'queued',
            'subresource_uris' => ['media' => $uri . '/Media.json'],
            'to' => $nachricht['an'],
            'uri' => $uri . '.json',
        ];
    }

    private static function datum(int $zeit): string
    {
        return gmdate('D, d M Y H:i:s', $zeit) . ' +0000';
    }

    private function fehler(int $status, int $code, string $text): Antwort
    {
        $kopf = $status === 401 ? ['WWW-Authenticate' => 'Basic realm="SIMIKRY API"'] : [];
        return Antwort::json($status, [
            'code' => $code,
            'message' => $text,
            'more_info' => 'https://www.twilio.com/docs/errors/' . $code,
            'status' => $status,
        ], $kopf);
    }
}
