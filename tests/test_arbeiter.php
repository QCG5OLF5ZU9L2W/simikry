<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
declare(strict_types=1);

require __DIR__ . '/lib.php';

use Simikry\Arbeiter;
use Simikry\Status;
use Simikry\Treiber\Ergebnis;
use Simikry\Treiber\Treiber;
use Simikry\Warteschlange;

/** Treiber, der mitschreibt und nacheinander die vorgegebenen Ergebnisse liefert. */
final class Spion implements Treiber
{
    /** @var list<array<string, mixed>> */
    public array $gesendet = [];

    /** @param list<Ergebnis|Throwable> $ergebnisse */
    public function __construct(private array $ergebnisse = [])
    {
    }

    public function senden(array $nachricht): Ergebnis
    {
        $this->gesendet[] = $nachricht;
        $naechstes = array_shift($this->ergebnisse) ?? Ergebnis::gesendet('spion-' . count($this->gesendet));
        if ($naechstes instanceof Throwable) {
            throw $naechstes;
        }
        return $naechstes;
    }

    public function zustand(): array
    {
        return ['online' => true, 'signal' => null, 'sim' => null, 'betreiber' => null];
    }

    public function faehigkeiten(): array
    {
        return ['zustellbericht' => false, 'eingang' => false, 'alphanum_absender' => false, 'zeitversetzt' => false];
    }
}

function faellig(PDO $pdo): void
{
    $pdo->exec('UPDATE nachrichten SET naechster_versuch = 0');
}

function test_versand(): void
{
    [$app, $ordner] = umgebung();
    $spion = new Spion();
    $app->geraete->setze('test', $spion);
    $m = $app->mandanten->anlegen('A', 'test');
    [$n] = $app->warteschlange->annehmen($m, 'twilio', '+4915200000001', 'Hallo', 'Praxis');
    $arbeiter = new Arbeiter($app);
    gleich(1, $arbeiter->runde());
    gleich(0, $arbeiter->runde(), 'nichts mehr zu tun');
    gleich(1, count($spion->gesendet));
    gleich('+4915200000001', $spion->gesendet[0]['an']);
    gleich('Hallo', $spion->gesendet[0]['text']);
    $nach = $app->warteschlange->hole($n['id']);
    gleich(Status::GESENDET, $nach['status'], 'ohne Zustellbericht nie „zugestellt“');
    gleich('spion-1', $nach['geraete_id']);
    gleich(1, $nach['versuche']);
    pruefe($nach['gesendet'] !== null);
    abbauen($ordner);
}

function test_ablehnung_ohne_wiederholung(): void
{
    [$app, $ordner] = umgebung();
    $spion = new Spion([Ergebnis::abgelehnt('nummer_gesperrt')]);
    $app->geraete->setze('test', $spion);
    $m = $app->mandanten->anlegen('A', 'test');
    [$n] = $app->warteschlange->annehmen($m, 'twilio', '+4915200000001', 'Hallo');
    $arbeiter = new Arbeiter($app);
    $arbeiter->runde();
    faellig($app->pdo);
    $arbeiter->runde();
    gleich(1, count($spion->gesendet));
    $nach = $app->warteschlange->hole($n['id']);
    gleich(Status::ABGELEHNT, $nach['status']);
    gleich('nummer_gesperrt', $nach['fehlercode']);
    abbauen($ordner);
}

function test_wiederholung_bei_ausfall(): void
{
    [$app, $ordner] = umgebung();
    $spion = new Spion([Ergebnis::ausfall('nicht_erreichbar'), new RuntimeException('kaputt')]);
    $app->geraete->setze('test', $spion);
    $m = $app->mandanten->anlegen('A', 'test');
    [$n] = $app->warteschlange->annehmen($m, 'twilio', '+4915200000001', 'Hallo');
    $arbeiter = new Arbeiter($app);

    $arbeiter->runde();
    $nach = $app->warteschlange->hole($n['id']);
    gleich(Status::ANGENOMMEN, $nach['status'], 'zurückgestellt');
    pruefe($nach['naechster_versuch'] >= time() + Warteschlange::WARTEN_SENDEN[0] - 2, 'Wartezeit gesetzt');
    gleich(0, $arbeiter->runde(), 'vor Ablauf der Wartezeit kein neuer Versuch');

    faellig($app->pdo);
    $arbeiter->runde(); // Ausnahme im Treiber zählt als Ausfall
    gleich(Status::ANGENOMMEN, $app->warteschlange->hole($n['id'])['status']);

    faellig($app->pdo);
    $arbeiter->runde();
    $ende = $app->warteschlange->hole($n['id']);
    gleich(Status::GESENDET, $ende['status']);
    gleich(3, $ende['versuche']);
    gleich(3, count($spion->gesendet));
    abbauen($ordner);
}

function test_versuche_aufgebraucht(): void
{
    [$app, $ordner] = umgebung();
    $spion = new Spion(array_fill(0, 10, Ergebnis::ausfall('nicht_erreichbar')));
    $app->geraete->setze('test', $spion);
    $m = $app->mandanten->anlegen('A', 'test');
    [$n] = $app->warteschlange->annehmen($m, 'twilio', '+4915200000001', 'Hallo');
    $arbeiter = new Arbeiter($app);
    for ($i = 0; $i < 8; $i++) {
        faellig($app->pdo);
        $arbeiter->runde();
    }
    gleich(5, count($spion->gesendet), 'höchstens fünf Versuche');
    $nach = $app->warteschlange->hole($n['id']);
    gleich(Status::ABGELEHNT, $nach['status']);
    gleich('nicht_erreichbar', $nach['fehlercode']);
    abbauen($ordner);
}

