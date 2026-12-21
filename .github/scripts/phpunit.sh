#!/usr/bin/env bash
# Run the PHPUnit tests with the PHP on the PATH (in CI: shivammathur/setup-php).
#
# Usage: phpunit.sh PHP WP WC
#   PHP: PHP version the job asked for, such as 7.4 or 8.4. The script stops if
#        the PHP on the PATH is another version.
#   WP, WC: "latest", "min" (from the plugin headers) or an exact version.
# Needs a MySQL server on 127.0.0.1:3306 (root/root) with an empty
# "wordpress_test" database, php (with mysqli) and Composer.
set -euo pipefail

php="${1:?PHP version}"
script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

eval "$(GITHUB_ENV=/dev/stdout bash "$script_dir/resolve-versions.sh" "${2:-latest}" "${3:-latest}")"
echo "Testing PHP $php, WordPress $WP_VERSION, WooCommerce $WC_VERSION"

export WP_CORE_DIR="${WP_CORE_DIR:-/tmp/wordpress}"

actual="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
if [ "$actual" != "$php" ]; then
	echo "PHP $php was asked for, but php on the PATH is $actual."
	exit 1
fi
php -r 'echo "PHP ", PHP_VERSION, PHP_EOL;'

# Resolve dependencies for the PHP version under test.
# The WordPress test library has to match the WordPress version. A copy of
# composer.json is used so the real one stays untouched.
cp composer.json composer.ci.json
export COMPOSER=composer.ci.json
composer config platform.php "$(php -r 'echo PHP_VERSION;')"
if [ "$WP_VERSION" != "latest" ]; then
	composer require --dev --no-update "wp-phpunit/wp-phpunit:$(echo "$WP_VERSION" | cut -d. -f1-2).*"
fi
composer update --no-interaction --no-progress --prefer-dist

bash "$script_dir/install-wp.sh" "$WP_VERSION" "$WC_VERSION"

export WP_DB_HOST=127.0.0.1 WP_DB_USER=root WP_DB_PASSWORD=root WP_DB_NAME=wordpress_test

# Syntax check every PHP file with this PHP version.
find . -name '*.php' -not -path './vendor/*' -not -path '*/node_modules/*' -not -path './build/*' -print0 \
	| xargs -0 -n1 -P4 php -d error_reporting=E_ALL -d display_errors=1 -l > lint.log 2>&1 || true
if grep -E 'Parse error|Fatal error|Deprecated|Warning' lint.log; then
	exit 1
fi
rm -f lint.log

php -d error_reporting=E_ALL -d display_errors=On vendor/bin/phpunit
