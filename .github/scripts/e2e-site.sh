#!/usr/bin/env bash
# Start a WordPress site for the end-to-end tests at http://localhost:8080.
#
# Uses WordPress and WooCommerce already downloaded to $WP_CORE_DIR
# (see install-wp.sh), the PHP and WP-CLI on the PATH (in CI: shivammathur/setup-php),
# MySQL in the official mysql Docker image, and a copy of this plugin from the
# current directory. Admin login: admin / password.
#
# Env: WP_CORE_DIR, PHP_VERSION (default 8.4, checked against the PHP on the PATH),
#      PLUGIN_SLUG (default: folder name),
#      E2E_SETUP (optional PHP file run with "wp eval-file" after activation).
set -euo pipefail

dir="${WP_CORE_DIR:-/tmp/wordpress}"
php="${PHP_VERSION:-8.4}"
slug="${PLUGIN_SLUG:-$(basename "$PWD")}"
port=8080

actual="$(php -r 'echo PHP_MAJOR_VERSION . "." . PHP_MINOR_VERSION;')"
if [ "$actual" != "$php" ]; then
	echo "PHP $php was asked for, but php on the PATH is $actual."
	exit 1
fi

docker run -d --name e2e-db -p 127.0.0.1:3307:3306 \
	-e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=wordpress \
	--health-cmd="mysqladmin ping -proot" --health-interval=3s --health-retries=40 \
	mysql:8.0 > /dev/null

# A copy, not a link: PHP reports errors with the real path, and the CI log
# check looks for "plugins/<slug>/" in debug.log.
plugin_dir="$dir/wp-content/plugins/$slug"
rm -rf "$plugin_dir"
mkdir -p "$plugin_dir"
rsync -a --exclude=.git --exclude=node_modules --exclude=/build ./ "$plugin_dir/"

# The health check can pass while MySQL still runs its first-start setup without
# networking, so also wait until PHP can connect over TCP.
until [ "$(docker inspect -f '{{.State.Health.Status}}' e2e-db)" = healthy ]; do sleep 2; done
for i in $(seq 1 60); do
	php -r 'mysqli_report( MYSQLI_REPORT_OFF ); exit( @mysqli_connect( "127.0.0.1", "root", "root", "wordpress", 3307 ) ? 0 : 1 );' && break
	[ "$i" -eq 60 ] && { echo "::error::MySQL did not accept connections"; docker logs e2e-db | tail -20; exit 1; }
	sleep 2
done

wp() {
	command wp --path="$dir" "$@"
}

rm -f "$dir/wp-config.php"
wp config create --dbname=wordpress --dbuser=root --dbpass=root --dbhost=127.0.0.1:3307 --skip-check \
	--extra-php <<PHP
define( 'WP_DEBUG', true );
define( 'WP_DEBUG_LOG', '$dir/wp-content/debug.log' );
// Show errors on the pages the browser tests load, but not in WP-CLI: there any
// notice counts as "unexpected output" and stops plugin activation.
define( 'WP_DEBUG_DISPLAY', ! defined( 'WP_CLI' ) );
PHP

wp core install --url=http://localhost:$port --title=E2E --admin_user=admin --admin_password=password --admin_email=admin@example.com --skip-email
wp plugin activate woocommerce
# WooCommerce redirects to its setup screen on the next admin load, which ends
# the next WP-CLI command early. Clear that first.
wp transient delete _wc_activation_redirect > /dev/null || true
wp plugin activate "$slug"
wp plugin is-active "$slug" || { echo "::error::$slug did not activate"; exit 1; }
wp option update woocommerce_coming_soon no > /dev/null
if [ -n "${E2E_SETUP:-}" ]; then
	wp eval-file "$plugin_dir/$E2E_SETUP"
fi

# PHP's built-in server, with a few workers so parallel browser requests don't queue.
PHP_CLI_SERVER_WORKERS=4 nohup php -S 127.0.0.1:$port -t "$dir" > /tmp/php-server.log 2>&1 &

for i in $(seq 1 30); do
	curl -sSf -o /dev/null "http://localhost:$port/" 2> /dev/null && break
	sleep 1
done

echo "WordPress $(wp core version), WooCommerce $(wp plugin get woocommerce --field=version), PHP $(php -r 'echo PHP_VERSION;')"
curl -sSf -o /dev/null "http://localhost:$port/" && echo "Site is up at http://localhost:$port" || { cat /tmp/php-server.log; exit 1; }
