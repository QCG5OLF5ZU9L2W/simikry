# SIMIKRY – Arbeitsgrundlage

SIMIKRY ist ein SMS-Gateway zum Selbstbetrieb. Nach außen bildet es die
Schnittstellen großer SMS-Anbieter nach (Fassaden), nach innen spricht es über
Treiber mit Endgeräten. Lizenz: AGPL-3.0-or-later.

Die Entscheidungen G1–G18 stehen in `sms-gateway/API-RECHERCHE.md` (Projekt
„OCR Pipeline“). Hier stehen keine echten Telefonnummern, keine Token und keine
Passwörter. Das gilt auch für Chat, Tests und Repository.

## Arbeitsregeln

- Antworten auf Deutsch, knapp. **Erst dokumentieren, bauen nur auf „bau“,
  mergen nur auf „merge“.**
- Die Doku wird nur ergänzt. Neue Entscheidungen bekommen eine S-Nummer in
  diesem Dokument, mit Datum.
- Vor dem Commit laufen alle Suiten einzeln grün: `bash tests/alle.sh`.
- PHP ohne Fremdpakete, kein Composer (G16). Zielversion PHP 8.6 (G13).
- Logs enthalten nie Nummern, Texte oder Zugangsdaten, nur Kennungen,
  Teile-Anzahl und Fehlercodes.
- Nachgebildet wird nur die Schnittstelle eines Anbieters, nicht sein
  Markenauftritt. Herstellernamen nur beschreibend, keine Logos.
- Neue Programmdatei unter `src/`, `public/` oder `bin/`: Das Paket nimmt die
  Verzeichnisse ganz mit, eine Liste gibt es nicht. `tests/test_paket.php`
  prüft, dass jede Datei im Paket liegt.

## Aufbau

```
public/index.php         Einstieg für PHP-FPM
bin/simikry              Verwaltung und Arbeiter (PHP-CLI)
src/App.php              Routen, Fehlerbehandlung
src/Anfrage.php, Antwort.php  HTTP-Anfrage und -Antwort
src/Konfig.php           /etc/simikry/simikry.ini
src/Datenbank.php        SQLite, Schema über user_version
src/Mandanten.php        Mandanten und abgeleitete Schlüssel
src/Warteschlange.php    annehmen, Idempotenz, Zuteilung, Ergebnis
src/Arbeiter.php         sendet über Treiber, Wiederholungen, Meldungen
src/Meldung.php          Statusmeldung per HTTP an den Client
src/Nummer.php           E.164
src/Sms.php              Teile zählen (GSM-7, UCS-2)
src/Status.php           neutrale Statuswerte
src/Protokoll.php        Log ohne Nummern und Texte
src/Geraete.php          Geräte aus der Konfiguration, Treiber-Fabrik
src/Treiber/             Treiber.php (Schnittstelle), Ergebnis.php, TestTreiber.php
src/Fassade/             Fassade.php (Schnittstelle), Twilio.php
paket/                   Dateien für das Debian-Paket
werkzeuge/paket-bauen.sh baut simikry_<version>_all.deb
installer/install.sh     Installation per curl | bash
tests/                   eigene kleine Testhilfe, keine Fremdpakete
```

Laufzeit (G18): nginx → PHP-FPM nimmt an und schreibt in SQLite. Der Dienst
`simikry-arbeiter.service` (PHP-CLI) arbeitet die Warteschlange ab, ruft den
Treiber auf, wiederholt und schickt Statusmeldungen.

## Entscheidungen beim Bau

- **S1 (2026-12-14)** Bezeichner und Doku auf Deutsch, wie die neutrale
  Schnittstelle in der Recherche (`senden`, `referenz`, `zustand`).
- **S2** Schlüssel der Mandanten werden **nicht gespeichert**, sondern aus
  `kennung`, `schluessel_version` und der Datei `/etc/simikry/geheimnis`
  abgeleitet (HMAC-SHA256). Grund: Die Twilio-Fassade muss Statusmeldungen mit
  dem AuthToken signieren, ein Hash reicht dafür nicht. Eine kopierte Datenbank
  enthält so keine Zugangsdaten. Erneuern = Version hochzählen.
- **S3** Twilio kennt keine eigene Referenz. Die Fassade vergibt die
  Nachrichten-ID als `referenz`; Idempotenz greift bei Fassaden mit Referenz.
- **S4** Eine Nachricht, die beim Absturz des Arbeiters „in Arbeit“ war, wird
  **nicht** erneut gesendet, sondern nach 10 Minuten als `abgelehnt`
  (`abbruch`) gemeldet. Lieber eine gemeldete Lücke als eine doppelte SMS.
- **S5** Wiederholt wird nur bei vorübergehenden Treiberfehlern, höchstens
  5 Versuche (30 s, 2 min, 10 min, 30 min). Statusmeldungen: 6 Versuche.
- **S6** Ratenbegrenzung in 0.1: je Gerät ein Mindestabstand (`abstand_ms`),
  je Mandant höchstens `warteschlange_max` offene Nachrichten (sonst 429).
- **S7** Nachrichten samt Text werden nach `aufbewahrung_tage` (Standard 30)
  gelöscht.
- **S8** nginx lauscht nach der Installation nur auf `127.0.0.1:8750`. TLS und
  Freigabe nach außen richtet der Betreiber ein.
- **S9** Ein Arbeiter je Installation (SQLite, ein Schreiber für den Versand).

## Versionsplan

| Version | Inhalt | Stand |
|---|---|---|
| 0.1.0 | Kern, Testtreiber, Twilio-Fassade (senden, abfragen, Statusmeldung), Debian-Paket, Installer | gebaut |
| 0.2.0 | Kannel `sendsms` mit `dlr-url` | offen |
| 0.3.0 | Treiber „Teltonika RutOS“ (braucht Firmware-Stand und Modem-Kennung) | offen |
| 0.4.0 | Infobip, Sinch, LOX24 | offen |
| 0.5.0 | Eingang (Polling, danach Push) | offen |
| später | Website (Projektseite und Doku, G2/G9) | offen |

## Tests

`bash tests/alle.sh` ruft jede Suite einzeln auf:

- `test_kern.php` – Nummern, Teile, Mandanten, Warteschlange, Idempotenz
- `test_twilio.php` – Fassade ohne Webserver
- `test_arbeiter.php` – Versand, Wiederholung, Abbruch, Aufräumen
- `test_http.php` – Ende zu Ende mit `php -S`, Arbeiter und Empfänger für
  Statusmeldungen, Signatur wird nachgerechnet
- `test_paket.php` – Paketbau und Inhalt

Alle Daten in den Tests sind erfunden (Nummern aus `+49 1520 000…`).
