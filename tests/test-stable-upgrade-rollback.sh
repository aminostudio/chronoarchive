#!/usr/bin/env bash
set -euo pipefail

wp_path=$1
wp_cli=$2
stable_zip=$3
beta_zip=$4
beta=$5
fixture=$(dirname "$(realpath "$0")")/wp-stable-upgrade-rollback.php
plugins="$wp_path/wp-content/plugins"
wp=(php "$wp_cli" --path="$wp_path")
backup=$(mktemp -d)
trap 'rm -rf -- "$backup"' EXIT
trap 'printf "Migration test stopped at line %s\n" "$LINENO" >&2' ERR

# Fail before touching anything on an existing site or a case-insensitive filesystem.
"${wp[@]}" --skip-plugins --skip-themes eval-file "$fixture" guard
test ! -e "$plugins/ChronoArchive"
test ! -e "$plugins/chronoarchive"
mkdir "$backup/ChronoArchive"
test ! -e "$backup/chronoarchive"
rmdir "$backup/ChronoArchive"
sha256sum "$stable_zip"

"${wp[@]}" plugin install "$beta_zip"
test -f "$plugins/ChronoArchive/chronoarchive.php"
test ! -e "$plugins/chronoarchive"
if [[ "$beta" == beta1 ]]; then
    # Imported beta1 outputs whitespace on clean activation. Replicate the
    # known already-active LAB state without editing historical plugin files.
    "${wp[@]}" option update active_plugins '["ChronoArchive/chronoarchive.php"]' --format=json
else
    "${wp[@]}" plugin activate ChronoArchive
fi
"${wp[@]}" eval-file "$fixture" seed
"${wp[@]}" eval-file "$fixture" verify "2.1.0-$beta" ChronoArchive

"${wp[@]}" plugin deactivate ChronoArchive
mv "$plugins/ChronoArchive" "$backup/ChronoArchive"
"${wp[@]}" plugin install "$stable_zip" --activate
test -f "$plugins/chronoarchive/chronoarchive.php"
test ! -e "$plugins/ChronoArchive"
"${wp[@]}" eval-file "$fixture" verify 2.1.0 chronoarchive

"${wp[@]}" plugin deactivate chronoarchive
mv "$plugins/chronoarchive" "$backup/chronoarchive"
mv "$backup/ChronoArchive" "$plugins/ChronoArchive"
if [[ "$beta" == beta1 ]]; then
    "${wp[@]}" option update active_plugins '["ChronoArchive/chronoarchive.php"]' --format=json
else
    "${wp[@]}" plugin activate ChronoArchive
fi
test ! -e "$plugins/chronoarchive"
"${wp[@]}" eval-file "$fixture" verify "2.1.0-$beta" ChronoArchive
printf '\nPASS: moved 2.1.0-%s to stable and restored the prior plugin directory\n' "$beta"
