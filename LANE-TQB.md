> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane TQB: thematiq sidebar, headings and login for KvK (thematiq development)
Split from lane TQ (read LANE-TQ.md fully for context, items 6, 7 and 8 and the corner section). TQ owns all corner radii
(do not change radius tokens; merge development in after TQ's corner PR lands). You own:
- item 6: sidebar (create button magenta, active item #e6f2f5 with petrol text and a straight left accent, orange count badges,
  section labels in caps), kvk set only;
- item 7 without radii: headings in Ciutadella (licensed: font stack with a fallback, as thematiq handles licensed faces) in #00526e;
- item 8: the two-column login page per kvk/SignIn.
Pixel rule and measuring: BUILD-BRIEF "Pixel-perfect rule". Small PRs, merge on green. Log in log/TQB.md; DONE when all merged.

## Item 9: the login page as a widget grid (Ruben, 1 Dec 2026 08:40, reopens this lane)
Decision: THEMATIQ owns the login page. Not launchpad: launchpad widgets read the logged-in user's data through
authenticated endpoints; on /login nobody is logged in, and the page must work on instances without launchpad.
Build on #2428 (generic login.aside), spec first (openspec change in thematiq, e.g. `login-widget-grid`), small PRs:
- 9a Layout: the login page is a grid (the same grid component launchpad uses, from @conduction/nextcloud-vue; do NOT
  depend on the launchpad app at runtime). The login form is one fixed, always-present cell; the rest are widgets.
  login.aside becomes one widget type (or migrates into the grid); keep existing config working.
- 9b Widgets, PUBLIC-SAFE ONLY (no user, case or register data; nothing that needs a session): text/news (markdown,
  optional expiry), notice/outage banner, links list, image/illustration, figures (the #2428 figures), opening hours /
  contact. Content comes from thematiq config, served on the public login page; no new public endpoints that read data.
  Escape/sanitise everything an admin enters (markdown -> safe HTML), CSP-safe (no inline scripts).
- 9c Admin editor: in thematiq admin settings, per theme set: place, size and configure the widgets on the grid (reuse
  the nextcloud-vue grid editing the way launchpad does). Admin only (AuthorizedAdminSetting), permission check server side.
- 9d Defaults per set: each set may ship a default login layout as config (kvk: the kvk/SignIn board; zuiddrecht and
  baarn: their own, or the current look unchanged). Zuiddrecht's compdiff baseline must not get worse.
- nextcloud-vue changes go to main, get released to npm, then the thematiq lock is bumped (do not wait for a thematiq
  release: kvk-demo builds thematiq from a commit via THEMATIQ_REF; set it in kvk-demo's Dockerfile to the merged commit).
Measure the KvK login with compdiff against kvk/SignIn. DONE when 9a-9d are merged and kvk-demo builds them.

## Item 10: login, header, app menu and sidebar to the board, pixel-perfect (Ruben, 1 Dec 2026 10:30, reopens this lane)
Read https://claude.ai/artifact/JQLoFyJSNWuu5bMasfgDKf and the compdiff reports (kvk-demo Image runs, artifact
compdiff-kvk). Everything is thematiq CSS/config for the kvk set (generic options where needed), Zuiddrecht unchanged:
- SignIn: KVK wordmark above the heading (login grid logo cell or option); "Inloggen met je KVK-account" magenta filled,
  "Inloggen" magenta outline; figure cards and Werkplek block left-aligned, square (radius 0), padding as the board; KVK
  watermark bottom right on the aside; "Inloggen met een apparaat" in the footer with "Storing en onderhoud" link;
  "Onthoud mij" unticked by default if the board says so (core default: check the option).
- Header: square search field (not the grey pill) with the create button beside it, never overlapping; role line under
  the user name; app label sizes per the board. (Logo, "Kamer van Koophandel" and pinned apps are seed config: lane KH.)
- App menu: tile one-line descriptions (config per app), the "KVK-systemen" external section layout, footer
  "Appmenu instellen" + "11 apps, 4 systemen" count, hide "Nieuw maken" block and App Store tile when configured off.
- Sidebar: compare against kvk/Sidebar visually and fix what differs.
Exit: compdiff 0 high on kvk-SignIn, kvk-Header, kvk-AppMenu, kvk-Sidebar (see BUILD-BRIEF "Pixel-perfect exit").
- Page watermark on ALL pages (Ruben, 1 Dec 10:35, with a screenshot of the login aside): the subtle KVK watermark
  (large "KVK" letters in a very light grey-blue, bottom right, cropped by the edge, over the faint light-blue to white
  gradient) appears on every page, not only the login. Build it generically: a thematiq per-set option for a page
  watermark (image or text, position, opacity) behind the content, never over widgets, cards keep their own white
  background, no effect on readability or contrast (check WCAG), off for zuiddrecht. KVK configures it with its
  wordmark. Print and dark mode: hide or adapt. Same element as the login aside watermark, so both stay in sync.
