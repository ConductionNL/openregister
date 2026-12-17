# Lane fix-dark-primary-contrast (thematiq, priority 0)

Found live on cloud.conduction.nl (thematiq 1.3.0-beta.4, set conduction-new, NC 35.0.3) on 17 Dec 2026 by the coordinator: in DARK mode every primary NcButton ("+ New" in Files, "Start meeting now" in Talk, all apps) renders white text on `--color-primary-element: #8095BD`. That pair is 3.0:1, below WCAG 1.4.3 AA (4.5:1; 14px semibold is not large text). Light mode is fine.

Task:
1. Find where the dark `--color-primary-element` for conduction-new comes from (the dark derivation from #3503, the set's dark tokens, or Nextcloud's own theming fallback). Read the Conduction dark boards on design-system main (`screens-src/conduction/`, any `*Dark` board with a primary button) for the intended dark primary fill and text colour.
2. Fix it at the TOKEN level in the shared/derivation layer, so every set whose dark primary fails gets a passing pair (primary fill vs `--color-primary-element-text` >= 4.5:1), not only conduction-new. No per-app selectors, no `!important` battle; follow the token-set gate.
3. Add a test that fails on the current pair: for each shipped set, dark `--color-primary-element` vs `--color-primary-element-text` >= 4.5:1 (extend the existing contrast audit chain test).
4. Evidence in the PR body: the contrast per set before/after, and before/after screenshots of Files "+ New" and Talk "Start meeting now" in dark at 1440 on conduction-new (a sandbox with NC35 per the ENV-INSTALL recipe in COORDINATOR-QUEUE build-core-c 04:48Z is enough).
5. Diff check, vitest, token-set gate; open the PR on main from a `feature/` branch, non-draft, then write `READY thematiq#<n> <sha8>` in COORDINATOR-QUEUE.md and the done file.

Rules: own clone only; kill by PID only; no AI trailers in commits; never override refused checks.
