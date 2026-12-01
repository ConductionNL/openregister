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
