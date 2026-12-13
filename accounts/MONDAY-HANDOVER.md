# Monday 15 Dec 2026: gm becomes coordinator, dd becomes a worker

gm's weekly usage resets Monday 05:00 Europe/Amsterdam (04:00Z).

Profiles: gm uses Ruben's MAIN profile `~/.claude` (memory, hooks, settings live there), so every ordinary `claude` on the laptop coordinates as gm. dd has its own profile `~/.claude-dd` (prepared 13 Dec), like every other worker.

1. Ruben: in a normal `claude` session (main profile), `/login` as the gm account, then paste: "Become the coordinator: follow accounts/MONDAY-HANDOVER.md on ConductionNL/openregister branch sig-pipeline/state."
2. The gm session: find or ask for its cloud environment, then create coordinator-gm, merge-gm and departed-prs-gm with the prompts of coordinator-d1, merge-d1 and departed-prs-d1 (app-lanes/prompts/, LANE id renamed), at the same minutes (:09, :16, :26), model claude-opus-5-5, sources ConductionNL/openregister and ConductionNL/.github, connector Claude_Code_Remote. Set the gm ROSTER row to `coordinating`.
3. A dd session (`CLAUDE_CONFIG_DIR=~/.claude-dd claude`) then enables the pre-built pool routines and sets the dd ROSTER row to `active`:
   pool dd-1 trig_012PrSdw3KqhvpDeyewZ6yKH, dd-2 trig_013gxhFnkAJWGenEPHbvuDGu, dd-3 trig_01721KqPYvp9tQh5GSFut9oT, dd-4 trig_01RmWNPdfhQ9oSP8ZeKsj87h, dd-5 trig_014mz9AJq8jEtHA4CZJ7vJgg, dd-6 trig_016UubQv3YWu8yo5WiE63j8F, dd-7 trig_01Xo2RdhbTMfgk65MRJybE6i, dd-8 trig_0131ectjSBZKF4QGoFt9xUHT.
   The old coordinator-d1, merge-d1 and departed-prs-d1 on dd stay paused.
