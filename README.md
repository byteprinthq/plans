# Plans

You decide, for every egg, which extensions are there and how they appear in the menu, and how much of each. A Rust server does not show "Proxy network";
a small plan may make one address, a large one ten.

Made by [Zrzur](https://zrzur.com), part of [Bloxent](https://github.com/bloxent): extensions and a new look for Pterodactyl v2.

![The table: games and eggs down, extensions across, a dot in every cell](art/table.webp)

## What you get

- **One table.** Games and their eggs down, extensions across. A press makes a cell closed, open or automatic; a whole game, egg or extension goes at once.
  Search, "same as another egg", and on a phone one egg with its list.
- **How each appears.** Shown or hidden, a name of your own in each language, an icon, the order, the place (tab of the game, entry of its own, only by
  search) and who sees it: everybody on the server, the owner and administrators, or only administrators. For all servers, a game, an egg or one server;
  the nearest counts, field by field, and the page says where a value comes from.
- **What people see.** The menu of such a server beside your work, for a helper, the owner or an administrator, changing while you work.
- **Sensible from the start.** A new egg gets by itself what is made for its game. "Suggest for all eggs" shows what it would change before you take it.
  A yellow dot marks what is open although it is not made for the game.
- **Plans and limits.** How much an egg gets of an extension: numbers, lists and switches that the extension declares.
- **Single servers.** What a server gets, why in words, and something of its own if you wish.
- **A way back.** One step back before saving, undo after it. Everything in one file, to read on another panel (eggs are matched by their id or name).
- **In the activity log.** What was opened, closed or changed in its appearance, by whom.

Without a single choice, every extension is open where it fits the game, with its usual limits. An extension that does not say which games it fits is open
everywhere until you close it.

Open and closed always count. Name, icon, order, place and hiding need a theme that reads them: [docs/for-extensions.md](docs/for-extensions.md) says how,
and the page of Plans tells you when your theme does not.

## Every feature in pictures

### Choose in the table

A press changes a cell; an accent border marks what you chose. Nothing counts before you save.

![Two extensions closed for one egg, and the bar to save](art/choose.webp)

### Say how each appears

Drag the lines or move them with the arrow keys. Beside them stands the menu as people will see it.

![The place of a game: tabs, entries, and the menu beside them](art/place.webp)

### Name, icon, place, and who sees it

![The settings of one extension on Rust servers](art/appearance.webp)

### Suggest for all eggs

A new egg gets by itself what is made for its game; Plans recognises the game, and you can correct it on the place of the egg or on the egg's own page.
The suggestions are about the rest: what is open where it makes no sense, and what is rarely needed. You take what you like.

![The suggestions, each with a tick](art/suggest.webp)

### Look up a server, and give it something of its own

![The list of servers](art/servers.webp)

### Set how much an egg gets

Under "Plans and limits": a plan has a name, its eggs and its limits.

![Web Domains: a plan with ten domains for one egg, and what all other eggs get](art/plan.webp)

### Two administrators at once

Changes to different things are put together. Where both changed the same, you are asked.

![The question, with what both changed](art/both.webp)

### Move everything to another panel

![The dialog to export and import](art/file.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The table in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="One game on a phone, in Arabic">

## Hidden is not closed

Hidden only leaves the menu and the search: whoever has the address still gets in. The same goes for who sees it. To refuse, choose closed.

## Closed means closed

A closed extension loses its menu entry, and every one of its pages' requests on that server is answered with 403, for everybody, administrators
included. Extensions made to work with Plans hide the entry; an extension of another maker keeps its entry, and opening it is refused.
One exception: for a game that was described in [Players](https://github.com/bloxent/players) itself, an administrator still finds Players in
that server's menu, and the page says where to open it.
What already exists (a backup, an address) stays; only new things are refused. Account pages, scheduled jobs and the like are each extension's own
to check: those made for Plans do.

## Install

You need Pterodactyl v2.

**In the panel.** Download the `.pteroext` file of the [newest release](https://github.com/bloxent/plans/releases/latest). In the admin area open **Extensions**, press **Install**,
choose the file and tick **Enable after install**. For an update do the same with the newer file; the panel asks before it replaces the old one.

**With one press.** Our page [Bloxent](https://github.com/bloxent/bloxent#install) in the admin area lists all our extensions, installs and updates them, and goes back when
you do not like a version. You bring it into the panel once.

**With one line.** [blx](https://github.com/bloxent/bloxent) is our tool for the machine the panel runs on. It installs, updates and takes back:

    blx install https://github.com/bloxent/plans

No other extension needs Plans.

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the word in its menu from the package, so that one stays
English unless the extension [Languages](https://github.com/bloxent/languages) is installed.

## Rights

The page is for administrators of the panel. People with servers never see it; for a server
they may see, their browser learns which extensions are closed or hidden there, and the names, icons and order you gave the others. A change for one server
is written into that server's activity log.

Servers made out of another one with [Splitter](https://github.com/bloxent/splitter) follow the exceptions and the appearance of the server they came from,
until they get their own. Each of them counts for itself.

## What leaves your panel

Nothing.

## Limits

- Games are recognised from what an egg starts, its image and its name. An egg nobody knows is "Not recognised": only extensions made for every game
  are open there, until you say what it is.
- Plans only takes away. A person without the right for a page does not get it because a plan is open.
- Under "Plans and limits", saving over a change somebody else made is refused, and what you typed stays.
- An own order takes the place of the usual one as a whole; extensions installed later come behind it.
- Icons are those the panel has; there are no pictures of your own.

## Remove it

    blx remove plans

Every extension then works as before. Remove it while it is switched on: a switched off extension is not told that it is being removed, and its table
`plansx_books` would stay.

## For extension makers

[CONTRACT.md](CONTRACT.md): a `plans.json`, two shared files and a few lines.

## Made by Zrzur

This is part of [Bloxent](https://github.com/bloxent), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.

The line "Bloxent by Zrzur" has to stay visible. Where it is removed or hidden, the extensions of Bloxent stop until it is back. The panel, its servers and its files are not touched, and nothing is sent to us. Other changes to the code are allowed as the license says.
