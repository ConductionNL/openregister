# workspace-demo: four setup types, each with a default house style

Ruben, 2 December 2026. ConductionNL/workspace-demo becomes four setups. Each
has a default thematiq house style; `./demo up <type> --style <set>` overrides it.

| Type (`./demo up …`) | Organisation | Default style | Comes from |
|---|---|---|---|
| `municipality` | Gemeente Zuiddrecht | `zuiddrecht` | today's `zuiddrecht` demo |
| `ministry` | Ministerie van Voorbeeldzaken | `rijkshuisstijl` (restricted; the demo confirms it in its seed) | today's `frankendesk` demo (La Frankendesk); `--style frankendesk` / `lasuite` keep the La Suite look |
| `education` | Zuiddrecht College | `vaartveld` (named Zuiddrecht College) | new |
| `public-body` | KVK, a zelfstandig bestuursorgaan (ZBO) | `kvk` | today's `kvk` demo |

Old names (`zuiddrecht`, `frankendesk`, `kvk`) stay as aliases. Type names: municipality, ministry, education, public-body (Ruben, 2 Dec evening). The workspace-demo
session (apps-extra-cb (workspace-demo session)) does the repo restructure, images, seeds' style
wiring, README (a third screenshot column: the client-facing PortalIQ portal of
each setup) and the KVK movie.

## Work for cloud lanes (app data, generic code)

1. **Ministry data.** Rewrite La Frankendesk's demo data as the Ministerie van
   Voorbeeldzaken, a fictitious Dutch ministry: people, groups, cases (dossiq),
   contacts (pipelinq), launchpad boards (`frankendesk-boards` → a ministry
   seed, nl primary + en), mail. Dutch central-government work: e.g. Woo
   requests, Kamervragen, subsidy decisions, policy notes. Fictitious names
   only. Keep the La Suite parts (Euro-Office, chat, wiki, projects, docs) as
   options. The `frankendesk` token set stays as an optional style.
2. **School data: Zuiddrecht College.** Example sets in learniq (staff,
   students, classes, courses, timetable, assignments), PortalIQ (a
   student/parent portal) and launchpad (start pages for teacher, mentor,
   student, administrator), nl primary + en, with mail and calendar. Set
   `vaartveld` is the house style (name: Zuiddrecht College, Ruben 2 Nov).
3. **PortalIQ in every setup**, client-facing: Zuiddrecht's citizen portal
   (portaliq zuiddrecht set exists), the ministry's citizen portal (boards
   rijkshuisstijl/Pt*, design-system #1320), the school portal (2), and KVK's
   business portal (KVK movie lane KMC). Each must be reachable from the demo
   so the README can show a live screenshot of it.

## Rules

Same as KVK-MOVIE.md: procedures are configuration, code generic; pages are
manifest config over nc-vue widgets; the /screens boards are the UI canon;
fictitious data; small PRs on `development` with `[skip ci]`, merge on local
green, no CI; `Assisted-by:` trailer, no Co-Authored-By.

## Hand-back

`HANDBACK <part> <repo>@<sha> <what the seed calls>` in the lane log, so
apps-extra-cb (workspace-demo session) can pin it in `demos/<type>/apps.env`.
