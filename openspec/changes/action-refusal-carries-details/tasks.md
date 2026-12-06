# Tasks: action-refusal-carries-details

## 1. Build

- [x] 1.1 Add `FlowStepRefusedException` (message + JSON-safe `details`). Verify: PHPUnit `FlowStepRefusedExceptionTest`.
- [x] 1.2 `FlowHop::failedEntry()` keeps the refusal's `details` (found on the error or its previous chain). Verify: PHPUnit `FlowWalkHopEntriesTest::testFailedEntryKeepsARefusalsDetails`.
- [x] 1.3 `ObjectActionFlowStart::endedBody()` answers `details` from the run's last failed log entry that carries them. Verify: PHPUnit `ObjectActionFlowStartTest::testTheEndedBodyCarriesTheRefusalsDetails`.

## 2. Close out

- [ ] 2.1 Live: a learniq course `publish` action refused by the sharing gate answers 422 with `details.blockers` (after learniq throws the exception).
- [ ] 2.2 Archive this change with its spec synced into `openspec/specs/object-actions`.
