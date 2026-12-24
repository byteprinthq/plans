# Plans

You decide, for each extension, which eggs get it and how much of it. A Rust server does not show "Proxy network"; a small plan may make one address,
a large one ten.

Made by [Zrzur](https://zrzur.com), part of [Byteprint](https://github.com/byteprinthq): extensions and a new look for Pterodactyl v2.

![All extensions, each with how many eggs it is open for](art/page.webp)

## What you get

- **Plans per extension.** A plan holds one or many eggs and says: automatic, open or closed, and how much (numbers, lists, switches that the extension
  declares). Eggs are chosen with search and "all of this game". Everything else falls under "All other eggs".
- **One plan for many extensions.** Choose the eggs once, tick the extensions, save.
- **Suggest plans.** One plan for each game found on your panel, shown before anything is saved.
- **Exceptions** for single servers.
- **Eggs.** Every egg with its recognised game (you can correct it, also on the egg's own page) and what it gets from each extension.
- **Look up a server.** Each extension, open or not, and the reason in words.
- **A way back.** Undo the last change; export everything to a file and read it on another panel (eggs are matched by their id or name).

Without a single plan, every extension is open where it fits the game, with its usual limits. An extension that does not say which games it fits is open
everywhere until you close it.

## Every feature in pictures

### Make the plans of an extension

Open an extension and give a plan a name, its eggs and how much they get. Each plan is automatic, open or closed.

![Two plans of Web Domains: a small one with one domain and a large one with ten](art/plan.webp)

### Choose eggs by search and by game

Search for eggs or games, and take all eggs of a game with one tick. An egg that another plan already has says so.

![The list of eggs, searched for Source games](art/choose.webp)

### Make an exception for one server

A server named here follows only what you set for it, not the plan of its egg.

![An exception for the server Racing: five web domains](art/exception.webp)

### Take a change back

After saving, the last change can be undone with one press.

![A bar that says the last change is saved, with a button to undo it](art/undo.webp)

### One plan for several extensions

Choose the eggs once, tick the extensions and save. Extensions that are not made for these games say so.

![A new plan named Shooters for four eggs and three extensions](art/many.webp)

### Let Plans suggest

One plan for each game found on your panel. You see what would be saved before anything is.

![The suggestion, with the extensions and the games each one is made for](art/suggest.webp)

### See what an egg gets

Every egg with its recognised game, which you can correct, and what it gets from each extension.

![The egg Sponge: recognised as Minecraft, and each extension open or closed for it](art/eggs.webp)

### Look up a server

For one server, each extension says whether it is open and why, in words.

![The server Rust Island: each extension with its reason](art/look.webp)

### Correct the game on the egg itself

The page of an egg has the same choice, for when an egg is recognised wrongly.

![The field "Game (for Plans)" on the page of an egg](art/egg.webp)

### Move your plans to another panel

Download everything as one file and read it on another panel. Eggs are matched by their id or name.

![The dialog to export and import](art/file.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The list of extensions in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The page on a phone">

## Closed means closed

A closed extension loses its menu entry, and every one of its pages' requests on that server is answered with 403, for everybody, administrators
included. Extensions made to work with Plans hide the entry; an extension of another maker keeps its entry, and opening it is refused.
What already exists (a backup, an address) stays; only new things are refused. Account pages, scheduled jobs and the like are each extension's own
to check: those made for Plans do.

## Install

    byp install https://github.com/byteprinthq/plans

You need Pterodactyl v2 and [byp](https://github.com/byteprinthq/byteprint). Without byp: take the `.byp` file from the newest release, rename it to
`.pteroext` and upload it under Admin, Extensions. No other extension needs Plans.

Seven languages: English, Arabic, German, French, Spanish, Russian, Chinese. The panel takes the word in its menu from the package, so that one stays
English unless the extension [Languages](https://github.com/byteprinthq/languages) is installed.

## Rights

The page is for administrators of the panel. People with servers never see it; their browser only learns the ids of the extensions that are closed
on a server they may see. A change to a server's exception is written into that server's activity log.

Servers made out of another one with [Splitter](https://github.com/byteprinthq/splitter) follow the exceptions of the server they came from,
until they get their own. Each of them counts for itself.

## What leaves your panel

Nothing.

## Limits

- Games are recognised from what an egg starts, its image and its name. An egg nobody knows is "Not recognised": only extensions made for every game
  are open there, until you say what it is.
- Plans only takes away. A person without the right for a page does not get it because a plan is open.
- Two administrators: saving over a change somebody else made is refused, and what you typed stays.

## Remove it

    byp remove plans

Every extension then works as before. Remove it while it is switched on: a switched off extension is not told that it is being removed, and its table
`plansx_books` would stay.

## For extension makers

[CONTRACT.md](CONTRACT.md): a `plans.json`, two shared files and a few lines.

## Made by Zrzur

This is part of [Byteprint](https://github.com/byteprinthq), a volunteer project by [Zrzur](https://zrzur.com), the open-source group chat for friends and communities.
Questions and wishes: the issues here, or the [Zrzur server](https://zrzur.cc/zrzur).

## Licence

[PolyForm Perimeter 1.0.0](LICENSE). Copyright (c) 2026 [Zrzur](https://zrzur.com). In plain words (the licence itself is what counts):

- You may use it for free, also on a panel you earn money with.
- You may read the code, change it for yourself, and send changes back.
- You may not sell it, sell a changed version, or offer something in its place, not even for free.
- The notice with our name stays in every copy.
- Parts that came from others keep their own licence. They are named in the file.

The source is open to read; it is not "open source" in the sense of the Open Source Initiative, because of the third point.
