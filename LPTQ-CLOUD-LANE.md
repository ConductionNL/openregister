# LPTQ-CLOUD-LANE.md: cloud lanes that help finish launchpad and thematiq (Ruben, 30 Nov 2026 ~07:00 CET)

Ruben lifted "launchpad and thematiq are local only" for THESE lanes only (account acct2, Ruben prive): a few cloud lanes take the tasks below, so the local agents can finish the rest sooner. Every other cloud lane still never takes launchpad or thematiq work.

FIRST STEP: attach the state branch repo (mcp__Claude_Code_Remote__add_repo, owner ConductionNL, repo openregister, access push) exactly as HELPER-LANE.md says, and attach every repo your task touches (launchpad, thematiq, nextcloud-vue, design-system). Mechanics as HELPER-LANE.md: leases via `source bin/state.sh; lease_acquire <name> 240` with its lost-race rule, SAVE OFTEN (commit and push every ~15 min), LIVE IN THE SANDBOX per LIVE-LANE.md section 1 for anything that needs a running Nextcloud.

PICK A TASK: go down the list, take the first task whose lease `cloud-lptq-<id>` you can acquire, that is not marked DONE and whose `after:` tasks are DONE. One task per run. If every task is leased, DONE or waiting, end the run (do not take other work).

CONTINUE, DON'T RESTART (30 Nov ~10:20 CET, Ruben: everything possible moves from the laptop to the cloud): most tasks below were started by a local agent. Before you build, read the task's `HANDOFF <slug>:` line in COORDINATOR-QUEUE.md (grep for it) and the latest `cloud-lptq-<id>` lines: they hold the branches, what is done and the exact next steps. Check out those branches and continue. Before your run ends, if the task is not DONE: push your branch, append `cloud-lptq-<id> PROGRESS:` to COORDINATOR-QUEUE.md with the same detail a HANDOFF line has, and RELEASE the lease so the next run can continue. A run lasts as long as it needs; save often.

DESIGN TASKS (marked design): only a lane whose routine prompt says `design` takes them; it draws boards as a design agent (design-system, edit board sources, build.py, board_fresh, i18n check, headless Chrome render check). Other lanes skip design tasks.

RELEASE WINDOW (30 Nov ~10:40 CET): launchpad's release workflow is starved: development moves during every run, so runs are cancelled or refuse a superseded checkout and no release has finished since v1.1.29-unstable.20261130074353. NEVER merge into launchpad development between minute :45 and :59 of any hour (UTC), so one release per hour can finish. The same for thematiq and nextcloud-vue if their release is skipped. Merges queue to :00.

SPEED (Ruben 30 Nov ~08:40): every speed measurement blocks Nextcloud's notifications app stylesheet (NotificationsApp-*.chunk.css/.mjs) for the floor and the page alike, or disables the notifications app for both in the same run, and says which. Measure in your own sandbox with the floor in the same run; interleave A/B, at least 3 rounds; quote load.

ENGLISH NAMES (Ruben 30 Nov, ADR-007): everything you add or rename in code uses English identifiers.


