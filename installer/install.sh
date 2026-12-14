#!/bin/bash
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# SIMIKRY installieren:
#   curl -fsSL https://raw.githubusercontent.com/QCG5OLF5ZU9L2W/simikry/main/installer/install.sh | sudo bash
#
# Das Skript richtet das Paketarchiv für PHP 8.6 ein (packages.sury.org, wenn
# die Distribution PHP 8.6 nicht selbst hat), lädt das SIMIKRY-Paket der
# neuesten Veröffentlichung, prüft dessen SHA-256 und installiert es mit apt.
# Alles steht in einer Funktion, damit ein abgebrochener Download nichts ausführt.
set -euo pipefail

QUELLE="${SIMIKRY_QUELLE:-https://github.com/QCG5OLF5ZU9L2W/simikry/releases/latest/download}"

haupt() {
    if [ "$(id -u)" -ne 0 ]; then
        echo "Bitte als root ausführen (sudo bash)." >&2
        exit 1
    fi
    if [ ! -r /etc/os-release ]; then
        echo "Kein /etc/os-release – nur Debian wird unterstützt." >&2
        exit 1
    fi
    # shellcheck disable=SC1091
    . /etc/os-release
    if [ "${ID:-}" != "debian" ]; then
        echo "Nur Debian wird unterstützt (gefunden: ${ID:-unbekannt})." >&2
        exit 1
    fi
    case "${VERSION_CODENAME:-}" in
        bookworm|trixie) ;;
        *) echo "Nur Debian 12 (bookworm) und 13 (trixie) werden unterstützt." >&2; exit 1 ;;
    esac

    export DEBIAN_FRONTEND=noninteractive
    apt-get update -q
    apt-get install -y -q ca-certificates curl

    arbeit="$(mktemp -d)"
    trap 'rm -rf "$arbeit"' EXIT

    if ! apt-cache show php8.6-fpm >/dev/null 2>&1; then
        echo "PHP 8.6 fehlt in den Paketquellen – richte packages.sury.org ein."
        curl -fsSL -o "$arbeit/sury-keyring.deb" https://packages.sury.org/debsuryorg-archive-keyring.deb
        dpkg -i "$arbeit/sury-keyring.deb"
        echo "deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ ${VERSION_CODENAME} main" \
            > /etc/apt/sources.list.d/php-sury.list
        apt-get update -q
        if ! apt-cache show php8.6-fpm >/dev/null 2>&1; then
            echo "PHP 8.6 ist auch über packages.sury.org nicht verfügbar." >&2
            exit 1
        fi
    fi

    curl -fsSL -o "$arbeit/SHA256SUMS" "$QUELLE/SHA256SUMS"
    paket="$(awk '$2 ~ /^simikry_[0-9A-Za-z.~+-]+_all\.deb$/ {print $2; exit}' "$arbeit/SHA256SUMS")"
    if [ -z "$paket" ]; then
        echo "In SHA256SUMS steht kein SIMIKRY-Paket." >&2
        exit 1
    fi
    curl -fsSL -o "$arbeit/$paket" "$QUELLE/$paket"
    (cd "$arbeit" && grep -F " $paket" SHA256SUMS | sha256sum -c --quiet -)

    apt-get install -y -q "$arbeit/$paket"

    echo
    echo "SIMIKRY ist installiert und lauscht auf http://127.0.0.1:8750"
    echo "Nächster Schritt:  simikry mandant-anlegen \"Mein Mandant\""
    echo "Zustand:           simikry zustand"
}

haupt "$@"
