#!/bin/bash
# SPDX-License-Identifier: AGPL-3.0-or-later
# Ruft jede Suite einzeln auf. Ende mit 1, wenn eine Suite fehlschlägt.
cd "$(dirname "${BASH_SOURCE[0]}")/.." || exit 1
fehler=0
for suite in test_kern test_twilio test_arbeiter test_http test_paket; do
    echo "== $suite"
    php "tests/$suite.php" || fehler=1
done
if [ "$fehler" -eq 0 ]; then echo "ALLE SUITEN GRÜN"; else echo "FEHLER"; fi
exit "$fehler"
