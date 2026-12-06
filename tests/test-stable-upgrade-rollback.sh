#!/usr/bin/env bash
set -euo pipefail

wp_path=$1
wp_cli=$2
stable_zip=$3
baseline_zip=$4
baseline_version=$5
candidate_version=$6
fixture=$(dirname "$(realpath "$0")")/wp-stable-upgrade-rollback.php
plugins="$wp_path/wp-content/plugins"
wp=(php "$wp_cli" --path="$wp_path")
backup=$(mktemp -d)
trap 'rm -rf -- "$backup"' EXIT
trap 'printf "Migration test stopped at line %s\n" "$LINENO" >&2' ERR

baseline_slug=ChronoArchive
if [[ "$baseline_version" == 2.1.0 ]]; then
    baseline_slug=chronoarchive
fi

# Fail before touching anything on an existing site or a case-insensitive filesystem.
"${wp[@]}" --skip-plugins --skip-themes eval-file "$fixture" guard
test ! -e "$plugins/ChronoArchive"
test ! -e "$plugins/chronoarchive"
mkdir "$backup/ChronoArchive"
test ! -e "$backup/chronoarchive"
rmdir "$backup/ChronoArchive"
sha256sum "$stable_zip"

activate_baseline() {
    if [[ "$baseline_version" == 2.1.0-beta1 ]]; then
        # Beta1 emitted whitespace on fresh activation. Start with the
        # recorded already-active option without editing its plugin files.
        "${wp[@]}" option update active_plugins '["ChronoArchive/chronoarchive.php"]' --format=json
    else
        "${wp[@]}" plugin activate "$baseline_slug"
    fi
}

"${wp[@]}" plugin install "$baseline_zip"
test -f "$plugins/$baseline_slug/chronoarchive.php"
activate_baseline
"${wp[@]}" eval-file "$fixture" seed
"${wp[@]}" eval-file "$fixture" verify "$baseline_version" "$baseline_slug"

if [[ "$baseline_slug" == chronoarchive ]]; then
    cp -a -- "$plugins/$baseline_slug" "$backup/baseline"
    "${wp[@]}" plugin install "$stable_zip" --force
else
    "${wp[@]}" plugin deactivate "$baseline_slug"
    mv -- "$plugins/$baseline_slug" "$backup/baseline"
    "${wp[@]}" plugin install "$stable_zip" --activate
fi
test -f "$plugins/chronoarchive/chronoarchive.php"
test ! -e "$plugins/ChronoArchive"
"${wp[@]}" eval-file "$fixture" verify "$candidate_version" chronoarchive reviewed

"${wp[@]}" plugin deactivate chronoarchive
mv -- "$plugins/chronoarchive" "$backup/candidate"
mv -- "$backup/baseline" "$plugins/$baseline_slug"
if [[ "$baseline_slug" != chronoarchive ]]; then
    test ! -e "$plugins/chronoarchive"
fi
activate_baseline
"${wp[@]}" eval-file "$fixture" verify "$baseline_version" "$baseline_slug"
printf '\nPASS: moved %s to %s and restored the prior plugin directory\n' "$baseline_version" "$candidate_version"
