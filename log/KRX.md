- 2026-12-07T08:54Z coordinator: lane KRX created (LANE-KRX.md) for the dossiq header-actions regression reported by the movie session.
RUNNING 2026-12-07T08:55Z
- 2026-12-07T09:12Z cause found: not dossiq code. dossiq #8543 (8f1ee739, 6 Dec) moves cases on OpenRegister's edges lifecycle (case schema declares edges, no provider); #8550 then removed CaseActionProvider. The kvk demo pins OPENREGISTER_REF=2247d085 (5 Dec), which predates the edges mode (openregister #12805..#13376, floor d314af4d2), so /available-actions offers no edge move and nextcloud-vue hides every transition header action. Every dossiq >= 8f1ee739 needs OpenRegister >= d314af4d2. Verifying: MEASURING kvk run 47785653054 (movie kvk, push=false, openregister_ref=8979f3cd main head, dossiq_ref=d31ed9f8 development head); judge the movie's 'step register' in the job log. Building dossiq config test (transitionActions are edges of the one active flow) on fix/transition-actions-reach-flow-edges.
RUNNING 2026-12-07T09:12Z
- 2026-12-07T09:16Z dossiq#8843 open (fix/transition-actions-reach-flow-edges bbbff011): TransitionActionsAreFlowEdgesTest 2/2, mutation fails it; OR floor recorded as edges-change task 6.1. Full unit suite running; run 47785653054 still in progress.
RUNNING 2026-12-07T09:16Z
- 2026-12-07T09:29Z full unit suite on #8843: 21161 tests, 32 failures, none in touched files (inherited: no sibling openregister vendor in this box, e.g. CaseTypeRightsEnforcedAccessTest x13). Waiting on run 47785653054.
RUNNING 2026-12-07T09:29Z
