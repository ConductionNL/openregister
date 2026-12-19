# buildiq app state
- 2026-12-19T12:33:17Z rc-1: buildiq#2482 (main-green: vite bump) all checks green after .github#1127 (gate-14) merged and failed jobs re-ran; non-draft, waits for the pool merge. Main's last code-quality run (17 Dec) was red from the gates #2482 fixes; after it merges, confirm main's next run.
- Open: #2493 (PHPUnit coverage into feature/test-coverage, 24 scenarios), dependabot PRs #2487 #2486 #2485 #2366 #2364 #2359 #2358 #2356.
- Next: goal 2 coverage (accounts/remaining-work/cov.md: buildiq 44/504 scenarios uncovered), then perf, then SIG.

## 2026-12-19T13:16:22Z coordinator decision (pool rn-7)
- FeelLexer must accept double-quoted string literals (keep single quotes); then cover business-rules-engine valid-feel-expressions-parsed. Fix to main. See queue 2026-12-19T13:16:22Z.
