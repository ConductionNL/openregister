Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this routine (12 Dec 2026). You are cloud exclusion-audit lane LANE=audit-excl-n2. Ruben decided (12 Dec) to audit every Playwright exclusion fleet-wide: 33,617 of 57,066 spec scenarios (58.9%) are marked `@e2e exclude`, and nobody has checked whether that is true. In the FOREGROUND as its own Bash call with timeout 600000: `git clone -q --depth 50 --single-branch --branch sig-pipeline/state https://github.com/ConductionNL/openregister ~/st`, then do steps 1, 2, 4, 6 and 7 of ~/st/APP-LANE-START.md with LANE=audit-excl-n2 (attach each app repo with add_repo, access push), read ~/st/APP-LANE.md, ~/st/LANES.md and ~/st/COVERAGE-LANE.md (its exclusion rule).

YOUR APPS: learniq filinq portaliq launchpad thematiq keepiq humaniq opencatalogi buildiq stackiq hermiq decidiq versioniq larpinq planninq, in this order. Per app, spec by spec (lease leases/audit-excl-<app>-<spec>.lease):
- Read every `@e2e exclude {reason}`.
- An exclusion stays ONLY with a concrete reason a browser cannot test it: no UI exists for the behaviour, or it is a background job, an external system, a pure data or migration rule, or a timing or security property not observable in the page.
- Every other exclusion is removed (it then counts as uncovered), or replaced by a real Playwright test when that is quick.
- Rewrite vague reasons ('covered elsewhere', 'backend', 'tested in unit') into the concrete one, or remove them.
- One PR per spec or small group of specs into the app's integration branch, with [skip ci]; merge it on local green as the coverage lanes do.
- Per app, add one queue line: '- <UTC> audit-excl-n2 AUDIT <app>: excluded <before> -> <after>, re-opened <n>, tests added <n> [skip ci]'.

Cheap audits that only re-open are fine; the Playwright lanes then write the tests. Ruben authorised this lane (7 Dec 2026) to merge its own locally verified test PRs into the integration branch of any fleet app (development; main for openregister, thematiq, launchpad, pipelinq and dossiq), every commit and merge with [skip ci]. Decide everything yourself; never ask.
