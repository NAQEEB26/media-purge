#!/usr/bin/env bash
# Disposable CI smoke test. Never run against a production WordPress database.
set -Eeuo pipefail
[[ "${GITHUB_ACTIONS:-}" == true ]] || { echo 'CI-only test'; exit 1; }
root="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
stage="$(mktemp -d)"
trap 'rm -rf "$stage"' EXIT
wpcli="$stage/wp-cli.phar"
curl --fail --silent --show-error --location --retry 3 'https://github.com/wp-cli/wp-cli/releases/download/v3.0.1/wp-cli-3.0.1.phar' -o "$wpcli"
printf '%s  %s\n' '9fa301a5a49818abc77f5a0c70656978487cefc53150c1abc3ac2562d733a161' "$wpcli" | sha256sum -c -
mkdir "$stage/wp"
wp() { php "$wpcli" --path="$stage/wp" "$@"; }
wp core download --version="${WPMP_TEST_WORDPRESS:-7.2}" --quiet
wp config create --dbname=wpmp_test --dbuser=wpmp_ci --dbpass=ci-only-password --dbhost=127.0.0.1:3306 --quiet
wp core install --url=http://media-purge.test --title="Media Purge CI" --admin_user=ci-admin --admin_password="$(openssl rand -hex 16)" --admin_email=ci@example.test --skip-email --quiet

# Use an administrator for plugin lifecycle hooks, matching wp-admin.
wp() { php "$wpcli" --path="$stage/wp" --user=ci-admin "$@"; }

# Test an upgrade from the currently published version.
wp plugin install media-purge --version=1.4.8 --activate
before="$(wp option get wpmp_settings)"
wp config set WP_HTTP_BLOCK_EXTERNAL true --raw
wp plugin install "$root/media-purge.zip" --force
if ! wp plugin is-active media-purge; then wp plugin activate media-purge; fi
test "$(wp option get wpmp_settings)" = "$before"
wp eval 'if ( ! function_exists("wpmp_fs") || ! is_object(wpmp_fs()) ) { throw new RuntimeException("Freemius initialization failed"); }'
wp eval 'if ( ! get_option("wpmp_db_version") ) { throw new RuntimeException("Media Purge database missing"); }'
wp plugin deactivate media-purge
wp plugin activate media-purge
test "$(wp option get wpmp_settings)" = "$before"

# Uninstall must clean plugin data even without Freemius opt-in/network access.
wp plugin deactivate media-purge
if wp plugin is-active media-purge; then echo 'Plugin still active'; exit 1; fi
wp eval 'require_once ABSPATH . "wp-admin/includes/plugin.php"; $file = "media-purge/media-purge.php"; $hooks = (array) get_option("uninstall_plugins"); echo "Registered uninstall callback: " . wp_json_encode($hooks[$file] ?? null) . PHP_EOL; uninstall_plugin($file); echo "Core uninstall returned" . PHP_EOL;' --context=admin
wp plugin delete media-purge
wp eval 'global $wpdb; if ( false !== get_option("wpmp_settings") || $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $wpdb->esc_like($wpdb->prefix . "wpmp_scan_results"))) ) { throw new RuntimeException("Uninstall cleanup did not run"); }'

# Fresh installation should recreate the plugin data and load the same SDK.
wp plugin install "$root/media-purge.zip" --activate
wp eval 'if ( ! is_object(wpmp_fs()) || ! get_option("wpmp_db_version") ) { throw new RuntimeException("Fresh install failed"); }'
wp eval-file "$root/scripts/smoke-media.php"
wp eval 'printf("Core smoke environment: WordPress %s, PHP %s\n", get_bloginfo("version"), PHP_VERSION);'
if [[ "${WPMP_TEST_BASIC_ONLY:-0}" == 1 ]]; then
    printf 'Minimum-version core smoke tests passed.\n'
    exit 0
fi

# Run the existing free scanners with real, pinned, currently published
# integration plugins installed. Network is enabled only to download them.
wp config set WP_MEMORY_LIMIT 512M
wp config set WP_MAX_MEMORY_LIMIT 512M
wp config set WP_HTTP_BLOCK_EXTERNAL false --raw
wp plugin install elementor --version=4.4.4
wp plugin install woocommerce --version=11.4.1
wp plugin install advanced-custom-fields --version=6.8.13.1
wp config set WP_HTTP_BLOCK_EXTERNAL true --raw
wp plugin activate advanced-custom-fields --skip-plugins --context=admin
wp plugin is-active advanced-custom-fields
wp plugin activate woocommerce
wp plugin is-active woocommerce
wp plugin activate elementor
wp plugin is-active elementor
wp plugin list --fields=name,version,status
wp eval-file "$root/scripts/smoke-compatibility.php"
printf 'Disposable WordPress smoke tests passed.\n'
