#!/usr/bin/env bash
# Run WordPress Plugin Check (static checks) on the built release zip.
#
# Usage: plugin-check.sh SLUG   (expects build/SLUG.zip from build-zip.sh)
# Needs a MySQL server on 127.0.0.1:3306 (root/root) with an empty "plugin_check"
# database, and the PHP and WP-CLI on the PATH (in CI: shivammathur/setup-php).
# Errors fail the run; warnings are listed only.
set -euo pipefail

slug="${1:?plugin slug}"
dir="${WP_CORE_DIR:-/tmp/wordpress-pc}"

if [ ! -f "build/$slug/$slug.php" ]; then
	echo "::notice::No $slug.php in the build yet, Plugin Check skipped."
	exit 0
fi

mkdir -p "$dir"
rm -f "$dir/wp-config.php"

wp() {
	command wp --path="$dir" "$@"
}

[ -f "$dir/wp-includes/version.php" ] || wp core download --quiet
wp config create --dbname=plugin_check --dbuser=root --dbpass=root --dbhost=127.0.0.1 --skip-check
wp core install --url=http://localhost --title=Check --admin_user=admin --admin_password=password --admin_email=admin@example.com --skip-email
[ -d "$dir/wp-content/plugins/plugin-check" ] || wp plugin install plugin-check
wp plugin activate plugin-check

rm -rf "$dir/wp-content/plugins/$slug"
unzip -q "build/$slug.zip" -d "$dir/wp-content/plugins/"
echo "Plugin Check $(wp plugin get plugin-check --field=version)"

wp plugin check "$slug" --format=csv --fields=file,line,type,code,message > plugin-check.csv || true
cat plugin-check.csv

errors="$(grep -c ',ERROR,' plugin-check.csv || true)"
warnings="$(grep -c ',WARNING,' plugin-check.csv || true)"
echo "Plugin Check: $errors errors, $warnings warnings."

if [ "$errors" -gt 0 ]; then
	echo "::error::Plugin Check found $errors errors in $slug."
	exit 1
fi
