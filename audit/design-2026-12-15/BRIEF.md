# Design audit of the Nextcloud apps under Conduction theming (Ruben, 15 Dec 2026)

Ruben's question: "The notes app is weird and needs better design. Let's go through all the default apps (including Agenda, Mail) and see how well they are designed." He chose: Conduction demo locally, house styles Conduction and Zuiddrecht, office core + Files/Office + Talk/Dashboard + our own apps, output = a report and then fix lanes.

## What you judge
Visual design quality as a user sees it, not code. For every screen:
- Does it look intentional and calm: alignment, spacing rhythm, type scale, density, consistent component sizes?
- Colour: is text the text colour (not the link or primary colour)? Are accents used sparingly? Contrast AA (4.5:1 body, 3:1 large and UI parts)?
- Layout: cut-off titles, overlapping elements, items wrapping onto their own line, double or visible heavy scrollbars, wasted width (toolbars stretched over the full screen), empty bands, misaligned columns.
- Theme leaks: elements the house style paints wrongly (a rule meant for one thing hitting everything, e.g. all text in link blue, avatar/hex masks on non-avatars, white paint on widgets, underlines everywhere).
- Consistency with the rest of the instance: the same header, buttons, list rows, empty states, navigation.
- Our own apps (dossiq, pipelinq, portaliq, launchpad, stackiq): compare with their drawn boards at https://identity.conduction.nl/screens (ids `<app>/<Board>`); the board is the canon, except where it fails WCAG.

Reference example of what bad looks like, reported by Ruben in Notes: body text in the editor is blue as if it were a link; an avatar icon drawn over the word "Dashboard" inside the text; the notes list is cramped and titles are cut off next to their category; the "..." menu sits on its own line; a heavy blue scrollbar between list and editor; the editor toolbar stretched over the full width; very large type in the navigation with orange counters.

## How
- Browser: use ONLY the browser connection named in your task (browser-1, browser-2 or browser-3); never another one. Viewport 1440x900 first, then one check at 390x844 (phone) per app.
- Log in as admin. Password: `docker exec <nextcloud container> printenv ADMIN_PASSWORD` (never write it into any file).
- For every app: open its main screen, one detail/editor screen, one create or settings dialog, and the empty state if there is one. Screenshot each to `~/audit-lanes/out/<style>/<app>/<nn>-<what>.png`.
- When something looks wrong, find the CSS rule that causes it (browser_evaluate: getComputedStyle on the element and, for colour or mask issues, which stylesheet the winning rule comes from: thematiq / nldesign tokens, the app itself, or nextcloud-vue). That decides where the fix goes.
- Never change the instance (no settings, no app installs, no data edits beyond opening screens). Never restart Docker or the browser service; never `pkill`.

## Output
Write `~/audit-lanes/out/<style>/<group>.md` with, per app:
- a one-line verdict and a score 1-5 (5 = looks designed, 1 = broken),
- the issues as a table: severity (blocker / major / minor), what is wrong (plain words), screenshot file, the cause (selector + source file or stylesheet when you found it), and where the fix belongs (thematiq theme, the app, nextcloud-vue, or upstream Nextcloud app),
- what already looks good, briefly.
End with the top 5 issues across your group by impact. Keep the prose plain; no em-dashes.

Your final message: the path of your .md file and the top 5 in one short list.