function test_abbruch_wird_nicht_erneut_gesendet(): void
{
    [$app, $ordner] = umgebung();
    $spion = new Spion();
    $app->geraete->setze('test', $spion);
    $m = $app->mandanten->anlegen('A', 'test');
    [$n] = $app->warteschlange->annehmen($m, 'twilio', '+4915200000001', 'Hallo', null, null, 'http://127.0.0.1:9/status');
    // Absturz nachstellen: zugeteilt, aber nie abgeschlossen.
    $app->warteschlange->naechste();
    $app->pdo->exec('UPDATE nachrichten SET geaendert = ' . (time() - Warteschlange::ABBRUCH_NACH - 5));
    gleich(1, $app->warteschlange->abgebrocheneMelden());
    $nach = $app->warteschlange->hole($n['id']);
    gleich(Status::ABGELEHNT, $nach['status']);
    gleich('abbruch', $nach['fehlercode']);
    gleich(0, count($spion->gesendet), 'kein zweiter Versand (S4)');
    gleich('abgelehnt', $app->warteschlange->naechsteMeldung()['status'], 'der Client wird benachrichtigt');
    abbauen($ordner);
}

function test_abstand_je_geraet(): void
{
    [$app, $ordner] = umgebung("[geraet.langsam]\ntreiber = test\nabstand_ms = 60000\n");
    $langsam = new Spion();
    $schnell = new Spion();
    $app->geraete->setze('langsam', $langsam);
    $app->geraete->setze('test', $schnell);
    $a = $app->mandanten->anlegen('A', 'langsam');
    $b = $app->mandanten->anlegen('B', 'test');
    $app->warteschlange->annehmen($a, 'twilio', '+4915200000001', 'eins');
    $app->warteschlange->annehmen($a, 'twilio', '+4915200000001', 'zwei');
    $app->warteschlange->annehmen($b, 'twilio', '+4915200000002', 'drei');
    $arbeiter = new Arbeiter($app);
    for ($i = 0; $i < 5; $i++) {
        $arbeiter->runde();
    }
    gleich(1, count($langsam->gesendet), 'zweite Sendung wartet auf den Abstand');
    gleich(1, count($schnell->gesendet), 'anderes Gerät wird nicht aufgehalten');
    abbauen($ordner);
}

function test_meldung_wiederholung(): void
{
    [$app, $ordner] = umgebung();
    $app->geraete->setze('test', new Spion());
    $m = $app->mandanten->anlegen('A', 'test');
    // Port 9 nimmt nichts an: die Meldung schlägt fehl und wird zurückgestellt.
    [$n] = $app->warteschlange->annehmen($m, 'twilio', '+4915200000001', 'Hallo', 'Praxis', null, 'http://127.0.0.1:9/status');
    $arbeiter = new Arbeiter($app);
    $arbeiter->runde();
    $zeile = $app->pdo->query('SELECT * FROM meldungen')->fetch();
    gleich(0, $zeile['erledigt']);
    gleich(1, $zeile['versuche']);
    pruefe($zeile['naechster_versuch'] > time(), 'zurückgestellt');
    gleich(Status::GESENDET, $app->warteschlange->hole($n['id'])['status'], 'der Versand hängt nicht an der Meldung');

    for ($i = 0; $i < 8; $i++) {
        $app->pdo->exec('UPDATE meldungen SET naechster_versuch = 0');
        $arbeiter->runde();
    }
    $ende = $app->pdo->query('SELECT * FROM meldungen')->fetch();
    gleich(2, $ende['erledigt'], 'nach sechs Versuchen aufgegeben');
    gleich(6, $ende['versuche']);
    abbauen($ordner);
}

function test_aufraeumen(): void
{
    [$app, $ordner] = umgebung();
    $app->geraete->setze('test', new Spion());
    $m = $app->mandanten->anlegen('A', 'test');
    [$alt] = $app->warteschlange->annehmen($m, 'twilio', '+4915200000001', 'alt', null, null, 'http://127.0.0.1:9/x');
    $arbeiter = new Arbeiter($app);
    $arbeiter->runde();
    [$offen] = $app->warteschlange->annehmen($m, 'twilio', '+4915200000001', 'offen');
    $app->pdo->exec('UPDATE nachrichten SET geaendert = ' . (time() - 31 * 86400));
    gleich(1, $app->warteschlange->aufraeumen(30));
    gleich(null, $app->warteschlange->hole($alt['id']), 'alte, abgeschlossene Nachricht gelöscht');
    pruefe($app->warteschlange->hole($offen['id']) !== null, 'offene Nachricht bleibt');
    gleich(0, (int) $app->pdo->query('SELECT COUNT(*) FROM meldungen')->fetchColumn(), 'Meldungen gehen mit');
    abbauen($ordner);
}

function test_testtreiber_protokoll_ohne_inhalt(): void
{
    [$app, $ordner] = umgebung();
    $m = $app->mandanten->anlegen('A', 'test');
    $app->warteschlange->annehmen($m, 'twilio', '+4915200000001', 'Geheimer Text 4711');
    (new Arbeiter($app))->runde();
    $log = (string) file_get_contents($ordner . '/sendungen.log');
    pruefe(str_contains($log, '"teile":1'));
    pruefe(!str_contains($log, '4915200000001') && !str_contains($log, 'Geheimer'), 'Nummer oder Text im Protokoll');
    abbauen($ordner);
}

suite_ausfuehren(__FILE__);
