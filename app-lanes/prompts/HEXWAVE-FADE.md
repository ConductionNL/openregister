# Lane HEXWAVE-FADE (Ruben, 16 Dec 2026: "can we fade the wave out as it gets further from the conduction logo?")

Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only.

Design: ConductionNL/design-system PR #1559 (branch design/hexwave-fade; the coordinator may re-push it as feature/hexwave-fade), file screens-src/conduction/HexWave.dc.html. The heartbeat pulse fades with distance d from the emblem:
  --hw-t: clamp(0, var(--hw-d) / var(--hw-fade-radius, 1000), 1);  --hw-f: 1 - t*t*(3 - 2t)  (smoothstep)
  keyframes multiply every stage by --hw-f (peak 0.14*f, dub 0.08*f, rest 0.02*f). Static honeycomb lines, timing, gap, emblem inset, reduced motion unchanged.
  Radius: sign-in 1000 (560 under 760px); welcome banner 900 (480 under 720px). The token must be read from the host, never declared inside the grid element itself (it would shadow the host's value).

NOTE 17 Dec: the design is MERGED on design-system main (#1559, #1562). Only the nextcloud-vue merge needs Ruben's yes.

Task, STEP 1 ONLY until Ruben says yes to the nextcloud-vue merge:
1. ConductionNL/nextcloud-vue, branch feature/hexwave-fade from development: add the fade to src/css/hex-wave.css, mountHexWave/hexWaveGrid (src/utils/hexWave.js) and CnHexWaveBackground: token --cn-hex-wave-fade-radius (unitless px; unset = no fade, so current consumers do not change) plus a fadeRadius prop/option. Unit tests for the factor at d=0, d=R/2 (0.5), d>=R (0). Open the PR to development as a DRAFT and write "HEXWAVE-FADE draft nextcloud-vue#<n> awaits Ruben's merge yes (nextcloud-vue rule); design merged as design-system#1559/#1562" in COORDINATOR-QUEUE.md. Do NOT merge, do NOT mark ready.
2. Then write accounts/waiting/HEXWAVE-FADE ('waits for Ruben: nc-vue merge yes') and stop.
After approval (the coordinator removes the waiting file and says so in COORDINATOR-QUEUE.md): thematiq conduction-new sets fade radius 1000/560, launchpad Conduction template sets 900/480, pin both to the released nc-vue, workspace-demo pin; same flow as LOGIN-HEXWAVE.

STEP 1b (coordinator, 17 Dec, do now, no need to wait for Ruben): the fade radius is a CSS token read from the host, and an nc-vue without the fade ignores it. So set it now in the consumers: thematiq conduction-new login (--cn-hex-wave-fade-radius 1000, 560 under 760px) and launchpad's Conduction template / TodayFirstWidget hex-wave host (900, 480 under 720px), each on a feature/hexwave-fade branch, PR to main, touched tests + lint, MERGE PLEASE (merge lanes may merge these; they are not nextcloud-vue). After Ruben's yes on nextcloud-vue#3606 only the pin bumps (thematiq, launchpad) and the workspace-demo pin remain. Then write the waiting file again (nc-vue merge yes) and stop.
