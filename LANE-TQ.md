> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane TQ: thematiq fixes for the KvK demo (thematiq, base development)
Ruben (30 Nov 17:00 UTC) on the local KvK demo (thematiq development incl. #2384/#2396/#2398):
1. URGENT, generic: thematiq + Mail cannot run together. Enabling Mail fatals:
   `Cannot redeclare function Amp\delay() (previously declared in custom_apps/thematiq/vendor/amphp/amp/src/functions.php:64)
   in custom_apps/mail/vendor/amphp/amp/lib/functions.php`. thematiq ships unscoped third-party code (amphp/amp v3 and maybe
   more) in its vendor/. Scope or remove it the fleet's way (look how other Conduction apps prefix vendored deps, e.g.
   php-scoper / Mozart / a `lib/Vendor` namespace, or drop the dependency if only a dev tool needs it: check `composer why
   amphp/amp`, it may be a require-dev leaking into the release). Prove it: a test or CI step that fails when an unscoped
   global function or class from vendor/ could clash (at least: amphp), and a note how to check with Mail enabled.
2. Workplace top bar shows only text ("KVK" org line + app name); the header logo element (#header .logo) is 0x0. Ruben wants
   the organisation's full logo (wordmark, not the square emblem) top left in the bar, and the org line to read the
   organisation's real name. Add a generic layout option (e.g. `workplace_bar_logo`: none | wordmark | emblem) that shows
   Nextcloud theming's `logoheader` in the bar at a sensible height, with the org name beside it optional; the kvk set's
   layout block turns it on (wordmark). Match board kvk/Header (design-system main, screens-src/kvk/Header.dc.html): wordmark
   left, divider, then the app name; org line = theming name ("Kamer van Koophandel").
3. Login page: the logo above the title is the theming `logo` (Ruben wants the wordmark there, not the square). Make sure the
   login shows `logo` at wordmark proportions (not cropped into a square box), and the login card radius follows the set
   (kvk: 8px like the boards, currently 16px).
Rules: BUILD-BRIEF.md. Small PRs (1 = scoping, 2 = bar logo, 3 = login logo/radius), each with tests, merge on local green
(you are authorised). Log in log/TQ.md; DONE when all three are merged.

## From the launchpad/thematiq coordinator (30 Nov 17:05 UTC)
Thematiq's final done check is coming up tonight: item 1 (amp scoping) first, merge development in, keep that PR small and
merge it soon. When merged, add ONE line to COORDINATOR-QUEUE.md on the `sig-pipeline/state` branch of ConductionNL/openregister
(`git clone -q --depth 1 -b sig-pipeline/state ...`, append, `git pull --rebase`, push): "FOR apps-extra-aa: thematiq #<n>
(amphp scoped, Mail can run next to thematiq) merged <sha>; #<n2> bar logo, #<n3> login logo/radius" (fill in what exists).

## Extension (Ruben, 1 Dec 06:40 UTC): pixel-perfect header, app menu, sidebar and login for KvK
After items 1-3 (keep item 1 first). Read BUILD-BRIEF "Pixel-perfect rule" and compare-report.json (Header, AppMenu, Sidebar,
SignIn entries). Make, as kvk-set options/tokens (other sets unchanged), these match their boards (design-system main,
screens-src/kvk/Header, AppMenu, Sidebar, SignIn, all with ds=kvk):
4. Header: 75px, wordmark 88x24 at x=24 + divider + org line + app name; pinned apps as TEXT tabs (Intranet, Dossiq, Pipelinq,
   Agenda, Mail) with the active tab #e6f2f5 + petrol text + underline; a labelled magenta create button; square white search
   field; bell, contacts, avatar with name and role as drawn.
5. App menu modal ("nav modal"): bordered app cards with a purpose line, sections as drawn incl. an external-links section
   (KVK-SYSTEMEN, fed from thematiq's admin `externalApps`), create row and "Menu-instellingen" as on the board.
6. Sidebar (Dossiq/Pipelinq app navigation, via thematiq tokens): primary create button magenta #aa418c (now #154273 from the
   NL DS layer), active item #e6f2f5 with petrol text and a straight left accent, orange count badges, section labels in caps.
7. Global for the kvk set: headings Ciutadella-or-fallback in #00526e, buttons radius 4px, content area flat (no 16px rounded
   frame) when the set says so.
8. Login (kvk/SignIn): two columns (form left; right panel with figures and the "Werkplek" block as drawn), the band at the page
   top, heading "Inloggen op de werkplek" + intro line from set config, outlined magenta login button, fields 44px radius 4.
   The "Inloggen met je KVK-account" button appears when an OIDC provider is configured (lane KX configures Keycloak).
Measure with PX's compdiff job (draft kvk-demo PR pinning your thematiq branch). Done = no high flags on those four kvk boards,
and Zuiddrecht's baseline not exceeded. Small PRs per item, merge on green.

## PRIORITY right after item 1 (Ruben, 1 Dec 06:45 UTC): corners
"One of the things that stands out on all the pages is rounded corners versus straight corners." Measure every corner radius on
the kvk boards per component kind (buttons/inputs/selects, chips/badges, cards, widget sections, detail-page header cards, the
app content area, the app navigation, menus/popovers/modals, avatars) with compdiff or computed styles on the built boards
(ds=kvk), and make the kvk set produce exactly those in Nextcloud and the Conduction apps: today buttons are 8px (board 4px),
the whole content area sits in a 16px rounded frame (board: flat, square), widget sections and detail headers are rounded
(board: square with a 4px orange top line), cards are 16px (board: 8px with 1px #d9d9d9). Do it through thematiq's radius
tokens and Nextcloud's --border-radius-* / --border-radius-container* / --border-radius-element variables for the kvk set only
(the design-system already has a generic `shape` option for square sets: thematiq can offer the same idea per set). Zuiddrecht
and the other sets keep their radii exactly (PX baseline). This is the first pixel item: small PR, merge soon.

## SPLIT (1 Dec 06:50 UTC): TQ keeps corners (all radii, incl. buttons 4px and the flat content area from item 7) and items 4
(header) and 5 (app menu). Lane TQB takes items 6 (sidebar), 7 MINUS radii (headings font/colour) and 8 (login). TQB rebases on
your corner PR; land corners first.

## Correction from Ruben on the header (1 Dec 06:50 UTC), applies to item 4 AND the board
The vertical divider in the header must sit to the RIGHT of the org/app label, not between the wordmark and the label. Order:
KVK wordmark, then the org line + app name ("Kamer van Koophandel" over "Dossiq"), then the divider, then the app-grid button
and the pinned tabs. Change the board first (design-system main, screens-src/kvk/Header.dc.html and every kvk board that imports
it; rebuild with scripts/screens/build.py, PR to main, merge), then implement the same in thematiq's workplace bar. The org line
reads the theming name "Kamer van Koophandel" (the board currently says "KVK": update the board too).
