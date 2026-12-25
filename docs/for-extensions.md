# For extensions and themes

What Plans 2.0 tells others. How an extension asks whether it is open is in [CONTRACT.md](../CONTRACT.md) and did not change: open without Plans, and
the same calls, files and answers as in 1.x.

## How a server's menu looks

The owner decides for everywhere, for a game, for an egg and for a single server how each extension appears. The nearest of them wins, field by field.
The result for one person and one server is small and finished: nothing has to be worked out by whoever draws the menu.

### In PHP

    \Plans\Plans::appearance(Server $server, User $user): array

The same array as `look` below. It never throws, and is kept for the request. Ask first whether Plans is there, as `share/Allowed.php` does.

### In the browser

It comes with the panel's own answer about a server, beside `closed`. No request of its own.

    server.meta.extensions.plans = {
        "closed": ["market"],
        "look": {
            "v": 1,
            "game": "rust",
            "title": "Rust",
            "sorted": true,
            "items": [
                { "id": "rusttools", "place": "tab", "tab": "overview" },
                { "id": "players", "place": "tab", "tab": "players", "name": "Survivors", "icon": "users" },
                { "id": "files", "place": "entry" },
                { "id": "splitter", "place": "search" }
            ],
            "hidden": ["trash"]
        }
    }

| Field | What it says |
|---|---|
| `closed` | Ids that are closed on this server. Their addresses answer 403. As in 1.x. |
| `look.v` | 1. A theme that finds another number, or no `look`, draws the menu as it does without Plans. |
| `look.game` | The game of the server's egg: one of the ids in CONTRACT.md, `other` when nobody recognised it. |
| `look.title` | The name of that game in the language of the person. The name of the one entry that holds the tabs. |
| `look.sorted` | `true`: the owner put `items` in this order. `false`: it is the usual order, and a theme may arrange or group as it likes. |
| `look.items` | Every open extension with an entry in the menu of a server that this person is to be shown, first to last. |
| `items[].id` | The id of the extension (`extensionId` of a menu entry). |
| `items[].place` | `tab`: a tab on the page of the game. `entry`: an entry of its own. `search`: in no menu, found by the search only. |
| `items[].tab` | Only with `tab`: what kind of tab. `overview`, `settings`, `players`, `worlds`, `mods`, `version` or `more`. |
| `items[].name` | Only where the owner gave one, in the language of the person. Text, never markup. Without it: the entry's usual name. |
| `items[].icon` | Only where the owner chose one: a name of the panel's icons (`NamedIcon`). Without it: the entry's usual icon. |
| `look.hidden` | Open, but not shown to this person: not in the menu and not in the search. Whoever has the address gets in. |

`items` can name an extension whose entry is not in the menu, because the extension itself finds nothing to do on this server or the person lacks a right:
skip it. An extension that is in none of the three lists (installed a moment ago) is drawn as without Plans. An extension stands in `items` once, whatever the
number of its pages. Hidden is not closed: never use `hidden` to decide what somebody may do.

A theme that draws all this says so with a file `plans.json` beside its `extension.json`: `{ "version": 1, "appearance": 1 }`. Without it the page of Plans
tells the owner that the theme in use only follows open and closed.

### What kind of tab an extension is

An extension made for some games (`games` in its `plans.json` is a list) is a tab, unless the owner says otherwise; one made for every game is an entry.
On a server whose game is `other` there is no page of a game, so everything that would be a tab is an entry. The kind of tab is `"tab"` in `plans.json`,
one of the seven above. Plans knows the kinds of Byteprint's own extensions; everything else without that line is `more`.
