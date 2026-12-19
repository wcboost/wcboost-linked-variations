#!/usr/bin/env bash
# Start a WordPress site for the end-to-end tests at http://localhost:8080.
#
# Uses WordPress and WooCommerce already downloaded to $WP_CORE_DIR
# (see install-wp.sh), the official php/wordpress Docker images, and mounts
# this plugin from the current directory. Admin login: admin / password.
#
# Env: WP_CORE_DIR, PHP_VERSION (default 8.4), PLUGIN_SLUG (default: folder name),
#      E2E_SETUP (optional PHP file run with "wp eval-file" after activation).
set -euo pipefail

dir="${WP_CORE_DIR:-/tmp/wordpress}"
php="${PHP_VERSION:-8.4}"
slug="${PLUGIN_SLUG:-$(basename "$PWD")}"
net=wp-e2e
db_env=( -e WORDPRESS_DB_HOST=e2e-db -e WORDPRESS_DB_USER=root -e WORDPRESS_DB_PASSWORD=root -e WORDPRESS_DB_NAME=wordpress )

chmod -R a+rwX "$dir"
docker network create "$net" > /dev/null 2>&1 || true

docker run -d --name e2e-db --network "$net" \
	-e MYSQL_ROOT_PASSWORD=root -e MYSQL_DATABASE=wordpress \
	--health-cmd="mysqladmin ping -proot" --health-interval=3s --health-retries=40 \
	mysql:8.0 > /dev/null

docker run -d --name e2e-wp --network "$net" -p 8080:80 "${db_env[@]}" \
	-e WORDPRESS_DEBUG=1 \
	-e WORDPRESS_CONFIG_EXTRA="define( 'WP_DEBUG_LOG', '/var/www/html/wp-content/debug.log' ); define( 'WP_DEBUG_DISPLAY', true );" \
	-v "$dir:/var/www/html" -v "$PWD:/var/www/html/wp-content/plugins/$slug:ro" \
	"wordpress:php$php-apache" > /dev/null

until [ "$(docker inspect -f '{{.State.Health.Status}}' e2e-db)" = healthy ]; do sleep 2; done
until [ -f "$dir/wp-config.php" ]; do sleep 1; done

# WooCommerce needs more than the image's 128M on the command line.
wp() {
	docker run --rm --network "$net" --user 33:33 -e HOME=/tmp "${db_env[@]}" \
		-v "$dir:/var/www/html" -v "$PWD:/var/www/html/wp-content/plugins/$slug:ro" \
		wordpress:cli php -d memory_limit=1G /usr/local/bin/wp "$@"
}

wp core install --url=http://localhost:8080 --title=E2E --admin_user=admin --admin_password=password --admin_email=admin@example.com --skip-email
wp plugin activate woocommerce
# WooCommerce redirects to its setup screen on the next admin load, which ends
# the next WP-CLI command early. Clear that first.
wp transient delete _wc_activation_redirect > /dev/null || true
wp plugin activate "$slug"
wp plugin is-active "$slug" || { echo "::error::$slug did not activate"; exit 1; }
wp option update woocommerce_coming_soon no > /dev/null
if [ -n "${E2E_SETUP:-}" ]; then
	wp eval-file "/var/www/html/wp-content/plugins/$slug/$E2E_SETUP"
fi

echo "WordPress $(wp core version), WooCommerce $(wp plugin get woocommerce --field=version), PHP $(docker exec e2e-wp php -r 'echo PHP_VERSION;')"
curl -sSf -o /dev/null http://localhost:8080/ && echo "Site is up at http://localhost:8080"
