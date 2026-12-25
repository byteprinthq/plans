"""check.py <id> [...]: is ext/<id>/plans.json in order, and its words there in all languages? Exit 1 when not."""
import json, os, re, sys

here = os.path.dirname(os.path.abspath(__file__))
LANGUAGES = ["en", "ar", "de", "fr", "es", "ru", "zh-Hans"]
GAMES = ("minecraft-java minecraft-proxy minecraft-bedrock rust ark-se ark-sa palworld cs2 garrysmod source fivem valheim terraria "
         "7dtd zomboid satisfactory factorio dayz arma enshrouded vrising unturned conan dst hytale squad scpsl voice bot web database").split()
KEY = re.compile(r"^[a-z][a-z0-9_]{0,39}$")
TABS = ["overview", "settings", "players", "worlds", "mods", "version", "more"]
UNITS = ["", "MB", "GB"]


def words(path):
    """The keys of a flat word file, one word per line: 'key' => 'text',"""
    found = {}
    with open(path, encoding="utf8") as file:
        for line in file:
            match = re.match(r"""^\s*'([^']+)'\s*=>\s*(['"])(.*)\2,\s*$""", line.rstrip("\n"))
            if match:
                found[match[1]] = match[3]
    return found


def number(value):
    return isinstance(value, int) and not isinstance(value, bool)


def check(folder):
    problems, path = [], os.path.join(folder, "plans.json")
    try:
        with open(path, encoding="utf8") as file:
            data = json.load(file)
    except (OSError, ValueError) as error:
        return [f"plans.json: {error}"]
    if not isinstance(data, dict) or data.get("version") != 1:
        return ['plans.json: an object with "version": 1']
    problems += [f"unknown entry: {key}" for key in data if key not in ("version", "games", "closing", "limits", "tab", "appearance")]
    games = data.get("games")
    if games not in ("all", ["all"]):
        if not isinstance(games, list) or not games:
            problems.append('games: "all" or a list of game ids')
        else:
            problems += [f"games: unknown game {game}" for game in games if game not in GAMES]
    if "tab" in data and data["tab"] not in TABS:
        problems.append("tab: one of " + ", ".join(TABS))
    if data.get("appearance", 1) != 1:
        problems.append("appearance: 1, and only for a theme that draws it")
    needed = []
    closing = data.get("closing")
    if closing is not None:
        if isinstance(closing, str) and KEY.match(closing):
            needed.append(f"closing.{closing}")
        else:
            problems.append("closing: a short word, the key of its sentence")
    limits = data.get("limits", {})
    if not isinstance(limits, dict):
        return problems + ["limits: an object"]
    for key, limit in limits.items():
        if not KEY.match(key) or key == "closing" or key.endswith("_help") or not isinstance(limit, dict):
            problems.append(f"{key}: not a usable limit (small letters, digits, _; not closing, not ..._help)")
            continue
        needed += [key, f"{key}_help"]
        kind, default = limit.get("type"), limit.get("default")
        extra = {"number": ["min", "max", "unit", "none"], "choices": ["of"], "switch": []}.get(kind)
        if extra is None:
            problems.append(f"{key}: type is number, choices or switch")
            continue
        problems += [f"{key}: unknown entry {name}" for name in limit if name not in ["type", "default", *extra]]
        if kind == "number":
            low, high = limit.get("min"), limit.get("max")
            if not (number(low) and number(high) and number(default) and 0 <= low <= high):
                problems.append(f"{key}: min, max and default are whole numbers, 0 <= min <= max")
                continue
            none = limit.get("none")
            if none is not None and not (number(none) and low <= none <= high):
                problems.append(f"{key}: none lies between min and max")
            if not low <= default <= high:
                problems.append(f"{key}: default is outside min and max")
            if limit.get("unit", "") not in UNITS:
                problems.append(f"{key}: unit is empty, MB or GB (say anything else in the name)")
        elif kind == "choices":
            of = limit.get("of")
            if not (isinstance(of, list) and of and len(set(of)) == len(of) and all(isinstance(o, str) and KEY.match(o) for o in of)):
                problems.append(f"{key}: of is a list of different short words")
                continue
            needed += [f"{key}.{choice}" for choice in of]
            if not (isinstance(default, list) and len(set(default)) == len(default) and all(choice in of for choice in default)):
                problems.append(f"{key}: default is a list out of 'of'")
        elif not isinstance(default, bool):
            problems.append(f"{key}: default is true or false")
    if not needed:
        return problems
    languages = LANGUAGES + (["zh"] if os.path.isdir(os.path.join(folder, "resources", "lang", "zh")) else [])
    for language in languages:
        file = os.path.join(folder, "resources", "lang", language, "plans.php")
        if not os.path.isfile(file):
            problems.append(f"{language}: resources/lang/{language}/plans.php is missing")
            continue
        found = words(file)
        problems += [f"{language}: {key} is missing" for key in needed if not found.get(key, "").strip()]
        problems += [f"{language}: {key} is not used by plans.json" for key in found if key not in needed]
    return problems


if __name__ == "__main__":
    ids = sys.argv[1:] or sorted(d for d in os.listdir(os.path.join(here, "..")) if os.path.isfile(os.path.join(here, "..", d, "plans.json")))
    failed = False
    for one in ids:
        out = check(os.path.join(here, "..", one))
        failed = failed or bool(out)
        print(f"{one:15}", "\n                ".join(out) or "in order")
    sys.exit(1 if failed else 0)
