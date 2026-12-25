#!/usr/bin/env bash
# run.sh <panel>: everything that needs no database of its own, on a test panel of this computer. The stand-in is there only for the tests.
cd "$(dirname "$0")/.."; export MSYS_NO_PATHCONV=1; box=$1-panel-1; bad=0
trap 'bash tests/dummy.sh "$1" remove >/dev/null 2>&1 || echo "The stand-in plansdummy is still installed"' EXIT
docker exec "$box" sh -c 'rm -rf /tmp/plt; mkdir -p /tmp/plt' && tar --exclude=.work -cf - php tests | docker exec -i "$box" tar -C /tmp/plt -xf - || exit 2
docker exec "$box" php /tmp/plt/tests/units.php || bad=1
bash tests/same.sh "$1" || bad=1
docker exec "$box" timeout 600 php /tmp/plt/tests/along.php || bad=1
if bash tests/dummy.sh "$1" install >tests/.dummy.log 2>&1; then docker exec "$box" timeout 900 php /tmp/plt/tests/panel.php || bad=1
else echo "NOT RUN: the stand-in could not be installed"; tail -5 tests/.dummy.log; bad=1; fi
rm -f tests/.dummy.log; exit $bad
