#!/usr/bin/env bash
# Only beta1 predates the repository's LAB package builder.
set -euo pipefail

baseline=$1
version=$2
output=$3
case "$version" in
    2.1.0-beta1)
        python3 - "$baseline" "$output" <<'PY'
from pathlib import Path
import re
import sys
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

source, output = (Path(arg) for arg in sys.argv[1:])
php = (source / "chronoarchive.php").read_text(encoding="utf-8-sig")
if not re.search(r"^Version: 2\.1\.0-beta1\s*$", php, re.MULTILINE):
    raise SystemExit("Incorrect LAB beta1 source")
files = ("assets/js/archive-dropdown.js", "chronoarchive.php", "js/widget_form.js", "readme.txt")
with ZipFile(output, "w") as archive:
    for name in files:
        entry = ZipInfo(f"ChronoArchive/{name}", (1980, 1, 1, 0, 0, 0))
        entry.create_system = 3
        entry.external_attr = 0o100644 << 16
        archive.writestr(entry, (source / name).read_bytes(), ZIP_DEFLATED, compresslevel=9)
PY
        ;;
    2.1.0-beta2|2.1.0-beta3)
        python3 "$baseline/scripts/build-lab-zip.py" --output "$output"
        ;;
    2.1.0)
        python3 "$baseline/scripts/build-wporg-zip.py" --release --output "$output"
        printf '%s  %s\n' '2eb8e8fe52c8dcad6f744624e3e410c59b090abad80179a551b6a78d16a3d037' "$output" | sha256sum --strict -c
        ;;
    *)
        printf 'Unknown transition baseline: %s\n' "$version" >&2
        exit 1
        ;;
esac
unzip -t "$output"
sha256sum "$output"
