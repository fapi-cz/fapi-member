#!/bin/sh
set -eu

wp core is-installed || { echo "Install the local WordPress first." >&2; exit 1; }
wp plugin is-active fapi-member || { echo "Activate FAPI Member for runtime checks." >&2; exit 1; }

if ! wp plugin is-installed plugin-check; then
    wp plugin install plugin-check --activate
elif ! wp plugin is-active plugin-check; then
    wp plugin activate plugin-check
fi

wp plugin list --name=fapi-member,plugin-check --fields=name,version,status --skip-update-check
# Plugin Check exits successfully even for findings. --quiet suppresses only the success message.
findings=$(wp plugin check fapi-member --require=./wp-content/plugins/plugin-check/cli.php --quiet)
if [ -n "$findings" ]; then
    printf '%s\n' "$findings"
    exit 1
fi
echo "Plugin Check passed without errors or warnings."
