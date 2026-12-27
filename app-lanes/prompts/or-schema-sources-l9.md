# Lane or-schema-sources-l9: boards for schema import into the design system

Repository ConductionNL/design-system (base main). Source boards: `openspec/changes/schema-import-external-sources/boards/` (OrSchemaImport.html, OrSchemaSource.html, OrAdminSchemaProviders.html) on ConductionNL/openregister branch `feature/schema-import-external-sources`; context in that change's design.md and tasks.md section L9.

## Work
Do tasks.md L9.1: fold the three boards into `screens-src/zuiddrecht/` as `.dc.html` (DqHeader import, `--sc-*` tokens), register them in `screens-src/zuiddrecht/apps/openregister.json` with `cap_*` notes naming `mod-import-standard`, run `build.py --only`, `capabilities.py --no-fetch`, `components.py`, `i18n.py extract --app openregister` and translate. Draw on the admin board what tasks.md L7.1 adds (nightly check switch, on by default; per-provider job summary). Small fix on `OrSchema.dc.html`: the "Nieuw type uit een standaardmodel" dialog becomes a link to the wizard board. Copy follows hydra `.claude/skills/writing/references/voice.md` (no em-dashes, no Title Case).

Then L9.2: a small PR on openregister branch `feature/schema-import-external-sources-l9` (from origin/main if L1 has merged, else from origin/feature/schema-import-external-sources) updating the change's screens.md and `openspec/specs/schema-import/screens.md` with the deployed board URLs.

Commits: Conventional Commits, no trailers of any kind. Own clone; kill by PID only. Follow the design-system repo's own merge rule; never merge openregister PRs yourself.

## Hand back
Append `<UTC> or-schema-sources-l9 (pool <worker>) READY design-system#<pr> openregister#<pr> (<board ids>)` to accounts/COORDINATOR-QUEUE.md, then say finished.
