# Changelog

## 2.0.3

- Byteprint is called Bloxent now, and its command `byp` is `blx`. Only the name changes: your settings and your data stay as they are
- The line "Bloxent by Zrzur" stands on every page of this extension and has to stay: without it the extensions of Bloxent stop until it is back. The panel goes on, and nothing is deleted or sent
- A fingerprint of its own shows that the extension is ours

## 2.0.2

- Factorio stands on the first tab of the page of a game, like the other tools of a game
- The words of its pages come with them instead of from the panel, so a page no longer waits for the panel a second time

## 2.0.1

- Every page of the panel starts faster: the addresses of Plans are only read when somebody asks for them
- The README says that an administrator still finds Players for a game described there, also while it is closed
- The release page has a picture: the table of games and extensions

## 2.0.0

- One table of games, eggs and extensions as the first page: automatic, open or closed with a press, for one egg, a game, or all eggs of an extension.
- How each extension appears, for all servers, a game, an egg or one server: shown or hidden, name in each language, icon, order, place, who sees it.
- A preview of the menu as a helper, the owner or an administrator sees it.
- "Suggest for all eggs", "same as another egg", and a yellow dot for what is open but not made for the game.
- Changes are collected and saved together, with one step back; two administrators' changes are put together, and only the same thing is asked about.
- Undo, export and import include all of it. Files of 1.0.0 can still be read.
- The appearance saved for an egg or a server goes when that is deleted.
- For themes: `\Plans\Plans::appearance($server, $user)` and the same data with every page of a server (docs/for-extensions.md).
- Plans, limits and exceptions of 1.0.0 stay exactly as they were, and extensions ask as before.
- The page says whether the theme in use draws the appearance, and only the theme in use: an installed one that waits does not count.
- Removing Plans, on its own or beside others, no longer ends in an error in the log of the panel

## 1.0.0

- First version: plans per extension and egg, limits from each extension, exceptions for single servers, suggestions, look up, undo, export and import.
- An egg made a moment ago is recognised at once, and nothing read during somebody's change is remembered for everybody.
