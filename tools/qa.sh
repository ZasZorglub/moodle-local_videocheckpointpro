#!/usr/bin/env bash
# Run the regression suite and HTTP smoke checks using only disposable fixtures.
set -euo pipefail

if [[ $# -ne 2 ]]; then
    echo "Usage: bash tools/qa.sh MOODLE_GIT_CHECKOUT VIDEO_CHECKPOINT_CHECKOUT" >&2
    exit 2
fi
moodle_source="$(cd "$1" && pwd)"
base_source="$(cd "$2" && pwd)"
pro_source="$(cd "$(dirname "$0")/.." && pwd)"
test -f "$moodle_source/vendor/bin/phpunit"
test -f "$moodle_source/composer.phar"
test -f "$base_source/version.php"
qa_id="vcpro-qa-$(date +%s)-$$"
qa_url=http://127.0.0.1:8081
docker network create --internal "$qa_id" >/dev/null || exit 1
cleanup() {
    docker stop "$qa_id-db" >/dev/null 2>&1 || true
    docker network rm "$qa_id" >/dev/null 2>&1 || true
}
trap cleanup EXIT
docker run --rm -d --name "$qa_id-db" --network "$qa_id" --network-alias db --tmpfs /var/lib/postgresql/data -e POSTGRES_USER=vcpro -e POSTGRES_PASSWORD=qa-disposable-password postgres:17-alpine >/dev/null
for attempt in {1..20}; do
  docker exec "$qa_id-db" pg_isready -h 127.0.0.1 -U vcpro -d vcpro >/dev/null 2>&1 && break
  sleep 1
done
docker run --rm --name "$qa_id-php" --network "$qa_id" --network-alias moodle --env "VCPRO_WWWROOT=$qa_url" \
    --entrypoint bash --mount "type=bind,source=$moodle_source,target=/moodle,readonly" \
    --mount "type=bind,source=$base_source,target=/base,readonly" --mount "type=bind,source=$pro_source,target=/pro,readonly" \
    moodlehq/moodle-php-apache:8.3 -Eeuo pipefail -c '
mkdir -p /tmp/vcpro-moodle /tmp/vcpro-data /tmp/vcpro-phpunit
git -c safe.directory=/moodle -C /moodle archive HEAD | tar -C /tmp/vcpro-moodle -xf -
cp -a /moodle/vendor /tmp/vcpro-moodle/vendor
cp /moodle/composer.phar /tmp/vcpro-moodle/composer.phar
cd /tmp/vcpro-moodle
cp /pro/tools/phpunit-config.php config.php
webroot=.
[[ ! -f public/version.php ]] || webroot=public
mkdir -p "$webroot/mod/videocheckpoint" "$webroot/local/videocheckpointpro"
tar --exclude=./.git -C /base -cf - . | tar -C "$webroot/mod/videocheckpoint" -xf -
tar --exclude=./.git --exclude=./public-key.pem -C /pro -cf - . | tar -C "$webroot/local/videocheckpointpro" -xf -
php "$webroot/admin/tool/phpunit/cli/init.php" --disable-composer >/tmp/vcpro-init.log 2>&1 || { tail -100 /tmp/vcpro-init.log; exit 1; }
tail -4 /tmp/vcpro-init.log
vendor/bin/phpunit --testsuite local_videocheckpointpro_testsuite
vendor/bin/phpunit --testsuite mod_videocheckpoint_testsuite
find "$webroot/local/videocheckpointpro" -name "*.php" -exec php -l {} \;
umask 077
mkdir /tmp/vcpro-trials
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:2048 -out /tmp/vcpro-key.pem 2>/dev/null
bash "$webroot/local/videocheckpointpro/tools/qa_issuer.sh" /tmp/vcpro-key.pem /tmp/vcpro-trials
bash /pro/tools/qa_http.sh
'
