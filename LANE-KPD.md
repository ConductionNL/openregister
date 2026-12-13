> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane KPD: redesign the Mijn KVK portal start page (design, Fable; Ruben 5 Dec 2026)

Ruben, on the KvK movie's Mijn KVK portal ("Inloggen bij Mijn KVK"): "the margins are way off in the Mijn KVK portal, and Mijn KVK after the logo does not look good; give it back to Fable design."

What is wrong in the live page (screenshot in Ruben's message, 5 Dec 13:25):
- The left edges do not line up. The logo starts at x≈30, the page title at x≈46, the bullet list at x≈70, the heading "Wil je iets regelen zonder in te loggen?" and the task rows at x≈80, and "Hulp nodig?" at x≈46. One content column and one gutter are needed.
- The coloured gradient rule under the tab bar touches the title: there is no space between the rule and "Inloggen bij Mijn KVK".
- "MIJN KVK" set beside the KVK logo, in the same blue at almost the logo's height, reads as a second logo. It needs a proper product lockup (size, weight and case, a divider or spacing, baseline alignment) or no wordmark at all.
- The "Mijn KVK" card on the right has rounded corners; Ruben's decision is square everywhere in KvK. Its top does not align with the title.

Your job (design only, no app code):
1. Read the current board `kvk-PtStart` in ConductionNL/design-system (`screens-src/kvk/PtStart.dc.html`, preview `preview/screens/boards/kvk-PtStart.html`, live on identity.conduction.nl/screens with `&ds=kvk`). Read the kvk reference (`screens-src/kvk/reference/README.md`) and the kvk token set in thematiq (`css/tokens/kvk.css`, `css/token-overrides/kvk.css`).
2. Redraw the board: one content grid with one left edge for logo, title, body, lists, task grid and help; a vertical rhythm with clear space under the header rule; a clean Mijn KVK lockup; square cards; the login card aligned to the title's top. KvK assets are mock-ups: never the real trademark files.
3. A PR on design-system main with the redrawn board, merged by you (`gh pr merge --admin --squash`, [skip ci]); NEEDS-COORDINATOR if refused. Check that the board renders locally and in the preview.
4. In log/KPD.md write the board change in measurable terms (left edge x, gaps, sizes, lockup spec), so the build lane KPB can match it. Then `DONE` as the last line.

Rules: BUILD-BRIEF.md applies (Lease rule, [skip ci]). Design on Fable, build on Opus: you do not touch app code.

## Also: the portal's own sign-in page (Ruben, 5 Dec 13:27)
"The KvK portal now has the same login page as the workplace. That is confusing: the portal should have an in-portal login page."
Today "Inloggen" on Mijn KVK lands on the Nextcloud workplace login (board kvk-SignIn, the staff login). Design a separate portal sign-in board, e.g. `kvk-PtSignIn`: inside the portal frame (the same header with the KVK logo, the Mijn KVK lockup and the tab bar, and the same content grid as the redrawn PtStart), for an entrepreneur, not an employee. Choose the sign-in method as a citizen/business portal would (e.g. "Inloggen met eHerkenning" / DigiD as mock-up buttons, plus a username/password fallback for the demo account), with Dutch copy in the KvK voice. Clearly different from the workplace login. Square corners. Same deliverables as above: a board on design-system main, plus a measurable spec in log/KPD.md.
