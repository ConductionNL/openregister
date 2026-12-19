# app-integriq state

## 2026-12-19T13:0xZ rc-4 (sonnet), first owner run, short
- Goal 1 (main green): latest main (7907a67, 09:01Z) CI workflow = success; the last code-quality.yml run found completed on main is 17 Dec 20:14Z (failure, only gate-122 sig-maintainability, 109 units; Quality Report is the roll-up). No fresher code-quality run exists, so re-read before assuming green.
- Open non-dependabot PRs into main: #4900 fix(outbound) JSON body, #4888 (floor step 2: FlowNodeSupport path helpers + RuleItemNode::getId, non-draft, mergeable_state blocked since 18 Dec), #4884 chore info.xml 0.6.0-dev. Not touched.
- Goal 2: 1417 scenarios uncovered, 207 lib classes without a test reference (accounts/remaining-work/cov.md). No test written this run.
- Env ready: PHP 8.4, /opt/nextcloud-35 present. Repo clone path ~/integriq (not kept).
- Next: check #4888 blocker (bin/no-new-red.sh), then gate-122 leftovers named in #4887 (guard listeners preamble, SynchronizationConditions vs RuleConditionTranslator, Dso/iBabs nodes, CallService/EndpointService McCabe), then bulk-classify API-only scenarios per spec.

## 2026-12-19T13:16:22Z coordinator decision (pool rn-7)
- integriq#4900 may merge past the base-side 'merge-base coverage' red only. Spec question decided: a failed call outside a window stores NEITHER body (drop replayRequest body); fix to main. See queue 2026-12-19T13:16:22Z.

## 2026-12-19T13:17:32Z rn-7 correction
- CORRECTION: do NOT drop replayRequest. REQ-OCD-009 requires a failed call to keep it (hidden outside a window, replay permission only). The 13:2xZ decision above is withdrawn; the code is right.
