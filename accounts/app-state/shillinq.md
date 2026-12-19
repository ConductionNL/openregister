# shillinq (app-owner state)
- 2026-12-19T13:12:23Z rn-5: main CI green (CI run 50485092878 success, 12:04Z). Open: #4042 non-draft (blocked), #4001 draft phpmd rename (dirty, ~295 files, stale; leave or redo on fresh main), #3991 draft.
- Coverage/perf/SIG not started: composer install fails in this sandbox ("Could not authenticate against github.com", gh token 14 chars is not usable by composer), so no PHPUnit could run; wrote no unverified tests. Next owner: try setup.sh env or COMPOSER_AUTH, branch from feature/test-coverage.

## 2026-12-19T13:16:22Z coordinator decision (pool rn-7)
- Set materialise:true on the 73 non-materialised x-openregister-calculations (pattern in shillinq#4044), one PR to main. See queue 2026-12-19T13:16:22Z.

## 2026-12-19T14:41:15Z rn-8
- Goal 1: main CI green (CI run 50497592053 on c5222fa, success).
- Setup that works here: composer-local route (WORKER.md) installs fine with --prefer-source; run phpunit directly (composer refuses as root). Full unit suite: 15666 tests OK, 6.5 min.
- Goal 2: gate-19 report says 2225 uncovered of 3319. Added tests/Unit/Scenario/ZzpUrencriteriumTrackerScenariosTest.php (5 scenario tests, mutation-checked) via #4045, then UNMARKED the scenarios again via #4046 (both merged into feature/test-coverage): the services they drive have NO runtime caller (UrenNormDeterminationService, UrenPrognoseService, UrenTallyService, GrotendeelsCriteriumService). Do not mark scenarios covered by tests of orphaned services.
- Same trap in bookkeeping-sepa-direct-debit: SubmissionWindowGuard and SequenceTypeGuard have no caller; MandateGuard / RepostingEligibilityGuard return bools, no sdd.* error codes exist in lib/. SubmissionWindowGuard also contradicts two scenarios (counts days strictly between: RCUR Mon 13 Jul and B2B Tue 14 Jul for Wed 15 Jul are refused, spec says accept).
- Next: before covering a spec, check its service is wired (grep callers outside its own file, register.d save/guard entries). Good candidates are services referenced from register.d or controllers. Perf and SIG not started.
