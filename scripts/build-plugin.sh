#!/usr/bin/env bash
set -Eeuo pipefail
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$root"
composer install --no-dev --prefer-dist --no-interaction --no-plugins --no-scripts
test -f vendor/autoload.php
test -f vendor/freemius/wordpress-sdk/start.php

# Do not package an unreleased premium build for public distribution.
grep -Eq "'is_premium'[[:space:]]*=>[[:space:]]*false," media-purge.php
grep -Eq "'has_paid_plans'[[:space:]]*=>[[:space:]]*false," media-purge.php

stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT
mkdir "$stage/media-purge"
rsync -a --exclude-from=.distignore ./ "$stage/media-purge/"
test -f "$stage/media-purge/vendor/autoload.php"
test -f "$stage/media-purge/vendor/freemius/wordpress-sdk/start.php"
test ! -f "$stage/media-purge/uninstall.php"
output="$root/media-purge.zip"
rm -f "$output"
(cd "$stage" && zip -q -r "$output" media-purge)
printf 'Build created: %s\n' "$output"
