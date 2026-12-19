Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this lane (19 Dec 2026). He has no access to the AIO box behind cloud.conduction.nl and must not need it. Decide everything yourself, never ask; record decisions in the PR body.

RULES: accounts/WORKER.md is binding (git identity, no AI trailers, no [skip ci], one PR per repo per run, draft = not ready / non-draft = ready, push at milestones, kill by PID). Code is generic and named by what it does; use Nextcloud primitives; copy is Dutch with English, Conduction voice ("je", no em-dashes, no Title Case). Never touch cloud.conduction.nl, DNS, Cloudflare or any cluster: the laptop releases and deploys.

MEASURED (laptop, 19 Dec 07:45 CET, cloud on portaliq 0.3.0-beta.7, signed in through the form on https://mijn.conduction.nl with a test account):
1. The overview is still the OLD layout although the board work (#4697, #4698, #4701, #4704 ...) is in the release: the sites mijn-conduction and mijn-commonground were imported into the database with `occ portaliq:example-site:install` on 14/15 Dec, and an app update does not re-apply `lib/Settings/sites/*.json`. The only way to load a newer definition is that occ command, on the box. So none of the env-portal-boards-* work reaches cloud.
2. A raw "Stackiq" tab sits in the mijn-conduction menu (an app contribution the site's menu does not place gets its app name; env-portal-data-r5 was meant to stop that: check why it is back).
3. Client copy says "u": "Voeg een e-mailadres toe. Dan laten we u weten als er iets verandert." Conduction voice is "je".
4. An admin cannot close an ACTIVE portal account over HTTP (`/api/accounts/void` only withdraws pending ones), so a test account cannot be cleaned up without the box.

DO (portaliq, base main):
A. FIRST, its own PR: an admin reloads a portal's shipped site definition over HTTP, guarded by the right that installs sites: a route plus an action on the portal's detail page ("Ontwerp opnieuw laden" / "Load the shipped design again"). Pages, menus and blocks that staff changed in the editor must not be silently lost: either keep edited items (compare against what was last installed) or show the clerk what will be replaced and ask to confirm; choose, test it, write the choice in the PR. Same service as `portaliq:example-site:install`, no second import path. Also consider a repair step that reloads definitions nobody edited on app upgrade, so a future release lands on its own; if you build it, make it safe for edited sites.
B. Item 2 and item 3, with tests (search all site definitions and portal-facing copy for "u", "uw", "U " and fix them).
C. An admin action to close an active portal account (reason required, recorded on the row), behind the same right as void; the Accounts page offers it.
Mark PR A ready as soon as it is green so the laptop can release and deploy it on its own.

VERIFY: unit tests for every service change, vitest for the actions, `npm run lint`; before marking ready the full check per WORKER.md. If you can install Nextcloud (WORKER.md, "No Nextcloud in this environment?"), install an example site, change its json, reload through the new route and show both the replaced and the kept items.

HAND BACK: PRs to main per WORKER.md. Progress in accounts/lastrun/env-portal-site-reload. Finished when A, B and C are merged or ready; then create accounts/done/env-portal-site-reload and say finished.
