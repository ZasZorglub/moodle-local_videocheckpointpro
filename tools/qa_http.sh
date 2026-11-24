#!/usr/bin/env bash
# Exercise page and download endpoints on the disposable Moodle service.
set -euo pipefail
umask 077

cd /tmp/vcpro-moodle
webroot=public
test -f "$webroot/version.php"
plugin="$webroot/local/videocheckpointpro"
work=$(mktemp -d)
php admin/cli/install_database.php --agree-license --fullname="Video Checkpoint QA" --shortname="QA" \
    --adminuser=admin --adminpass='Qa-Disposable-01!' --adminemail=qa@example.invalid >"$work/install" 2>&1 \
    || { tail -20 "$work/install"; exit 1; }
courseid=$(php "$plugin/tools/http-fixture.php")
[[ "$courseid" =~ ^[0-9]+$ ]]
php -S 127.0.0.1:8081 -t "$webroot" >"$work/server" 2>&1 &
worker=$!
trap 'kill "$worker"' EXIT
trap 'tail -15 "$work/server" >&2' ERR

login() {
    local username="$1" password="$2" jar="$3" token
    curl -fsS --retry 4 --retry-connrefused -c "$jar" "$VCPRO_WWWROOT/login/index.php" >"$work/login"
    token=$(sed -n 's/.*name="logintoken" value="\([^"]*\)".*/\1/p' "$work/login" | head -1)
    test -n "$token"
    curl -fsS -L -b "$jar" -c "$jar" --data-urlencode "username=$username" --data-urlencode "password=$password" \
        --data-urlencode "logintoken=$token" "$VCPRO_WWWROOT/login/index.php" >"$work/logged-in"
}

login admin 'Qa-Disposable-01!' "$work/admin"
url="$VCPRO_WWWROOT/local/videocheckpointpro/index.php?courseid=$courseid"
curl -fsS -b "$work/admin" "$url" >"$work/inactive"
grep -Fq "requires an active licence" "$work/inactive"
openssl pkey -in /tmp/vcpro-key.pem -pubout -out "$plugin/public-key.pem"
fingerprint=$(printf "%s" "$VCPRO_WWWROOT" | sha256sum | cut -d" " -f1)
for term in active expired; do
    mkdir "$work/$term-registry"
    start=$(date -u +%Y-%m-%dT%H:%M:%SZ)
    if [[ "$term" == expired ]]; then
        start=2020-01-01T00:00:00Z
    fi
    php "$plugin/tools/issue_licence.php" /tmp/vcpro-key.pem "$work/$term-registry" "$fingerprint" starter trial "$start" \
        >"$work/licence"
    php admin/cli/cfg.php --component=local_videocheckpointpro --name=licence --set="$(<"$work/licence")" >/dev/null
    curl -fsS -b "$work/admin" "$url" >"$work/$term"
    if [[ "$term" == active ]]; then
        grep -Fq "Not started" "$work/active"
        grep -Fq "Checkpoint analysis" "$work/active"
        sesskey=$(sed -n 's/.*name="sesskey" value="\([^"]*\)".*/\1/p' "$work/active" | head -1)
        test -n "$sesskey"
        curl -fsS -b "$work/admin" -d "sesskey=$sesskey" "$url&download=learners" >"$work/csv"
        grep -Fq "'=QA Learner" "$work/csv"
        login qa-learner 'Qa-Disposable-04!' "$work/learner"
        curl -sS -b "$work/learner" "$url" >"$work/denied"
        grep -Fq "There are no Video Checkpoint activities available to report on." "$work/denied"
    else
        grep -Fq "The Pro licence has expired." "$work/expired"
        curl -sS -b "$work/admin" -d "sesskey=$sesskey" "$url&download=learners" >"$work/expired-download"
        grep -Fq "The Pro licence has expired." "$work/expired-download"
    fi
done
echo "Verified report HTTP, CSV formula protection, learner denial and licence expiry."
