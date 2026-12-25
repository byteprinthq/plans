# The contract of Plans: what an extension does so that the owner can steer it per game

Four things. Without Plans installed, the extension behaves exactly as before.

    bash ext/plans/share.sh <id>     # copies src/plans.ts and php/Allowed.php (run it again when Plans says they changed)
    python ext/plans/check.py <id>   # plans.json and its words; must say "in order"

1. `plans.json` in the root of the extension, and `resources/lang/<l>/plans.php` in en ar de fr es ru zh-Hans (and zh if you have that folder).
2. Browser: hide what the person cannot use.
3. PHP: obey the limits.
4. Nothing else. Closed pages are refused by Plans itself: every `api/client/servers/{server}/extensions/<id>/...` route answers 403.

## plans.json
    { "version": 1,
      "games": ["minecraft-java", "minecraft-bedrock"],   // or "all"
      "tab": "players",                                   // optional, for a game: what kind of tab it is on the page of the game
      "closing": "stays",                                 // optional: what stays when closed later, key closing.stays
      "limits": {
        "names":  { "type": "number", "min": 0, "max": 100, "default": 1, "unit": "", "none": 0 },  // unit "", MB or GB; none: optional, the value meaning "no limit"
        "kinds":  { "type": "choices", "of": ["plugins", "mods"], "default": ["plugins", "mods"] },
        "wake":   { "type": "switch", "default": true } } }
(No comments in the real file.) `default` is what the extension does today. `"limits": {}` is fine: then it is only open or closed.

`tab` is overview, settings, players, worlds, mods, version or more. How the owner's menu reaches a theme: [docs/for-extensions.md](docs/for-extensions.md).

Game ids: minecraft-java minecraft-proxy minecraft-bedrock rust ark-se ark-sa palworld cs2 garrysmod source fivem valheim terraria 7dtd zomboid
satisfactory factorio dayz arma enshrouded vrising unturned conan dst hytale squad scpsl voice bot web database.
An egg nobody recognises is "other": only extensions with `"games": "all"` are open there.

Words: flat keys, one per line, no nesting: `'names'`, `'names_help'`, `'kinds'`, `'kinds_help'`, `'kinds.plugins'`, `'closing.stays'`.
Name the number so that it reads without the value ("Names per server", "Downloads per day").

## Worked example: subdomains
`ext/subdomains/plans.json`

    { "version": 1, "games": "all", "closing": "stays",
      "limits": { "names": { "type": "number", "min": 0, "max": 100, "default": 1, "unit": "" } } }

`resources/lang/en/plans.php`

    <?php
    return [
        'names' => 'Names per server',
        'names_help' => 'How many addresses one server may have.',
        'closing.stays' => 'Names that exist keep working; no new ones can be made.',
    ];

`extension.json`, every server screen: `"when": { "runtime": true }` (beside egg rules you already have).

`src/index.tsx`. A screen with `"when": runtime` MUST get `visible`, and a `visible` without it fails to load.

    import { useOpen } from './plans';

    screens.register('main', () => import('./Page'), { visible: ({ server }) => useOpen('subdomains', server) });

    // Already had a rule of your own: both must hold. Call the hook first (hooks are not skipped by &&).
    visible: function useHere({ server }) {
        const open = useOpen('subdomains', server);
        return open && looksLikeMinecraft(server);
    },

Slots, docks and buttons in other pages: the same hook around them.

    function Dock() {
        const server = useCurrentServerRequired();
        if (!useOpen('subdomains', server)) return null;
        ...
    }

A card on the dashboard passes that card's server (or its uuid). Admin and account pages are never hidden.

## A page that only some servers have: no request of its own
Every request starts the whole panel. So Plans, and every extension whose menu entry depends on the server, puts its answer into the panel's own answer
about that server (`meta.extensions.<id>`). `share.sh <id> along` copies `php/Along.php`; each extension does it for itself and needs no other one.

    // boot(): the same check of rights as the route; no node, nobody outside; null where only the route knows
    Along::with($this->id(), fn (User $user, Server $server): array => ['fits' => $user->can('ext.<id>.view', $server) && Place::fits($server)]);

    // visible: useSaid() from ./plans. Undefined (an answer without it) means: ask the route as before, so the route stays.
    const said = useSaid<{ fits: boolean }>('<id>', uuid);

The browser asks for that answer again when somebody opens another page after 30 seconds, and once a minute while the tab is seen, one request for all
extensions together. `askAgain()` asks at once, after a change of yours that the menu shows. `php tests/along.php` in a panel compares it with every route.

`useOpen` takes its answer from there too. Without it, it waits with React suspense while the one shared request runs (the panel then shows its own spinner for your
screen; a slot shows nothing). So call it inside a screen predicate or inside a component of yours, never after an early return.

`php/`: in your own namespace, nothing to register.

    $limit = (int) Allowed::limit($server, 'names', 1);
    // Count inside the lock or transaction in which the row is made, so that two at once cannot pass it.
    if ($names >= $limit) {
        throw new Refused('limit', ['count' => $limit]);      // a sentence that names the number
    }

- Lowering a limit or closing takes nothing away: what exists stays and keeps working; only new things are refused.
- `Allowed::open($server)` before a job, schedule or command STARTS something new, and in anything that works on a server
  without going through `.../servers/{server}/extensions/<id>/...` (account pages, wrapAction, webhooks, the console).
- A rule per egg that you already have stays: the stricter of the two wins.
- `number`: compare with your `none` value yourself (`$limit === 0` means no limit, if `"none": 0`).
- `choices` gives a list of the allowed words, `switch` a bool. The value is always valid for your plans.json.
- A game in `games` is only the automatic choice; the owner can open an extension elsewhere. Do not check the game again yourself
  to refuse (a check of your own about what really works, such as "is there a server.properties", stays).
