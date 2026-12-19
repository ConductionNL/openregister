# Lane build-blockers (Ruben, 19 Dec 2026): what keeps the 140 open spec changes from being built

Read accounts/WORKER.md first. The 20 fleet apps hold about 140 open openspec changes (openspec/changes on main minus archive), but the build-<app> lanes report almost nothing buildable: tasks wait on a laptop render/live check, on another app, on a decision, or on something external. Ruben wants the build lanes filled with work that can actually be built. Your job is the map, not the building.

For every open change in every fleet app: read proposal.md, tasks.md and the build lane's last notes (accounts/lastrun/build-<app>). Classify each OPEN task (unchecked) into exactly one of:
- BUILDABLE: can be built in the cloud sandbox now.
- NEEDS-APP <repo>: needs code in another fleet repo first (name the missing piece; Ruben's rule: build the dependency there, don't park).
- NEEDS-DECISION: needs Ruben to choose (state the decision in one line with the options).
- NEEDS-LAPTOP: needs a live/render check on the local stack (say what to check).
- EXTERNAL: depends on something outside ConductionNL (name it).
- OBSOLETE: superseded or no longer wanted (name what replaced it).

Write accounts/build-blockers.md: a summary table (per app: open changes, buildable tasks, and the count per category), then per app the list. Then:
- For every NEEDS-APP group, add ONE lane row to accounts/LANES.tsv (priority 10, prompt app-lanes/prompts/build-lane.md, args LANE=build-dep-<repo>-<short> REPO=<repo> NOTE="<what to build, for which change>") so the dependency gets built where it belongs.
- Put every NEEDS-DECISION line in accounts/FOR-RUBEN.md under a heading 'Build decisions (19 Dec)', batched.
- Put every NEEDS-LAPTOP item as one `MEASURE PLEASE` line per app in COORDINATOR-QUEUE.md.
Do not archive or edit the changes yourself. Touch accounts/done/$LANE when the file is pushed.
