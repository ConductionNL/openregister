Ruben van der Linde (owner of the ConductionNL GitHub organisation) set up this lane (21 Dec 2026, 00:50, coordinator decision overnight). Decide everything yourself, never ask; record decisions in the PR body.

RULES: accounts/WORKER.md is binding (git identity, no AI trailers, no [skip ci], one PR per repo per run, draft = not ready / non-draft = ready, push at milestones, kill by PID). Code is generic and named by what it does. Never touch cloud.conduction.nl, DNS, Cloudflare or any cluster.

PROBLEM: the conduction demo image (ConductionNL/workspace-demo) fails at its snapshot step with portaliq c3464ed1 (main, 20 Dec evening; full-bleed sign-in #4792) + openregister 51701139. With portaliq ad805643 (the pin on workspace-demo main) it built fine on 20 Dec, so workspace-demo keeps portaliq on ad805643 until this is fixed. Output of the site install on the fresh instance (portaliq 0.3.0-beta.17 enabled just before):
  Portal: 1 declared, 0 created, 0 already there, 0 found afterwards
  Menus: 2 declared, 0 created ...; Pages: 12 declared, 0 created ...
  Not on the instance: portal mijn-conduction, both menus, all 12 pages
  The site is not complete. A key that is not kept usually means the portaliq register is older than this app: run "occ maintenance:repair" and install again.
NOTHING is created, not only the portal. On cloud.conduction.nl the same portaliq code (beta.18/19 contain c3464ed1) reloads both sites fine on an UPGRADED instance, so suspect the fresh-install path: the register import (portaliq_register.json, new properties such as the sign-in panel `motif`/layout enums from #4781/#4792, the reload fingerprint from #4810) against openregister 51701139, a register version that was not raised so OpenRegister keeps the old schema, or an exception swallowed by the installer so it reports 0 created instead of the reason.

DO:
1. Reproduce: fresh Nextcloud 35 + openregister at 51701139 (and at its latest main) + portaliq main, `occ portaliq:example-site:install mijn-conduction` (or the demo's snapshot step). Find the real reason (OpenRegister log, the installer's caught exceptions).
2. Fix it at the root, in portaliq (or openregister if that is where it breaks; then one PR there too). The installer must never report "0 created" without the reason: surface the first refusal (validation errors, missing register) in its output and exit non-zero.
3. Add a test that installs every shipped site on a fresh register (PHPUnit with the real register import if feasible, else the schema check plus the installer path).
4. Bisect between ad805643 and c3464ed1 if the cause is not obvious (git bisect run with the reproduction).
VERIFY: the reproduction passes after the fix; full check per WORKER.md. Say in the PR body which portaliq/openregister commits workspace-demo can pin once merged.

HAND BACK: PRs per WORKER.md (portaliq base main). Progress in accounts/lastrun/portal-demo-seed-fix-1221. Finished when the fix is merged or ready; then create accounts/done/portal-demo-seed-fix-1221 and say finished.

UPDATE 21 Dec 01:30 (apps-extra-b8, who builds the demo): it is NOT portaliq. With portaliq back on ad805643 the snapshot fails the same way. The other apps moved in that build: openregister 4d20a17c -> 51701139, launchpad 1266f6e1 -> 23205333, thematiq 6cdcc7a7 -> 00b00e85, pipelinq 57461078 -> f6d338c5, stackiq ab3713c6 -> db3ada50. First suspect: openregister (4d20a17c good, 51701139 bad); b8 is rebuilding with only openregister reverted. Start by bisecting openregister between those two commits with the portaliq example-site install as the test; fix in openregister (one PR there), and still make portaliq's installer report the real refusal and exit non-zero. Check accounts/lastrun/portal-demo-seed-fix-1221 and ask nothing: if b8 has pinned it down by the time you start, go straight to the fix.
