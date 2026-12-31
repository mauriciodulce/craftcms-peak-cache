#!/usr/bin/env bash
# Tries the server rules in nginx, Apache and Caddy. Needs Docker, and the database of the tests.
set -euo pipefail

root="$(cd "$(dirname "$0")/../.." && pwd)"
work="$(mktemp -d "${TMPDIR:-/tmp}/peak-cache-servers.XXXXXX")"
network="peak-cache-servers-$$"
trap 'docker rm -f "$network-php" "$network-nginx" "$network-apache" "$network-caddy" >/dev/null 2>&1 || true; docker network rm "$network" >/dev/null 2>&1 || true; rm -rf "$work"' EXIT

(cd "$root" && PEAK_CACHE_RULES="$work/rules" vendor/bin/pest --compact tests/Feature/ServerRulesTest.php)
docker network create "$network" >/dev/null

for scenario in default separate ignore proxy folder; do
   php "$root/tests/servers/site.php" "$work" "$scenario"
   docker rm -f "$network-php" "$network-nginx" "$network-apache" "$network-caddy" >/dev/null 2>&1 || true
   docker run -d --name "$network-php" --network "$network" --network-alias php -v "$work/public:/site/public:ro" php:8.5-fpm-alpine >/dev/null
   docker run -d --name "$network-nginx" --network "$network" -p 127.0.0.1::80 -v "$work/public:/site/public:ro" -v "$work/nginx.conf:/etc/nginx/conf.d/default.conf:ro" nginx:alpine >/dev/null
   docker run -d --name "$network-apache" -p 127.0.0.1::80 -v "$work/public:/site/public:ro" -v "$work/apache.conf:/etc/apache2/sites-enabled/000-default.conf:ro" php:8.5-apache sh -c 'a2enmod -q rewrite headers && apache2-foreground' >/dev/null
   docker run -d --name "$network-caddy" --network "$network" -p 127.0.0.1::80 -v "$work/public:/site/public:ro" -v "$work/Caddyfile:/etc/caddy/Caddyfile:ro" caddy:2-alpine >/dev/null
   sleep 3

   for server in nginx apache caddy; do
      port="$(docker port "$network-$server" 80/tcp | head -1 | sed 's/.*://')"
      php "$root/tests/servers/check.php" "$server" "$scenario" "$port" || { docker logs "$network-$server" 2>&1 | tail -20; exit 1; }
   done
done
