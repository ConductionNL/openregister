> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane G10: case types overview (nextcloud-vue + dossiq)
Continue from the hand-off below (written by the local agent before the move to the cloud). Local paths map to your own clones under ~/w/ (no ncv-groups worktree: check out feat/table-row-groups in its own clone); "STATE.md" means log/G10.md on this branch. Also do the small follow-up the hand-off names: let non-admins read dossiq /api/packages (titles/summaries only) so section names show for every user, with the permission check before the read.

# Hand-off G10: case types overview (Dossiq, board kvk/DqZaaktypen)

Read first: the shared brief (`BUILD-BRIEF.md` in this folder) and gap 10 in `feasibility.md` (section "DqZaaktypen").
The board source is `screens-src/kvk/DqZaaktypen.dc.html` on design-system branch `feat/kvk-screens`.

## Branches (all pushed, working trees clean)

| repo | branch | base | last commit | state |
|---|---|---|---|---|
| ConductionNL/nextcloud-vue | `feat/aggregate-list-op` | development (d7292397b1) | ac38af699e | done, tested, NO PR yet |
| ConductionNL/nextcloud-vue | `feat/table-row-groups` | development (d7292397b1) | 6aedb6e4bc | WIP: code + tests done, docs + openspec missing, NO PR yet |
| ConductionNL/dossiq | none yet | development (45d3a59324) | | not started |

No PR opened and nothing merged. No STATE.md ledger line written yet, because nothing merged.

## The data the overview reads (dossiq development, verified)

- `caseType.package` holds the id of the package that placed the case type, with `shipped: true`. `PackageWriter.php:326` stamps both. An organisation's own case type has `package: ''`.
- Steps are the `statusType` records with `caseType` = the case type id, ordered by `order`, with `name` (for example "Ontvangen", "Afspraak gepland" and so on).
- The fee is a `propertyDefinition` with `caseType` = id, `group: "Kosten"`, `propertyType: number`, `defaultValue: "85.15"`. The generator `scripts/packages/handelsregister/kvklib.py` `fee_property()` always uses group "Kosten". In handelsregister-kwaliteit the field is called `prijs` instead of `inschrijfvergoeding`, so filter on the group, not on the name.
- Deadline: `processingDeadline` (ISO duration, for example P8W). Confidentiality: `confidentiality`. Remedy: a `remedy` object `{enabled, kind, termDays, body, ...}` on the case type in the package JSON. It is NOT a declared property in `lib/Settings/dossiq_register.json` caseType, so check that OpenRegister keeps it before you build a column on it.
- Package titles and summaries: `GET /apps/dossiq/api/packages` returns `{results:[{id,title,version,summary,install,installed,valid}]}`. The endpoint is `AuthorizedAdminSetting`, so a non-admin gets 403 and the section heads fall back to the raw package id. A follow-up could open this endpoint (read only) to `NoAdminRequired`.

## What is built (generic, nothing named after KVK)

### 1. nextcloud-vue `feat/aggregate-list-op` (done)
- `aggregate.op: "list"` on a table column (`src/utils/rowAggregate.js`, `fetchRowLists` and `listLine`). It shows the `field` of every related record in `sort` order (numbers compared as numbers), joined by `separator` (default ", ").
- When `where` links to the row through exactly one `"@self.<path>"` key, every row is read in ONE list request, with that key set to the list of the rows' values and `_limit` = `aggregate.limit` (default 500). Otherwise each row is read on its own. A row with nothing reads `zeroLabel` or "—".
- CnDataTable `loadAggregates` accepts `list`. Docs: `docs/components/cn-data-table.md` and `docs/migrating-to-manifest.md` (Aggregate columns). Openspec: `openspec/changes/aggregate-list-op/`.
- Verified: `npx jest tests/utils/rowAggregateList.spec.js tests/utils/rowAggregatesBatched.spec.js tests/components/CnDataTable.spec.js` all green (7 + 7 + 50). Eslint on changed files: 0 errors. The whole-tree `npm run lint` was killed (exit 137) by a session restart, and a retry did not finish before the checkpoint. Run it once before the PR.

### 2. nextcloud-vue `feat/table-row-groups` (WIP)
- `rowGroups` prop on CnDataTable, forwarded by CnIndexPage (so manifest `config.rowGroups` works on an index page). Also added to `src/schemas/app-manifest-v2.schema.json` page config.
- Shape: `{ field, source?: {url, path?}, groups?, keyField?='id', titleField?='title', descriptionField?='description', metaTemplate?, ungroupedTitle? }`.
- The rows are sorted into sections by `field` (pure util `src/utils/rowGroupSections.js`, which reuses `groupRows`). Sections follow the order of the describing records, then groups no record describes, and rows without a value come last under `ungroupedTitle`.
- Each section opens with a head row `<tr class="cn-table-group"><td colspan>` holding: the title (inner heading tag via the `innerHeading` mixin), the description, and a meta line from `metaTemplate` (fillTemplate over the record plus `{count}`). Styles are in `src/css/table.css` (straight bars, CSS variables only).
- Grouping is switched off when `reorderable` is on.
- Verified: `npx jest tests/utils/rowGroupSections.spec.js tests/components/CnDataTable.spec.js` green (5 + 50). Eslint on changed files: 0 errors.

