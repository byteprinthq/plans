#!/usr/bin/env bash
# dummy.sh <panel> install|remove: the stand-in extension of the tests, with the shared files copied in as share.sh does it.
# Installing goes through tests/put.sh, so it waits only in the short queue of that panel.
set -e; here=$(cd "$(dirname "$0")" && pwd); b=$here/../../..; export MSYS_NO_PATHCONV=1
if [ "$2" = remove ]; then BYP_HOME="$(cygpath -m "$b")/home-$1" BYP_PANEL=docker:$1-panel-1 "$(cygpath -w "$b/try/byp20.exe")" remove plansdummy --yes --wait; exit; fi
w=$here/.work; rm -rf "$w"; mkdir -p "$w/plans" "$w/plansdummy"; cp -r "$here/dummy/." "$w/plansdummy"; cp -r "$here/../share" "$here/../share.sh" "$w/plans"
bash "$w/plans/share.sh" plansdummy
(cd "$w/plansdummy" && bash "$b/gate.sh" build node ../../../../node_modules/vite/bin/vite.js build --logLevel warn && rm -rf src vite.config.mjs postcss.config.mjs)

bash "$b/turn.sh" bash "$here/put.sh" "$w/plansdummy" "$1"
