#!/bin/bash
# SPDX-License-Identifier: AGPL-3.0-or-later
# Baut dist/simikry_<version>_all.deb und dist/SHA256SUMS.
set -euo pipefail

wurzel="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
version="$(tr -d ' \n' < "$wurzel/VERSION")"
bau="$(mktemp -d)"
trap 'rm -rf "$bau"' EXIT

cp -a "$wurzel/paket/." "$bau/"
install -d "$bau/usr/share/simikry"
cp -a "$wurzel/src" "$wurzel/public" "$wurzel/bin" "$wurzel/VERSION" "$bau/usr/share/simikry/"
cp "$wurzel/CHANGELOG.md" "$wurzel/README.md" "$bau/usr/share/doc/simikry/"

sed -i "s/@VERSION@/$version/" "$bau/DEBIAN/control"
groesse="$(du -sk --exclude=DEBIAN "$bau" | cut -f1)"
sed -i "/^Architecture:/a Installed-Size: $groesse" "$bau/DEBIAN/control"

find "$bau" -type d -exec chmod 0755 {} +
find "$bau" -type f -exec chmod 0644 {} +
chmod 0755 "$bau/DEBIAN/postinst" "$bau/DEBIAN/prerm" "$bau/DEBIAN/postrm" \
    "$bau/usr/bin/simikry" "$bau/usr/share/simikry/bin/simikry"
(cd "$bau" && find . -type f ! -path './DEBIAN/*' -printf '%P\0' | sort -z | xargs -0 md5sum > DEBIAN/md5sums)

mkdir -p "$wurzel/dist"
datei="simikry_${version}_all.deb"
dpkg-deb --root-owner-group --build "$bau" "$wurzel/dist/$datei" >/dev/null
(cd "$wurzel/dist" && sha256sum "$datei" > SHA256SUMS)
echo "$wurzel/dist/$datei"
