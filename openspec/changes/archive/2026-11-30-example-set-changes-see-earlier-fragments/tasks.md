# Tasks: example-set-changes-see-earlier-fragments

## 1. Check
- [x] 1.1 The check pass hands its `planned` objects to the changes of each fragment (`ExampleSetInstaller::checkFragment()`)
- [x] 1.2 `ExampleSetPlannedTargets::matching()`: stand-ins in the change's register and schema that its `where` describes, without the stand-in markers; `ExampleSetChanges::located()` uses it only when the instance has no match and the change is not by `object` key
  - Test: ExampleSetPlannedTargetsTest, ExampleSetChangesBehaviourTest (match, instance wins, no match, two matches, object key), ExampleSetInstallerTest::testAChangeOnAnObjectAnEarlierFragmentCreatesPassesTheCheckAndIsMade (red on main) and ...NoFragmentDeclaresStillRefusesTheCheck

## 2. Live
- [x] 2.1 `occ openregister:example-set:install zuiddrecht` on a fresh instance with portaliq, dossiq, pipelinq and opencatalogi development (live-portaliq lane)
  - Verified 30 Nov 2026 on NC 34 + PostgreSQL 16, with OR main and portaliq, dossiq, pipelinq, opencatalogi, integriq and shillinq development.
  - The instance was not brand new: `occ openregister:example-set:remove zuiddrecht` was run first, so pipelinq's `campaignEvent` EVT-2026-0012 did not exist (0 rows). portaliq's site came from `occ portaliq:example-site:install zuiddrecht`, which the set's portal changes need first.
  - The check no longer refuses the set over `evenement-warmtenet-oost-formulier`. The install reports `Change portaliq/evenement-warmtenet-oost-formulier: created`, and the event exists afterwards.
  - The install still ends 'not complete' for reasons outside this change, all reported to their lanes:
    - 9 dossiq `caseObject` rows fail with PostgreSQL 25P02 (aborted transaction) on the reinstall.
    - integriq `contract-log-1` is append-only, so the reinstall cannot refresh it.
    - Collectives is not installed.
