# Coverage pool lane (13 Dec 2026)

Your args give LANE, AXIS (playwright, phpunit or newman) and APPS. Do steps 1, 2, 4, 6 and 7 of ~/st/APP-LANE-START.md with your LANE (attach each app repo with add_repo, access push), read ~/st/APP-LANE.md, ~/st/HELPER-LANE.md and ~/st/LANES.md, then follow ~/st/COVERAGE-LANE.md exactly with your AXIS, only on your APPS. Every fleet app develops on main (nextcloud-vue on development).

- Order: the specs with the most uncovered scenarios first, from the newest ~/st/cov/measure-*.json (playwright: key playwright._uncov_specs). Lease per spec (`leases/cov-<axis>-<app>-<spec>.lease`), because other lanes work the same app (`-2`, `-3`).
- phpunit: start with the lib files no test references; newman: every route is already reached, so add depth per route (an error path, an auth check, a body-shape assertion).
- A test counts only if it can fail: break the code under test locally, see it red, restore. Never add an `@e2e exclude` to raise the number; an exclude needs a concrete reason (COVERAGE-LANE.md).
- Ruben authorised this lane (7 Dec 2026) to merge its own locally verified test PRs into the app's main, every commit and merge with [skip ci].
- Finished: when your APPS have no uncovered scenario (or file, or route without depth) left for your AXIS, say so; the worker then marks the lane done.
