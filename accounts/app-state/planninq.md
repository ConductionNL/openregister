# app-planninq state (rn-3, 2026-12-19T12:56:44Z)

## Goal 1 main green
Main (ef134196) reds are not planninq code: PHPUnit stable32/33 abort because openregister fails to enable (OutboundHttpClient::sendRequest has #[\Override] with no parent method on those NC versions; an openregister fix); Newman fails only latency budgets (100 ms) on CI, a perf matter. Open red PR #1679 fails PHPUnit stable35 (not examined).

## Goal 2 coverage
PR https://github.com/ConductionNL/planninq/pull/1680 (feature/cov-unit-planninq-1219 -> feature/test-coverage): 4 untested classes + 4 register-schemas scenarios (task/column/label/dependency). Unreferenced classes left: 0 of the 4 found.
Skipped on purpose: register-schemas Project/TimeEntry/'required schemas' scenarios (spec stale vs register: project status has 6 values, no top-level timeEntry schema; fix the spec text first).
Next: register-schemas scenarios 'Task creation without title is rejected' etc. (newman), school-timetable (14), portal-contribution (21), platform-baseline (11), procest-integration (10).
Setup note: composer-local route in ~/pq works; vendor/bin/phpunit -c phpunit-unit.xml.

## Goals 3, 4
Not started.
