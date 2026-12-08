# newman-flows (cov-newman-2, 7 Dec 2026)

Generators for the seeded success-path collections (`<app>-api-flows`): each creates its own objects,
reads them back after every write, asserts refusals on the real objects, and cleans up so it reruns.

- `flowlib.py`: `req()`, `t()`, `status()` helpers (Postman v2.1 items, app-password basic auth, `who=None` = anonymous).
- `gen_flows.py <repo>`: opencatalogi (catalogue, listing, harvest feed, feed consumer, publication state, themes/glossary, retention).
- `gen_h.py <repo>`: humaniq (Employee linked to newman-reach-user; clock, timer, leave cost, announcement confirm).
- `gen_tq.py <repo>`: thematiq (own tokens, scheduled switches, login grid).
- `gen_pq.py <repo>`: portaliq (article lifecycle, news item + newsletter, event; cleanup through the OpenRegister objects API) - cov-newman-1.
- `gen_lq.py <repo>`: larpinq (staff invite redeemed/used-up/removed, revoked). Inspect/redeem are #[UserRateLimit]ed: locally empty oc_ratelimit_entries between repeated runs - cov-newman-1.
- `gen_kq.py <repo>`: keepiq (folders, secret types, expiry policies, SIEM sink, applications + lease policy, dashboard settings, preferences; registrations wait out the per-IP AnonRateLimit 429) - cov-newman-2 run 8.
- `gen_vq.py <repo>`: versioniq (webhook target, snapshot, pin/skip/policy/channel/follow on versioniq itself). Writes are #[PasswordConfirmationRequired]: they authenticate with the account password (app passwords are refused), reads with the app password - cov-newman-2 run 8.
- `gen_bq.py <repo> [dir of flowlib.py]`: buildiq (own three-version app: branch/diff/merge preview/release/history, insights + health samples, record tests pass->fail->release held, automation lifecycle, manual run on a record seeded via OpenRegister, publish/unpublish/delete; part 2: decision-table rule set + per-user override on a hybrid app; part 3: page layouts). Run the stack with the CI router (quality.yml `ci-router.php`): plain `php -S` 404s pretty /apps URLs - cov-newman-2 run 9.
- `gen_lp.py <repo> <dir of flowlib.py>`: launchpad (embed token + tenant theme render/revoke/re-issue, kiosk playlist, per-user settings, scheduled export preview/run/Files delivery, app catalogue + requests approve/decline; run 9: public links + password/unlock, screen link, favourite + personal layer through a share, announcement lifecycle, dashboard versions save/restore, fork with the personal-dashboards setting put back; tokens cleaned up via the OpenRegister objects API). Public-link `expiresAt` must be ISO without milliseconds - cov-newman-1 runs 8-9.
- `gen_dq.py <repo> [dir of flowlib.py]`: dossiq (case type + two cases seeded through the OpenRegister objects API; goals add/list/close, access purpose, relations both sides). Paths use /index.php/apps like dossiq's other collections and budget.json. Cases are archival (hand delete 403 SCHEMA_ARCHIVAL_IMMUTABLE), so only the goal is cleaned up - cov-newman-4 run 1. Run 2: part 2, findings (verdicts, approval by the handler, letter refusals without Filinq) and case sessions (plan, floor/invitee refusals, attendance, minutes, waiver); finding and hearingSession rows are deletable. Part 3: checklist runs (template seeded via inspectionChecklistTemplate, deletable). Advice requests skipped: POST answers 500 without decidiq. Part 4: relation roles (links) on a case type with relations[]. Part 5: intake judgements (admissibilityJudgement on the case type; refuse success needs a destination department + role, inadmissible close needs inadmissibleResultType). Payment schedule skipped: its beschikking schema is not in the dossiq register.

Setup/teardown items are copied from the app's `<app>-api-read` collection. Probe each flow with curl/python on a
live NC34+PG16 first; budget exceptions: max of >=3 runs x1.6, in 100 ms-target units (`budgetMs = ceil(max*1.6/3/10)*10`),
path globs with `*` for ids. Mutation-check one write per collection in the deployed copy.
