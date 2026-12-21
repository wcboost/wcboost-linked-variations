#!/usr/bin/env bash
# Build the release zip the way it goes to wordpress.org: every file except
# the ones listed in .distignore.
#
# Usage: build-zip.sh SLUG   -> build/SLUG.zip (folder SLUG/ inside)
set -euo pipefail

slug="${1:?plugin slug}"

rm -rf build
mkdir -p "build/$slug"

exclude=()
[ -f .distignore ] && exclude=( --exclude-from=.distignore )
rsync -a "${exclude[@]}" --exclude=/.git --exclude=/build --exclude=node_modules ./ "build/$slug/"

( cd build && zip -qr "$slug.zip" "$slug" )

echo "Files in build/$slug.zip:"
( cd build && find "$slug" -type f | sort )
