# Shared causes of the red main baseline (14 Dec 2026)

Every fleet app's full code-quality run on main (dispatched 14 Dec ~11:25Z) is red. These four causes are shared across apps and each has its own lane (priority 4). main-green-<app> lanes: skip failures that match one of these and fix only what is specific to your app.

| Cause | Jobs | Lane | Status |
|---|---|---|---|
| composer install fails 3 times in CI | Security (composer), and every job that needs vendor/ (PHP Quality, PHPUnit) | ci-common-composer | open |
| hydra-gates package does not check out at the pinned ref ("hydra-gates-ref ... does not contain") | Hydra Gates | ci-common-hydra-gates | open |
| Newman: a required additional app fails to enable (environment failure) | Integration Tests (Newman), and E2E where it needs the same apps | ci-common-additional-apps | open |
| frontend-checks input names npm scripts that package.json lacks | Frontend Check (<script>) | ci-common-frontend-checks | open |

Each lane: append its root cause, fix (PR) and the re-run result under its own heading below, then set Status to fixed.
