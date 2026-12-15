# decidiq main-green notes

- 2026-12-15 cb-1: baseline run 49453470897 (dispatch, 03:15Z) red jobs: phpmd, psalm, phpcs, Hydra Gates, check:schema-l10n, Newman, PHPUnit (all legs), Quality Report.
- Already covered by open PRs: schema-l10n #3030 (my own duplicate fix was dropped; #3030 is blocked on merge state), psalm #3033, phpcs line length #3032, PHPUnit doctrine stubs #3042 and flow-send uid #3034, hydra gates #3043-#3047.
- Not covered by any PR: phpmd (hundreds of CouplingBetweenObjects over 14 in controllers/services, plus StaticAccess in CorsJsonController and OnboardingController; needs a ruleset decision or a refactor, not a quick fix) and the Newman job.
- Note: decidiq is outside the default session scope; cb workers must call add_repo (push) before gh works on it.
- 2026-12-15 cb-2: Newman job (run 49453470897) fails only on `[budget]` assertions (16 in one collection: member-import, settings, ocs cloud/user at 100 ms; 45 in another starting with GET api/export/full), no functional failure. That is a performance fix per endpoint (perf lane, ADR-124), not a quick main-green change. Left it; a perf lane or a budget exception with an expiry date is the decision. All other red jobs still waiting on the open PRs listed above (#3030/#3032/#3033/#3034/#3042-#3047); main-green-decidiq has nothing new to push until those merge.

# main-green-decidiq (cb-8, 2026-12-15T19:54:23Z)
- PHPUnit full-server run unblocked by decidiq#3042 (13ccb71). Hidden backlog: 57 errors + 27 failures, grouped in COORDINATOR-QUEUE 2026-12-15T19:54:23Z. Fix them as test corrections in follow-up PRs (do not skip).
