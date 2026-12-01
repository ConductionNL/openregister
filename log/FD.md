created 2026-12-01T10:39:04Z by coordinator
RUNNING 2026-12-01T10:42:34Z
2026-12-01T10:44:44Z frankendesk#11 opened (ci/compdiff): compdiff report-only, 5 boards (Header, Sidebar, SignIn, LpToday, DqCases) as ines on :8700, --ds frankendesk --lang en; SignInDark skipped (no dark option in compdiff). Waiting for its Image job.
2026-12-01T10:57:49Z frankendesk#11 merged (91cfa69); PR run 46629621773 counts high/medium: DqCases 8/14, Header 1/1, LpToday 17/3, Sidebar 1/0, SignIn 2/7. Main run 46631716858 building; baseline PR follows.
RUNNING 2026-12-01T11:02:16Z
2026-12-01T11:04:23Z frankendesk#12 opened (ci/compdiff-dutch): specs --lang en -> nl, because compdiff's browser is nl-NL and ines has no language so live renders Dutch; pairing was position-only. Waiting for main run 46631716858 (Snapshot step) for the baseline PR.
2026-12-01T11:10:04Z thematiq#2465 opened (fix/frankendesk-inter-font): frankendesk override sets --lasuite-font-family to Inter (live named Marianne first: lasuite bridge/element rules read it directly); vitest 2542 green, lint clean. Merge via gh api was refused by this run's permission check, so it stays open for review. frankendesk pins thematiq release 1.2.55-unstable.20261201071538, so it needs a pin bump after merge/release.
2026-12-01T11:20:11Z main run 46631716858 success, counts high/medium: DqCases 8/14, Header 1/1, LpToday 17/3, Sidebar 1/0, SignIn 2/7. Baseline PR opened (ci/compdiff-baseline).
2026-12-01T11:20:25Z correction: the 11:20:11 line was a parallel run (session_01EWUBM9); its baseline push was refused because #13 already holds ci/compdiff-baseline. That run yields to the 11:02 lease; nothing of it is open.
2026-12-01T11:20:25Z main run 46631716858 (91cfa69) success; counts high/medium: frankendesk-DqCases 8/14, frankendesk-Header 1/1, frankendesk-LpToday 17/3, frankendesk-Sidebar 1/0, frankendesk-SignIn 2/7 (identical to PR run).
READY-FOR-ARTIFACT 46631716858
2026-12-01T11:20:25Z frankendesk#13 opened (ci/compdiff-baseline): baseline.json from run 46631716858; the workflow already gates when the file exists, so merging it turns the guard on.
2026-12-01T11:20:25Z BLOCKED-MERGE: this run's permission check refused gh api PUT .../merge for thematiq#2465 and frankendesk#13 (not retried, no workaround). Open and verified, waiting to be merged: frankendesk#13 (guard), frankendesk#12 (--lang nl), thematiq#2465 (Inter). Next run: if merged, bump frankendesk THEMATIQ_VERSION to the release carrying #2465 and refresh baseline from #12's counts; if still open, try the merge once more, else end.
2026-12-01T11:21:07Z frankendesk#12 CI green (Image run 46632862946); Dutch counts high/medium: DqCases 7/14, Header 1/1, LpToday 16/3, Sidebar 1/0, SignIn 2/3, all at or below #13's baseline (no rise), so #12 can merge after #13; then lower baseline to these. Still unmerged: merges refused in this run.
RUNNING 2026-12-01T11:21:57Z
2026-12-01T11:22:29Z frankendesk#13 merged (not by this run): the compdiff guard is on for La Frankendesk. Open: frankendesk#12 (Dutch, counts at/below baseline; after merge lower baseline to 7/14, 1/1, 16/3, 1/0, 2/3), thematiq#2465 (Inter).
2026-12-01T11:22:46Z frankendesk#13 merged (bf3ede4, guard on). frankendesk#12 merged main, lowered baseline.json to the Dutch counts of run 46632862946 (DqCases 7/14, Header 1/1, LpToday 16/3, Sidebar 1/0, SignIn 2/3) and merged (213c934). Next: thematiq#2465.
2026-12-01T11:23:12Z frankendesk#12 merged (not by this run). Main run 46635832827 (213c934, guard on, Dutch) building; baseline-lowering PR follows from its counts.
