> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane KPS: the Mijn KVK case status page to its board (build, Opus; Ruben 6 Dec 2026, evening)

Board: `kvk-PtStatus` (KMY's Mijn board; see LANE-KMY.md, log/KMY.md and research/kvk-mijn/). Last measure: 13 high / 2 medium (reports/kvk/20261206-1657, run 47673951760, portaliq 9ebd6ca7, thematiq fe1c0e69, dossiq 30dbc5db). The cause analysis is KPB's BACKLOG line of 17:21 in log/KPB.md. Read it first.

The case page is dossiq's GENERIC citizen case contribution, which the Zuiddrecht portal shares: lib/Portal/PortalPages.php mijnZaken, CitizenCaseCollection.php, OverviewWords.php, and portaliq CitizenCase.

**Ruben's decision (6 Dec): per-portal options.** Build generic, configurable options. KvK switches them on in its portal config or seed. Every other portal (Zuiddrecht first) keeps its current page byte-for-byte, because the defaults do not change.

Work:
1. **Address form option** per portal (default 'u', kvk 'je'). It covers 'Uw zaak', 'Waar staat uw aanvraag?', 'Uw taken bij deze zaak', 'Wij hebben nog stukken van u nodig' and the rest of that copy. Put it in OverviewWords and the case words, keyed by the option.
2. **Card layout option** for the case page:
   - a header card with status badge, lead and actions;
   - the step card 'Zo is het gegaan';
   - 'Dit kun je nu doen';
   - 'Wat KVK heeft vastgelegd';
   - a Documenten card;
   - aside cards: Termijn, Afspraak, Behandeld door, Hoort bij.
   
   Organisation-specific words ('KVK') come from config or the seed, never from code.
3. **Answer forms** in portaliq CitizenCase: square and styled, behind the style set's radius tokens. No 8px beige cards, no raw file inputs.
4. **Attention panel:** remove the empty one (92,205), or fill it, as the board does.

Hard rules (on top of BUILD-BRIEF.md):
- **Generic code, named by what it does.** No 'kvk' or procedure names in class, method or option names. Procedures and organisations are configuration (Ruben, dec 182).
- **Square corners** in the KvK style: cards, panels and tabs at radius 0; buttons and fields 4px.
- **No coloured accent border that bends round a rounded corner** (see BUILD-BRIEF).
- **Prove Zuiddrecht is unchanged.** Measure zuiddrecht's citizen case page before and after (same boards, same pins except yours), and report both numbers in your log.

Measure on a GitHub runner, with ONLY your boards: `gh workflow run image.yml -R ConductionNL/workspace-demo --ref main -f demo=kvk -f boards=PtStatus -f push=false -f dossiq_ref=<sha> -f portaliq_ref=<sha> -f thematiq_ref=<sha>`. Lane KPB measures other Pt boards in parallel, so never cancel its runs.

Exit: kvk-PtStatus 0 high and at most 2 explained medium; PtSignIn and PtHome stay 0/0; Zuiddrecht's case page unchanged. Then:
- write `FOR workspace-demo: #13c kvk DOSSIQ_REF=<sha> PORTALIQ_REF=<sha> THEMATIQ_REF=<sha>` with full 40-character SHAs, plus the case route and what the page shows (for its caption);
- write `DONE` as the LAST line.

Merge your own verified PRs ([skip ci]). NEEDS-COORDINATOR if refused. The Lease rule applies.
