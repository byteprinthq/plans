#!/usr/bin/env bash
# share.sh <id> [along]: copy the shared files into ext/<id>: src/plans.ts (if it has a browser part), php/Allowed.php and, for an extension that
# tells the menu something about a server ("along", or it is there already), php/Along.php. "share.sh plans" gives Plans itself the last one.
set -e; here=$(cd "$(dirname "$0")" && pwd); id=$1; dir=$here/../$1
if [ "$id" = plans ]; then sed 's|__NAMESPACE__|Plans|' "$here/share/Along.php" > "$here/php/Along.php"; echo "plans/php/Along.php"; exit; fi
[ -n "$id" ] && [ -f "$dir/extension.json" ] || { echo "usage: share.sh <id of an extension in ext/>"; exit 1; }
ns=$(python -c 'import json,sys;print(next(n for n,d in json.load(open(sys.argv[1],encoding="utf8"))["autoload"].items() if d.rstrip("/")=="php").rstrip("\\"))' "$(cygpath -m "$dir/extension.json" 2>/dev/null || echo "$dir/extension.json")" | tr -d '\r')
# Never over a file of the extension's own.
for f in src/plans.ts php/Allowed.php php/Along.php; do
  [ ! -e "$dir/$f" ] || grep -q 'Copied by ext/plans/share.sh' "$dir/$f" || { echo "$id/$f is there already and is not ours"; exit 1; }
done
[ -d "$dir/src" ] && cp "$here/share/plans.ts" "$dir/src/plans.ts" && echo "$id/src/plans.ts"
sed -e "s|__NAMESPACE__|${ns//\\/\\\\}|" -e "s|__ID__|$id|" "$here/share/Allowed.php" > "$dir/php/Allowed.php"; echo "$id/php/Allowed.php ($ns\\Allowed)"
if [ "$2" = along ] || [ -e "$dir/php/Along.php" ]; then
  sed "s|__NAMESPACE__|${ns//\\/\\\\}|" "$here/share/Along.php" > "$dir/php/Along.php"; echo "$id/php/Along.php"
fi
