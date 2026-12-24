#!/usr/bin/env bash
# put.sh <folder> <panel>: check, pack and install a built stand-in. The name lets turn.sh use the short queue of that panel.
set -e; export MSYS_NO_PATHCONV=1 BYP_HOME="$(cygpath -m "$(cd "$(dirname "$0")/../../.." && pwd)")/home-$2" BYP_PANEL=docker:$2-panel-1
byp=$(cygpath -w "$(cd "$(dirname "$0")/../../.." && pwd)/try/byp20.exe")
cd "$1"; "$byp" validate . >/dev/null; "$byp" package >/dev/null; "$byp" install "$(ls -t *.byp | head -1)" --yes --wait
