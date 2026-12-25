#!/usr/bin/env bash
# same.sh <panel>: the page's preview and table (src/looks.ts, src/logic.ts) against the panel's PHP. The files are in /tmp/plt already (run.sh).
cd "$(dirname "$0")"; export MSYS_NO_PATHCONV=1
docker exec "$1-panel-1" php /tmp/plt/tests/same.php | node --no-warnings same.mjs
