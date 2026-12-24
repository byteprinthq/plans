#!/usr/bin/env bash
# speed.sh <panel>: a MariaDB of its own beside the test panel, filled, measured and thrown away.
set -e; here=$(cd "$(dirname "$0")" && pwd); P=$1-panel-1; export MSYS_NO_PATHCONV=1
trap 'docker rm -f plans-speed-db >/dev/null 2>&1; docker exec $P rm -rf /tmp/plspeed' EXIT
docker run -d --name plans-speed-db --memory 1g --network "$1_default" -e MARIADB_RANDOM_ROOT_PASSWORD=1 -e MARIADB_DATABASE=panel -e MARIADB_USER=speed -e MARIADB_PASSWORD=speed mariadb:11.4 >/dev/null
for i in $(seq 60); do docker exec plans-speed-db mariadb -uspeed -pspeed -e 'select 1' panel >/dev/null 2>&1 && break; sleep 3; done
env=(-e DB_HOST=plans-speed-db -e DB_DATABASE=panel -e DB_USERNAME=speed -e DB_PASSWORD=speed -e CACHE_PREFIX=plansspeed_ -e CACHE_STORE=redis)
docker exec $P sh -c 'mkdir -p /tmp/plspeed/ext && cp -r /app/extensions/plans /tmp/plspeed/ext/'
docker exec "${env[@]}" $P sh -c 'cd /app && php artisan migrate --force >/tmp/plspeed/migrate.log 2>&1 && php artisan migrate --force --realpath --path=/tmp/plspeed/ext/plans/database/migrations >>/tmp/plspeed/migrate.log 2>&1 || { tail -20 /tmp/plspeed/migrate.log; exit 1; }'
docker exec "${env[@]}" -e PTERODACTYL_EXTENSIONS_DIRECTORY=/tmp/plspeed/ext $P php /tmp/plt/tests/speed.php fill
docker exec "${env[@]}" -e PTERODACTYL_EXTENSIONS_DIRECTORY=/tmp/plspeed/ext $P php /tmp/plt/tests/speed.php
