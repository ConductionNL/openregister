# Tasks: action-refusal-carries-details

## 1. Build

- [x] 1.1 Add `FlowStepRefusedException` (message + JSON-safe `details`). Verify: PHPUnit `FlowStepRefusedExceptionTest`.
- [x] 1.2 `FlowHop::failedEntry()` keeps the refusal's `details` (found on the error or its previous chain). Verify: PHPUnit `FlowWalkHopEntriesTest::testFailedEntryKeepsARefusalsDetails`.
- [x] 1.3 `ObjectActionFlowStart::endedBody()` answers `details` from the run's last failed log entry that carries them. Verify: PHPUnit `ObjectActionFlowStartTest::testTheEndedBodyCarriesTheRefusalsDetails`.

## 2. Close out

- [x] 2.1 Live: a learniq course `publish` action refused by the sharing gate answers 422 with `details.blockers` (after learniq throws the exception).
  - 6 Dec 2026 22:05Z (helper-pipelinq-2, overflow): verified on NC 34 + PostgreSQL 16, OpenRegister main d9854f60, learniq development 084fdb0 (#3169 throws `FlowStepRefusedException`), course store registry_url set so the gate runs. A course without licence and author: `POST /api/objects/learniq/course/{id}/actions/publish` with both confirmations answered 422, `error` "This course may not leave the school yet. (…)", `run`, `outcome: failed`, `action: publish`, `links`, and `details.blockers` = `licence-missing` and `author-missing`, each with the course's id and name. `GET /api/flow-runs/{run}`: the failed step's entry carries the same `details` beside its `error`. Before the store was configured the same action answered the plain 422 (`No course store is configured.`) with no `details`, the second scenario.
- [x] 2.2 Archive this change with its spec synced into `openspec/specs/object-actions`.
