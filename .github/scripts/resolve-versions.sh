#!/usr/bin/env bash
# Resolve the WordPress and WooCommerce versions for a test job.
#
# Usage: resolve-versions.sh WP WC
#   WP, WC: "latest", "min" or an exact version.
#   "min" reads "Requires at least" / "WC requires at least" from the main
#   plugin file (or readme.txt), so CI follows the headers when they change.
#   With no header yet, MIN_WP_DEFAULT / MIN_WC_DEFAULT are used.
#
# Writes WP_VERSION and WC_VERSION to $GITHUB_ENV (or prints them).
set -euo pipefail

want_wp="${1:-latest}"
want_wc="${2:-latest}"

main_file="$(grep -l -m1 '^[ \t/*#@]*Plugin Name:' ./*.php 2>/dev/null | head -1 || true)"

header() {
	local name="$1" value=""
	for file in $main_file readme.txt; do
		[ -f "$file" ] || continue
		value="$(grep -m1 -i "^[ \t/*#@]*${name}:" "$file" | sed -E "s/^[^:]*:[[:space:]]*//; s/[[:space:]\r]+$//" || true)"
		[ -n "$value" ] && break
	done
	echo "$value"
}

if [ "$want_wp" = "min" ]; then
	want_wp="$(header 'Requires at least')"
	if [ -z "$want_wp" ]; then
		want_wp="${MIN_WP_DEFAULT:-6.6}"
		echo "::notice::No 'Requires at least' header found, using WordPress $want_wp." >&2
	fi
fi

if [ "$want_wc" = "min" ]; then
	want_wc="$(header 'WC requires at least')"
	if [ -z "$want_wc" ]; then
		want_wc="${MIN_WC_DEFAULT:-9.0}"
		echo "::notice::No 'WC requires at least' header found, using WooCommerce $want_wc." >&2
	fi
	# WooCommerce zips are only published with full x.y.z versions.
	if [[ "$want_wc" =~ ^[0-9]+\.[0-9]+$ ]]; then
		want_wc="$want_wc.0"
	fi
fi

out="${GITHUB_ENV:-/dev/stdout}"
echo "WP_VERSION=$want_wp" >> "$out"
echo "WC_VERSION=$want_wc" >> "$out"
