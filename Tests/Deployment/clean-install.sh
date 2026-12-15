#!/usr/bin/env bash
# A clean consumer installation: the package as Composer ships it (git
# archive, so export-ignore applies) required by a new TYPO3 project with
# none of the optional dependencies, set up from scratch on SQLite in the
# Production context, then checked over HTTP and with the CLI.
#
#   Tests/Deployment/clean-install.sh <TYPO3 version, e.g. 14.3> <empty work directory>
#
# Needs php, composer, curl, jq and git.
set -euo pipefail

readonly typo3Version="$1"
mkdir -p "$2/package"
readonly work="$(cd "$2" && pwd)"
readonly repository="$(cd "$(dirname "$0")/../.." && pwd)"
readonly port="${CLEAN_INSTALL_PORT:-8089}"
readonly base="http://127.0.0.1:${port}"

git -C "$repository" archive HEAD | tar -x -C "$work/package"
cd "$work"

cat > composer.json <<JSON
{
    "name": "acme/clean-install",
    "type": "project",
    "repositories": [
        {"type": "path", "url": "package", "options": {"symlink": false}}
    ],
    "require": {
        "maikschneider/tca-api-headless": "*@dev",
        "typo3/cms-core": "^${typo3Version}",
        "typo3/cms-install": "^${typo3Version}"
    },
    "config": {
        "allow-plugins": {
            "typo3/class-alias-loader": true,
            "typo3/cms-composer-installers": true
        }
    }
}
JSON
composer update --no-interaction --no-progress

for optional in typo3/cms-form typo3/cms-felogin typo3/cms-indexed-search typo3/cms-redirects typo3/cms-workspaces b13/container; do
    if composer show "$optional" > /dev/null 2>&1; then
        echo "The optional dependency $optional was installed." >&2
        exit 1
    fi
done
for package in typo3/cms-core maikschneider/tca-api maikschneider/tca-api-headless; do
    composer show "$package" | grep -E '^(name|versions)'
done

export TYPO3_CONTEXT=Production
vendor/bin/typo3 setup --no-interaction --force --driver=sqlite --server-type=other \
    --admin-username=admin --admin-user-password='Clean-1nstall!' --admin-email=admin@example.com \
    --project-name='Clean install' --create-site="${base}/"

config="$(ls config/sites/*/config.yaml)"
site="$(basename "$(dirname "$config")")"
if grep -q '^dependencies:' "$config"; then
    sed -i 's|^dependencies:.*$|dependencies:\n  - maikschneider/tca-api-headless|' "$config"
else
    printf 'dependencies:\n  - maikschneider/tca-api-headless\n' >> "$config"
fi
vendor/bin/typo3 extension:setup
vendor/bin/typo3 cache:flush

if vendor/bin/typo3 list --raw | grep -q '^tca-api-headless:forms:clean-up'; then
    echo 'The forms clean-up command exists without EXT:form.' >&2
    exit 1
fi

vendor/bin/typo3 tca-api:openapi "$site" --output "$work/openapi.json"
paths="$(jq -r '.paths | keys[]' "$work/openapi.json")"
for expected in /_api/headless_pages /_api/headless_pages/{uid} /_api/headless_navigation/{uid} /_api/headless_bootstrap /_api/headless_sitemap; do
    grep -qxF "$expected" <<< "$paths" || { echo "The OpenAPI document lacks $expected." >&2; exit 1; }
done
if grep -E 'headless_(forms|session|password|search)' <<< "$paths"; then
    echo 'The OpenAPI document describes resources of absent optional dependencies.' >&2
    exit 1
fi

php -S "127.0.0.1:${port}" -t public public/index.php > "$work/server.log" 2>&1 &
server=$!
trap 'kill "$server"' EXIT
for _ in $(seq 1 50); do
    curl -s -o /dev/null "$base/" && break
    sleep 0.2
done

# Asserts the status of a GET and prints the body.
get() {
    local status
    status="$(curl -s -o "$work/body.json" -w '%{http_code}' "$base$1")"
    if [ "$status" != "$2" ]; then
        echo "GET $1 answered $status, expected $2:" >&2
        head -c 500 "$work/body.json" >&2
        exit 1
    fi
    cat "$work/body.json"
}

root="$(get '/_api/headless_pages?path=/' 200 | jq -er '."hydra:member"[0].uid')"
get "/_api/headless_pages/${root}" 200 | jq -e '.regions | type == "object"' > /dev/null
get "/_api/headless_navigation/${root}" 200 | jq -e '.uid' > /dev/null
get '/_api/headless_bootstrap' 200 | jq -e '.site' > /dev/null
get '/_api/headless_sitemap' 200 > /dev/null
for absent in /_api/headless_forms/1 /_api/headless_session /_api/headless_search?q=a; do
    get "$absent" 404 > /dev/null
done

echo "Clean install on TYPO3 ${typo3Version}: OK"