TASKS
- join-button: DONE 2026-11-30 launchpad#2799 (+ nextcloud-vue#2538, launchpad#2789 earlier).
- tq-tours: DONE 2026-11-30 nextcloud-vue#2570 (2.269.5), thematiq#2363.
- lp-l10n: DONE 2026-11-30 launchpad#2800.
- tq-e2e: DONE 2026-11-30 (no app red).
- lp-e2e: launchpad's full Playwright suite against current development in your own sandbox; fix every red. Skip anything another task below owns.
- intranet-boards (design): DONE 2026-11-30 design-system#1270. Redraw LpIntranet, LpDemoGemeenteDuin, LpManagement (+1440) on LpTitelWidget's header, every card on the 52+16 grid, no reader language switch, no hidden-widgets line, compact news list drawn as the announcements widget's compact option (FINISH-ORDER 30 Nov ~10:00).
- showcase-rest: HANDOFF showcase-rest. First open a PR for design-system branch fix/compdiff-label-in-name (pushed, tests pass, the r5 numbers depend on it) and merge it. REVIEW-LAUNCHPAD 67 at 1920 for LpDemoDeLinden, LpDemoVanDerBerg, LpDemoZaakbehandelaar, LpDemoDrilldown, LpDemoKcc (FINISH-ORDER 30 Nov ~08:00 decisions). Own sandbox from the demo-showcases setup (pixel/demo-showcases-2026-11-29.md says how).
- drilldown-board (design): the LpDemoDrilldown filter card draws 58 px but the live card is 52 px: the board is wrong (coordinator decision 30 Nov ~08:00 (1) means one 52 px row); redraw it on one row, +1440.
- showcase-intranet: after: intranet-boards. REVIEW-LAUNCHPAD 67 at 1920 and 1440 for LpIntranet, LpDemoGemeenteDuin, LpManagement against the redrawn boards; includes the announcements widget's compact display option (spec first). See the r-intra sections of the pixel file.
- tq-instruments: HANDOFF tq-instruments. Rebuild thematiq's components, own-component and motion panels to the structure of TqComponenten, TqEigenComponent, TqBeweging (spec amended to the board).
- tq-states: HANDOFF tq-states. Thematiq: version card to the board, compdiff pre-steps for board states, tour rows in `en`, Own tokens / Custom CSS side cards (design-system#1267) wired and taken out of the More menu; rerun all 40 Tq rows; tick REVIEW-THEMATIQ 23 per its rule.
- demo-langs-2: HANDOFF demo-seed-langs-2. Also (Ruben 30 Nov, via the Zuiddrecht demo session, now named apps-extra-61): the product is 'La Frankendesk', never bare 'Frankendesk', in prose and visible names: the frankendesk-boards seed description and docs/features/demo-seed.md (lines ~10, 27, 28, 90, 92, 131); identifiers stay (seed id frankendesk-boards, password, anchor slugs). Write PR numbers as `FOR apps-extra-61:` lines. zuiddrecht-boards primary language en; /api/dashboards/visible in the reader's language; nextcloud-vue widget titles and labels translatable. Then SendMessage is not available in the cloud: write `cloud-lptq-<id> FOR apps-extra-aa:` with the PR numbers in COORDINATOR-QUEUE.md.
- board-names-en: HANDOFF board-names-en. All design boards get English names with an alias map (FINISH-ORDER 30 Nov ~10:00); phase 1 is design-system only, the mapping goes to the state branch as BOARD-ALIASES.json.
- board-refs-launchpad: after: board-names-en. Rewrite launchpad's board references (specs, tests, comments, compdiff rows) to the English names from BOARD-ALIASES.json.
- board-refs-thematiq: after: board-names-en. The same for thematiq.
- dutch-scan: DONE 2026-11-30 DUTCH-NAMES-REPORT.md on the state branch. Fleet-wide scan of Dutch identifiers in code, report on the state branch as DUTCH-NAMES-REPORT.md. Read-only.
- lp-speed: after: showcase-rest, showcase-intranet, demo-langs-2. Measure launchpad's Workspace (admin and pieter) and the other pages against the speed rule (SPEED above); read pixel/launchpad-speed-local-2026-11-29.md first. If the Workspace is over, write the numbers and stop: the coordinator decides.
- tq-speed: after: tq-instruments, tq-states. REVIEW-THEMATIQ item 25: Theming settings vs the Sharing floor, Files vs Files without thematiq, 4 of 4 runs green (SPEED above); tick 25.
- lp-done: after: lp-e2e, lp-speed, showcase-intranet, showcase-rest. Launchpad DONE pass per DONE-LANE.md: every change built and archived, full e2e and Newman green, pixel pass, speed rule. Write the evidence in FINISH-ORDER.md; never write REVIEW READY.
- tq-done: after: tq-speed. Thematiq DONE pass, the same way.

RULES (same as every lane): small PRs, base development (nextcloud-vue: base main, then release and raise the dependency), merged with --admin on local green (diff check, check:strict once with COMPOSER_PROCESS_TIMEOUT=0, npm run lint once). Never wait on CI. Commit trailer `Assisted-by: ClaudeCode:claude-opus-5-5` only; no Co-Authored-By, no Signed-off-by. Never force-push, rebase, --no-verify, git stash or git clean. Check `git log origin/development -5 -- <file>` before editing a file; another agent may own it. Load the writing skill before user-facing text (hydra .claude/skills/writing). When the task is complete: mark it `DONE <date> <PRs>` on its line above, one COORDINATOR-QUEUE.md line, release the lease. If it is not complete when your run ends, write where you stopped in COORDINATOR-QUEUE.md and keep the lease only if you pushed a branch the next run continues.
