# app-planninq state (cx-1, 2026-12-19)

## Goal 1 main green
Main CI green on aad1429a (19 Dec 13:14Z run: CI, l10n parity both success). The Release workflow fails on main pushes with "branch-model main: an unstable release starts from a published GitHub release, not from push" - the central release workflow's config, not planninq code; left alone. Open PRs into main are only dependabot ones.

## Goal 2 coverage
Merged into feature/test-coverage today: #1680 (rn-3), #1681 and #1682 (cx-1).
Uncovered scenarios on feature/test-coverage: 88 of 708 (was 125 this morning).
Specs done by cx-1: school-timetable (14), platform-baseline (9 of 11), first-time-setup (4), task-mail-intake (4), time-hours-owner (4), i18n-locale-completeness (2 of 4).
Left, with notes:
- platform-baseline REQ-PLB-010 (2): needs Newman against a live stack (POST/GET objects/planninq/task as member, GET as non-member).
- portal-contribution (21): browser (Playwright on the portal); needs the stack.
- procest-integration (10): old MVP/V1 bridge scenarios (no /api/bridge controller exists; spec likely stale vs case-bridge) plus browser ones. Fix the spec text first.
- register-schemas (10): stale spec (5 schemas, version 0.2.0, SettingsService); import idempotency/version skip is OpenRegister's importFromApp. Fix the spec text first. Task title/status 400 scenarios: Newman.
- i18n-locale-completeness: 'A locale carries an English-fallback value' (vague Then) and 'A new string is used in a component without a catalogue entry' (l10nSourceCoverage.spec.js has no negative test; extract its scan into a helper and test a fake component).
- case-bridge (4), gantt-timeline-view (4), projects (4), test-e2e-reality (4), app-shell-and-data-store (4), caldav-export (3), and 1-2 in many small specs.
Setup note: ~/pq with the composer-local route; vendor/bin/phpunit -c phpunit-unit.xml; npm ci --ignore-scripts then npx vitest run. Scenario count: python3 vendor/conduction/hydra-gates/hydra-gates/scripts/lib/check_e2e_coverage.py . --mode report. Repo has no prettier config; eslint is the formatter.

## Goals 3, 4
Not started.
