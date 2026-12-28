#!/usr/bin/env bash
# put.sh <folder> <panel>: check, pack and install a built stand-in. The name lets turn.sh use the short queue of that panel.
set -e; export MSYS_NO_PATHCONV=1 BLX_HOME="$(cygpath -m "$(cd "$(dirname "$0")/../../.." && pwd)")/home-$2" BLX_PANEL=docker:$2-panel-1
blx=${BLX:-$(cygpath -w "$(cd "$(dirname "$0")/../../.." && pwd)/local/blx.exe")}
cd "$1"; "$blx" validate . >/dev/null; "$blx" package >/dev/null; "$blx" install "$(ls -t *.blx | head -1)" --yes --wait
