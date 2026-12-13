> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane ZG: Zuiddrecht must not get worse (zuiddrecht pixel guard RED since 09:41 UTC, 1 Dec 2026). TOP PRIORITY.
Ruben's rule: KvK pixel work must not harm Zuiddrecht. zuiddrecht main Image runs 46619037143 and 46618995076 FAIL the
pixel guard (step "Pixel measure (compdiff) of the Zuiddrecht boards, against the baseline") since zuiddrecht #16
(b9ea6ec, launchpad built from source = launchpad development with this morning's KvK work):
  LpDepartment high 15 -> 17, LpIntranet1440 20 -> 23, LpManagement1440 22 -> 25 (others equal).
1. Download compdiff-zuiddrecht from 46619037143 and from the last green run 46600640163; diff the three boards'
   reports component by component; name the exact components that got worse and why.
2. Find the launchpad commit(s) responsible (launchpad development since the release zuiddrecht pinned before #16:
   candidates from lanes KD/KD2/KD3 e.g. #2886 #2892 #2897 #2898 #2899 #2901 #2906 #2910 #2911 #2912 and thematiq
   #2434 #2448 #2449). Bisect by building zuiddrecht with LAUNCHPAD_REF / THEMATIQ_REF pinned (draft PR on zuiddrecht).
3. Fix GENERICALLY so the KvK behaviour becomes opt-in config (kvk sets it, zuiddrecht does not) or so the change also
   matches Zuiddrecht's boards. Never fix by lowering zuiddrecht's baseline. Never revert KvK work without replacing it.
4. Tell the owning lane in its log (`NOTE ZG: <commit> changed zuiddrecht <board>, fixed by <PR>`), so it stays fixed.
DONE when zuiddrecht main's Image run is green on the guard with launchpad + thematiq from development.

## Approach (Ruben, 1 Dec 10:55): configurable, not reverted, not blocking
Turn each change that leaked into Zuiddrecht into a generic option with the OLD behaviour as default, and set the new
behaviour in the kvk set / kvk-demo seed. Other lanes keep merging; you do not ask them to wait.
