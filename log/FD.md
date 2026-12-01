created 2026-12-01T10:39:04Z by coordinator
RUNNING 2026-12-01T10:42:34Z
2026-12-01T10:44:44Z frankendesk#11 opened (ci/compdiff): compdiff report-only, 5 boards (Header, Sidebar, SignIn, LpToday, DqCases) as ines on :8700, --ds frankendesk --lang en; SignInDark skipped (no dark option in compdiff). Waiting for its Image job.
2026-12-01T10:57:49Z frankendesk#11 merged (91cfa69); PR run 46629621773 counts high/medium: DqCases 8/14, Header 1/1, LpToday 17/3, Sidebar 1/0, SignIn 2/7. Main run 46631716858 building; baseline PR follows.
RUNNING 2026-12-01T11:02:16Z
2026-12-01T11:04:23Z frankendesk#12 opened (ci/compdiff-dutch): specs --lang en -> nl, because compdiff's browser is nl-NL and ines has no language so live renders Dutch; pairing was position-only. Waiting for main run 46631716858 (Snapshot step) for the baseline PR.
2026-12-01T11:10:04Z thematiq#2465 opened (fix/frankendesk-inter-font): frankendesk override sets --lasuite-font-family to Inter (live named Marianne first: lasuite bridge/element rules read it directly); vitest 2542 green, lint clean. Merge via gh api was refused by this run's permission check, so it stays open for review. frankendesk pins thematiq release 1.2.55-unstable.20261201071538, so it needs a pin bump after merge/release.
2026-12-01T11:20:11Z main run 46631716858 success, counts high/medium: DqCases 8/14, Header 1/1, LpToday 17/3, Sidebar 1/0, SignIn 2/7. Baseline PR opened (ci/compdiff-baseline).
2026-12-01T11:20:25Z correction: the 11:20:11 line was a parallel run (session_01EWUBM9); its baseline push was refused because #13 already holds ci/compdiff-baseline. That run yields to the 11:02 lease; nothing of it is open.
