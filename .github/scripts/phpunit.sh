#!/usr/bin/env bash
# Run the PHPUnit tests in an official php:<version>-cli Docker image.
#
# Usage: phpunit.sh PHP WP WC
#   PHP: PHP version, such as 7.4 or 8.4.
#   WP, WC: "latest", "min" (from the plugin headers) or an exact version.
# Needs a MySQL server on 127.0.0.1:3306 (root/root) with an empty
# "wordpress_test" database, Composer and Docker.
set -euo pipefail

php="${1:?PHP version}"
script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

eval "$(GITHUB_ENV=/dev/stdout bash "$script_dir/resolve-versions.sh" "${2:-latest}" "${3:-latest}")"
echo "Testing PHP $php, WordPress $WP_VERSION, WooCommerce $WC_VERSION"

export WP_CORE_DIR="${WP_CORE_DIR:-/tmp/wordpress}"
image="php:$php-cli"

# Resolve dependencies for the PHP version under test, using the runner's Composer.
# The WordPress test library has to match the WordPress version. A copy of
# composer.json is used so the real one stays untouched.
cp composer.json composer.ci.json
export COMPOSER=composer.ci.json
composer config platform.php "$(docker run --rm "$image" php -r 'echo PHP_VERSION;')"
if [ "$WP_VERSION" != "latest" ]; then
	composer require --dev --no-update "wp-phpunit/wp-phpunit:$(echo "$WP_VERSION" | cut -d. -f1-2).*"
fi
composer update --no-interaction --no-progress --prefer-dist

bash "$script_dir/install-wp.sh" "$WP_VERSION" "$WC_VERSION"

docker rm -f php-test > /dev/null 2>&1 || true
docker run --name php-test -d --network host \
	-v "$PWD:$PWD" -v "$WP_CORE_DIR:$WP_CORE_DIR" -w "$PWD" \
	-e WP_CORE_DIR -e WP_DB_HOST=127.0.0.1 -e WP_DB_USER=root -e WP_DB_PASSWORD=root -e WP_DB_NAME=wordpress_test \
	"$image" sleep infinity > /dev/null
docker exec php-test sh -c 'docker-php-ext-install mysqli > /dev/null 2>&1'

# Syntax check every PHP file with this PHP version.
docker exec php-test sh -c "find . -name '*.php' -not -path './vendor/*' -not -path '*/node_modules/*' -not -path './build/*' -print0 \
	| xargs -0 -n1 -P4 php -d error_reporting=E_ALL -d display_errors=1 -l" > lint.log 2>&1 || true
if grep -E 'Parse error|Fatal error|Deprecated|Warning' lint.log; then
	exit 1
fi
rm -f lint.log

docker exec php-test php -d error_reporting=E_ALL -d display_errors=On vendor/bin/phpunit
