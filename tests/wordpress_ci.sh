#!/usr/bin/env bash
set -euo pipefail

plugin=${1:?Missing plugin directory}
image=${2:?Missing WordPress image}
test -f "$plugin/fapi-member.php"

export MYSQL_ROOT_PASSWORD
MYSQL_ROOT_PASSWORD=$(openssl rand -hex 24)
database=$(docker run -d --rm --network none --tmpfs /var/lib/mysql \
    -e MYSQL_ROOT_PASSWORD -e MYSQL_DATABASE=review mysql:8 --skip-log-bin)
trap 'docker stop "$database" >/dev/null' EXIT
docker exec "$database" sh -ec 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysqladmin -h 127.0.0.1 --wait=60 --silent ping'

export WORDPRESS_DB_PASSWORD="$MYSQL_ROOT_PASSWORD"
docker run --rm --network "container:$database" \
    -e WORDPRESS_DB_HOST=127.0.0.1 -e WORDPRESS_DB_USER=root \
    -e WORDPRESS_DB_PASSWORD -e WORDPRESS_DB_NAME=review \
    -e WORDPRESS_TABLE_PREFIX=fapi_member_test_ci_ -e WORDPRESS_DEBUG=1 \
    -v "$plugin:/usr/src/wordpress/wp-content/plugins/fapi-member:ro" \
    -v "$PWD/tests:/tests:ro" -w /usr/src/wordpress "$image" sh -ec '
        cp wp-config-docker.php wp-config.php
        php /tests/wordpress_ci.php install
        php /tests/wordpress_ci.php activate
        php /tests/wordpress_ci.php review
        php /tests/wordpress_ci.php option-error fapiMemberVersion
        php /tests/wordpress_ci.php schema-error fm_member_activity
        php /tests/wordpress_ci.php schema-error fm_membership_changes
        php /tests/wordpress_ci.php partial-statistics
        php /tests/wordpress_ci.php option-error fapiMemberApiToken
        php /tests/wordpress_ci.php partial-upgrade
        php /tests/wordpress_ci.php upgrade
        php /tests/wordpress_ci.php schedule-error
        php /tests/wordpress_ci.php unschedule-error
        php /tests/wordpress_ci.php schedule-retry
        php /tests/wordpress_ci.php option-error fapi_member_legacy_statistics_tables
        php /tests/wordpress_ci.php statistics-retry
        php /tests/wordpress_ci.php upgrade-without-version
        php /tests/wordpress_ci.php current-statistics
        php /tests/wordpress_ci.php uninstall
        php /tests/wordpress_ci.php activate
        php /tests/wordpress_ci.php reinstalled
        WP_ENVIRONMENT_TYPE=production php /tests/wordpress_ci.php import
        WP_ENVIRONMENT_TYPE=local php /tests/wordpress_ci.php import
        test ! -s wp-content/debug.log || { cat wp-content/debug.log; exit 1; }
    '
