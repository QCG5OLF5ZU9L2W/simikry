# SIMIKRY

SMS-Gateway zum Selbstbetrieb. SIMIKRY nimmt SMS über Schnittstellen entgegen,
die denen großer Anbieter nachgebildet sind, und versendet sie über eigene
Endgeräte. Bestehende Clients ändern nur Basis-URL und Zugangsdaten.

Stand 0.1.0: Twilio-kompatible Schnittstelle und ein Testtreiber, der nichts
versendet. Der erste echte Treiber (Teltonika RutOS) folgt mit 0.3.0.
Lizenz: AGPL-3.0-or-later.

SIMIKRY ist ein unabhängiges Projekt und steht in keiner Verbindung zu den
genannten Anbietern. Deren Namen dienen nur der Beschreibung der Kompatibilität.

## Installieren (Debian 12 und 13)

```
curl -fsSL https://raw.githubusercontent.com/QCG5OLF5ZU9L2W/simikry/main/installer/install.sh | sudo bash
```

Das Skript richtet bei Bedarf packages.sury.org für PHP 8.6 ein, lädt das Paket
der neuesten Veröffentlichung, prüft dessen SHA-256 und installiert es. Wer das
Skript vorher lesen will, lädt es zuerst in eine Datei.

Danach lauscht SIMIKRY auf `http://127.0.0.1:8750`. TLS und die Freigabe nach
außen richtet der Betreiber ein.

## Einrichten

```
sudo simikry mandant-anlegen "Mein Mandant"
sudo simikry zustand
```

`mandant-anlegen` zeigt AccountSid und AuthToken. Geräte stehen in
`/etc/simikry/simikry.ini`.

## Senden (Twilio-kompatibel)

```
curl -u "ACxxxxxxxx:TOKEN" \
  --data-urlencode "To=+4915200000001" \
  --data-urlencode "From=+4915200000099" \
  --data-urlencode "Body=Hallo" \
  --data-urlencode "StatusCallback=https://client.example/status" \
  http://127.0.0.1:8750/2010-04-01/Accounts/ACxxxxxxxx/Messages.json
```

Abfragen: `GET /2010-04-01/Accounts/{AccountSid}/Messages/{Sid}.json`

Unterschiede zum Anbieter:

- Kein MMS, keine Messaging Services, kein Zeitversand, keine Listen.
- `From` wird angenommen und zurückgegeben. Welche Absendernummer die SMS
  trägt, bestimmt die SIM im Gerät.
- `To` muss mit `+` oder `00` und Ländervorwahl beginnen.
- Ein Gerät ohne Zustellbericht meldet höchstens `sent`, nie `delivered`.

## Entwickeln

```
bash tests/alle.sh
bash werkzeuge/paket-bauen.sh
```

Keine Fremdpakete, kein Composer. Arbeitsregeln und Aufbau stehen in `AGENTS.md`.
