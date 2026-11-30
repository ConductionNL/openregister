# Tasks: example-set-changes-see-earlier-fragments

## 1. Check
- [x] 1.1 The check pass hands its `planned` objects to the changes of each fragment (`ExampleSetInstaller::checkFragment()`)
- [x] 1.2 `ExampleSetPlannedTargets::matching()`: stand-ins in the change's register and schema that its `where` describes, without the stand-in markers; `ExampleSetChanges::located()` uses it only when the instance has no match and the change is not by `object` key
  - Test: ExampleSetPlannedTargetsTest, ExampleSetChangesBehaviourTest (match, instance wins, no match, two matches, object key), ExampleSetInstallerTest::testAChangeOnAnObjectAnEarlierFragmentCreatesPassesTheCheckAndIsMade (red on main) and ...NoFragmentDeclaresStillRefusesTheCheck

## 2. Live
- [ ] 2.1 `occ openregister:example-set:install zuiddrecht` on a fresh instance with portaliq, dossiq, pipelinq and opencatalogi development (live-portaliq lane)
