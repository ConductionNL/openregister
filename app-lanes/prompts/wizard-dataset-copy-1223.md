# Lane wizard-dataset-copy-1223: the demo-data step body says what the new dataset step does

Repositories: the app repos named below, plus ConductionNL/nextcloud-vue (base `development`) for its schema description. Write `Refs #n`, never `Closes`.

Source: NOTE 2026-12-23T07:43:09Z (support-dialog-and-wizard-datasets-1223, pool cb-8). nextcloud-vue#3652 turns the setup wizard's dataset step into checkboxes (exclusive None) with one primary Load button in the footer, in Next's place, that loads every checked set. The demo-data step body in these app manifests still says "Each card has its own Load button. Pick ...": buildiq decidiq filinq hermiq humaniq integriq larpinq learniq opencatalogi openregister pipelinq planninq portaliq shillinq stackiq (dossiq has the string in l10n/source/nl.json; check whether its manifest still uses it). The `loadAction` description in nextcloud-vue `src/schemas/app-manifest-v2.schema.json` says the same.

## Start condition
Only start once nextcloud-vue#3652 is merged into development. If it is not, write `accounts/waiting/wizard-dataset-copy-1223` = `<UTC> nextcloud-vue#3652 merge` and leave. Do not touch openregister, opencatalogi, shillinq, pipelinq, integriq or portaliq while their main is red (MAIN GREEN FIRST); do those last, after their main is green.

## Change, per app (one PR per repo, non-draft when its checks pass locally)
- Replace the sentence in the demo-data step body with copy that matches the new step, e.g. "Tick the sets you want and press Load: every ticked set is loaded, each card shows its own progress. Pick \"None\" to start empty." Keep the rest of the body. Follow the repo's writing rules (no em-dashes, sentence case, je/jij in Dutch).
- Update the key in every locale the app ships, with the repo's own l10n procedure (CLAUDE.md / AGENTS.md: `l10n/source/<lang>.json` + `npm run l10n:build`, or the openregister/integriq tooling). Translate nl properly; for other locales follow the repo's parity rules (translate, never value === key without a cognate record). Remove the old key where the repo's tooling says it is now unused.
- Regenerate derived manifests where the repo has them (humaniq `src/manifest.effective.json`, shillinq `src/manifest.d.shell.json`).
- Run `npm run check:manifest`, the repo's l10n gates and prettier on touched files.
- nextcloud-vue: update the `loadAction` description in the v2 schema to the new footer Load behaviour, one PR into development.

## Hand back
Per PR: `- <UTC> wizard-dataset-copy-1223 (pool <worker>) READY <repo>#<n> demo-data step copy matches the checkbox + footer Load step`. The lane is finished when every listed app has a merged or READY PR; then create accounts/done/wizard-dataset-copy-1223. Kill processes by PID only.
