#!/usr/bin/env bash
# Download WordPress and WooCommerce into $WP_CORE_DIR.
#
# Usage: install-wp.sh WP_VERSION WC_VERSION   ("latest" or an exact version)
set -euo pipefail

wp="${1:-latest}"
wc="${2:-latest}"
dir="${WP_CORE_DIR:-/tmp/wordpress}"

mkdir -p "$dir"

if [ "$wp" = "latest" ]; then
	wp_url=https://wordpress.org/latest.tar.gz
else
	wp_url="https://wordpress.org/wordpress-$wp.tar.gz"
fi
curl -sSfL "$wp_url" | tar -xz --strip-components=1 -C "$dir"

if [ "$wc" = "latest" ]; then
	wc_zip=woocommerce.latest-stable.zip
else
	wc_zip="woocommerce.$wc.zip"
fi
curl -sSfL -o /tmp/woocommerce.zip "https://downloads.wordpress.org/plugin/$wc_zip"
rm -rf "$dir/wp-content/plugins/woocommerce"
unzip -q /tmp/woocommerce.zip -d "$dir/wp-content/plugins/"

echo "WordPress $(grep "^\$wp_version" "$dir/wp-includes/version.php" | cut -d"'" -f2)"
echo "WooCommerce $(grep -m1 'Version:' "$dir/wp-content/plugins/woocommerce/woocommerce.php" | sed -E 's/.*Version:[[:space:]]*//')"
