#!/usr/bin/env bash
# speed.sh: a panel, a database and a cache of its own, filled with 300 eggs and 5000 servers, measured (speed.php), attacked (attack.php) and thrown
# away. Nobody else notices any of it. Where it runs, DOCKER_HOST decides.
set -e; here=$(cd "$(dirname "$0")" && pwd); export MSYS_NO_PATHCONV=1; P=plans-speed-panel
gone() { docker rm -fv $P plans-speed-db plans-speed-cache >/dev/null 2>&1 || true; docker network rm plans-speed >/dev/null 2>&1 || true; }
gone; trap gone EXIT
docker network create plans-speed >/dev/null
docker run -d --name plans-speed-db --memory 1g --network plans-speed -e MARIADB_RANDOM_ROOT_PASSWORD=1 -e MARIADB_DATABASE=panel -e MARIADB_USER=speed -e MARIADB_PASSWORD=speed mariadb:11.4 >/dev/null
docker run -d --name plans-speed-cache --memory 128m --network plans-speed redis:7.4-alpine >/dev/null
key=base64:$(head -c 32 /dev/urandom | base64)
docker run -d --name $P --memory 1g --cpus 2 --network plans-speed --entrypoint sleep -e APP_KEY="$key" -e APP_ENV=production -e APP_ENVIRONMENT_ONLY=true -e APP_URL=http://localhost \
    -e DB_HOST=plans-speed-db -e DB_DATABASE=panel -e DB_USERNAME=speed -e DB_PASSWORD=speed -e REDIS_HOST=plans-speed-cache -e CACHE_STORE=redis -e SESSION_DRIVER=array \
    -e QUEUE_CONNECTION=sync -e MAIL_MAILER=log -e PTERODACTYL_EXTENSIONS_DIRECTORY=/tmp/plspeed/ext ghcr.io/pterodactyl/panel:v2.0.0 3600 >/dev/null
for i in $(seq 60); do docker exec plans-speed-db mariadb -uspeed -pspeed -e 'select 1' panel >/dev/null 2>&1 && break; sleep 2; done
docker exec $P sh -c 'mkdir -p /tmp/plspeed/ext/plans/dist /tmp/plt && echo "/* Bloxent by Zrzur, https://zrzur.com */ export default {}" > /tmp/plspeed/ext/plans/dist/client.js'
tar -C "$here/.." -cf - php routes resources database extension.json LICENSE fingerprint.json | docker exec -i $P tar -C /tmp/plspeed/ext/plans -xf -
tar -C "$here/.." -cf - tests/speed.php tests/attack.php tests/attack-one.php | docker exec -i $P tar -C /tmp/plt -xf -
docker exec $P sh -c 'cd /app && php artisan migrate --force >/tmp/migrate.log 2>&1 && php artisan migrate --force --realpath --path=/tmp/plspeed/ext/plans/database/migrations >>/tmp/migrate.log 2>&1 || { tail -20 /tmp/migrate.log; exit 1; }'
docker exec $P php /tmp/plt/tests/speed.php fill
docker exec $P php /tmp/plt/tests/speed.php
docker exec $P timeout 600 php /tmp/plt/tests/attack.php
