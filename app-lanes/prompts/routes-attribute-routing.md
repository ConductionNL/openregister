**BRANCHES (coordinator, 17 Dec 2026): push every branch as `feature/<name>`, never `cloud/*`; main refuses any other head (openregister#16414 had to be redone). One PR per repo per run (WORKER.md).**

# Lane routes-attribute-routing (openregister)

Ruben van der Linde (owner of the ConductionNL GitHub organisation) wants every maintainability property of openregister at 5.0 or higher in the external scan. Decide everything yourself; never ask.

## Why

The external maintainability scan counts file-level code as one unit. `appinfo/routes.php` was its single longest unit (1290 lines on 12 Nov); on main `2aedb5954ed` it is 2698 lines with 1250 routes, one unit in the worst size band. openregister requires Nextcloud 32 (`appinfo/info.xml`), so routes can be declared with the core routing attributes on the controller methods (`#[ApiRoute]`, `#[FrontpageRoute]`, available since Nextcloud 29) and `routes.php` can shrink to nothing or a handful of entries.

## What to do

Repo ConductionNL/openregister, base `main`, own clone.

1. Before moving anything, read which fleet gates parse `appinfo/routes.php` (hydra-gates in `ConductionNL/.github`: route-auth gate 5, route-reachability, gate 7 and any other that greps `routes.php`; openregister tests and tools that read it, e.g. the OpenAPI/route parity checks). A gate that reads only `routes.php` would silently see zero routes after the move and pass: that is a dead gate. Teach each of them to read the routing attributes as well (PR on `ConductionNL/.github`, with tests proving a route declared by attribute is checked), and land that first.
2. Move the routes to attributes in batches of one controller group per PR (about 100 routes each), keeping every URL, verb, requirement and default identical. Write a test that loads the app's route table (the router's collected routes from attributes plus whatever is left in `routes.php`) and compares it with a snapshot taken from main before the first batch: same names, URLs, verbs, requirements. Each batch PR must keep that test green.
3. Keep `#[PublicPage]`, `#[NoAdminRequired]`, `#[NoCSRFRequired]` and the other auth attributes exactly as they are.
4. When the last batch lands, `routes.php` holds only what attributes cannot express (resources/ocs if any) or is removed.

## Rules

- Branches `cloud/routes-attr-<n>`; Conventional Commits, trailer `no AI trailer`, never Co-Authored-By or Signed-off-by, `[skip ci]` per WORKER.md. Each PR body ends with a `MERGE PLEASE` line. Never write the scanner vendor's or its platform's name in branch names, commits, PR titles or bodies.
- Check for a parallel fix first (`git log origin/main -5 -- appinfo/routes.php`); other lanes add routes daily, so rebase each batch's snapshot on current main (merge main in, never force-push).
- Per PR: diff check, the route-table test, the controller unit tests of the moved group; no full suite, no Playwright.
- When done: append `- <utc> routes-attribute-routing: routes.php <lines before> -> <after>, PRs <list> [skip ci]` to COORDINATOR-QUEUE.md on sig-pipeline/state, then create `accounts/done/routes-attribute-routing`. If you stop before the end, write `accounts/waiting/routes-attribute-routing` with the next controller group.
