# Änderungen

## Entschieden, nicht gebaut

- 0.2.0 Kannel `sendsms` mit `dlr-url` (G12)
- 0.3.0 Treiber „Teltonika RutOS“ (G4; braucht Firmware-Stand und Modem-Kennung, G15)
- 0.4.0 Infobip, Sinch, LOX24 (G6, G12)
- 0.5.0 Eingang (G8)
- Website als Projektseite und Doku (G2, G9)

## 0.1.0 – 2026-12-14

Erste Version: Kern, Testtreiber, Twilio-kompatible Schnittstelle.

- Kern: Mandanten mit abgeleiteten Schlüsseln (S2), Warteschlange in SQLite,
  Idempotenz über `referenz`, Wiederholung bei Ausfall des Geräts (S5),
  Mindestabstand je Gerät und Obergrenze offener Nachrichten (S6), Löschen nach
  Aufbewahrungsfrist (S7).
- Arbeiter als eigener Dienst (G18). Abgebrochene Sendungen werden gemeldet,
  nicht wiederholt (S4).
- Testtreiber (G15): sendet nichts, meldet `gesendet`, `abgelehnt` oder `ausfall`.
- Twilio-kompatibel: Nachricht senden, Nachricht abfragen, Statusmeldung an
  `StatusCallback` mit `X-Twilio-Signature`.
- Debian-Paket und Installer (G14), nginx mit PHP-FPM (G18).

Abweichungen und Grenzen:

- Geprüft mit PHP 8.3.6, nicht mit PHP 8.6 (in der Bauumgebung nicht vorhanden).
  Der Code nutzt nichts, was es erst ab 8.6 gibt.
- Paket und Installer sind gebaut und im Inhalt geprüft, aber auf keinem
  Debian-System installiert worden.
- `LICENSE` enthält noch nicht den vollen Lizenztext.
  Nachtrag 2026-12-14: `LICENSE` enthält jetzt den vollen Text der AGPL-3.0
  (aus der Lizenzvorlage von GitHub, 661 Zeilen).