## Left (numbered)
1. nextcloud-vue `feat/table-row-groups`:
   - Add `openspec/changes/table-row-groups/` (proposal.md, tasks.md, specs/index-page/spec.md with the requirement "A table can show its rows in sections by a field", which the `@spec` tags already point at). Copy the format of `openspec/changes/aggregate-list-op/`.
   - Document `rowGroups` in `docs/components/cn-data-table.md` (props table) and `docs/components/cn-index-page.md`.
   - Optional: a per-section action ("Pakket bewerken" on the board) as `rowGroups.action`. It was not in the asked scope.
2. For each nextcloud-vue branch: merge origin/development in, run `npm run lint` once (`NODE_OPTIONS=--max-old-space-size=6144` helps), `gh pr create --base development`, then merge on local green with `gh pr merge --admin` (fallback `gh api -X PUT repos/ConductionNL/nextcloud-vue/pulls/<n>/merge`). Other lanes (G45, G7, G8) change CnDataTable and CnIndexPage in parallel, so expect merge conflicts in those files.
3. Find out how nextcloud-vue releases to npm (`npm view @conduction/nextcloud-vue versions`, and the release workflow on development). Once a version contains both PRs, bump dossiq's `package.json` and `package-lock.json` in its own PR.
4. dossiq: add an openspec change (for example `openspec/changes/case-types-by-package/`) and configure page `CaseTypes` in `src/manifest.json` (around line 14292; also check `menu-layout.simple.json`, which carries the same page):
   ```jsonc
   "rowGroups": { "field": "package", "source": { "url": "/apps/dossiq/api/packages" },
                  "descriptionField": "summary", "metaTemplate": "{count} case types · version {version}",
                  "ungroupedTitle": "Own case types" },
   "columns": [ "identifier", "title", "initiatorAction",
     { "key": "steps", "label": "Steps",
       "aggregate": { "schema": "statusType", "op": "list", "field": "name", "sort": "order", "where": { "caseType": "@self.id" } } },
     "processingDeadline",
     { "key": "fee", "label": "Fee", "formatter": "currency",
       "aggregate": { "schema": "propertyDefinition", "op": "max", "field": "defaultValue", "where": { "caseType": "@self.id", "group": "Kosten" } } },
     "confidentiality", ... ]
   ```
   - Any case-type property can be a column as a plain key. For deadline, `processingDeadline` with formatter `isoDuration` or `termDuration` (both are built in).
   - "Kosten" is configuration (the packages' group name), not code. If you want the group configurable per package, read it from the package instead.
   - Add Dutch l10n entries for the new labels (`l10n/nl.json`, `nl.js`): "Stappen", "Kosten", "Eigen zaaktypen", "{count} zaaktypen · versie {version}".
   - Keep the existing quickFilters and folderSidebar.
   - Verify with the KvK packages (handelsregister-inschrijving, -mutaties, -kwaliteit, bezwaar-beroep): 5 + 9 + 7 case types in three sections.
   - Then run the diff check, `COMPOSER_PROCESS_TIMEOUT=0 composer check:strict` once (manifest only, so mostly a formality) and `npm run lint`, open the PR with `--base development`, and do the `--admin` merge.
5. Append one line per merged PR to `log/G10.md`.

## Decisions
- No new cell widget. The existing column `aggregate` mechanism (#2380 batched counts) is extended with `op: "list"`, and the fee reuses the existing `op: "max"` plus the existing `currency` formatter.
- Grouping lives in CnDataTable, not as a second table per group. It is a single `<tbody>` with head rows, so column widths stay aligned across packages, and CnObjectListWidget and any other host get it too. CnIndexPage only forwards the prop.
- The group descriptions come from an app endpoint (packages are files, not OpenRegister objects), so `source.url` takes any Nextcloud path.

## Gotchas
- node_modules in the g10 clones are hardlinked copies (`cp -al`) of `~/kvk-demo/g7/nextcloud-vue/node_modules` (same lock). A fresh environment needs `npm ci`.
- `~/w/ncv-groups` is a `git worktree` of `~/w/nextcloud-vue`.
- The first jest run rebuilds `src/utils/validateManifestV2.compiled.js` (untracked or ignored, about 35 s).
- The dossiq clone defaults to `main`. Check out `development`.
- Dossiq `/api/packages` is admin-only (see above).

## CORRECTION (coordinator, 30 Nov 12:20 UTC): nextcloud-vue PRs go to MAIN
nextcloud-vue develops and releases on `main`; its `development` is 255 commits behind and never released. Any
nextcloud-vue branch of this lane that was cut from development: make a NEW branch from origin/main, cherry-pick your
feature commits onto it (not the development merges), resolve, re-run the touched tests and lint there, PR with
`--base main`. Close the old development-based PR with a comment pointing at the new one. Apps (dossiq etc.) stay on development.
