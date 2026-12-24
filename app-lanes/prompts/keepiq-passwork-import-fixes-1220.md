# Lane keepiq-passwork-import-fixes-1220: make the Passwork import migration-grade

Measured 20 Dec 2026 on a local Nextcloud 35 (keepiq 0.4.0-dev.20261220084501) by importing Conduction's real Passwork export (68 vaults, 197 folders, 1,185 items, 74 items with 136 custom fields, 7 tagged). Both routes import all 1,185 items in under a minute: keepiq's own "Passwork (JSON export)" importer, and the Bitwarden JSON route. The import is not yet safe for the real migration (deadline: passwork.me shuts down on 1 January 2027).

Repository: ConductionNL/keepiq, base `main`. Fix in small PRs, each with vitest/PHPUnit plus a Playwright check against SYNTHETIC fixtures shaped like the export. The shape is in the prompt of keepiq-passwork-json-import-1220. Never use real data.

## Defects, in order
1. **HIGH (both importers):** password-type custom fields (`custom[].type == "password"`, and Bitwarden `fields[].type == 1`) appear in clear on the item. keepiq can mask them (`@schema` hidden + SchemaValueView), but neither importer sets that. Both must mark those fields hidden, the detail view must show them masked with reveal and copy, and existing imported items need no data migration (this is a test instance).
2. **MEDIUM:** tags are dropped (7 items) although keepiq supports tags. The Passwork importer maps `tags[]` to keepiq tags, and the Bitwarden parser maps whatever tag or collection hint the format carries.
3. **MEDIUM (Passwork importer):** a `/` inside a folder or vault name splits it into nested folders, so 12 items landed under the wrong name. Build the tree from `path[]` / `folders[].parentId`, not from a joined string. Keep the name verbatim.
4. **MEDIUM, migration design:** every Passwork vault becomes a private folder of the importing user. Same-named vaults merge (3 pairs, 51 items), and vault permissions are lost. Add an option "import each Passwork vault as a shared vault/collection": keep same-named vaults separate (keyed by vault id, with a suffix on collision), and let the admin pick members or a group per vault in the wizard before commit. The JSON export carries no permissions. If Passwork's API (keepiq passwork-sync) can read vault members, offer to prefill from that. Spec delta first. Ask nothing of Ruben: default to one shared vault per Passwork vault, with the importer as owner.
5. **LOW:** the Passwork importer adds a redundant `folderName` field to every item that has a folder. Drop it.
6. **LOW:** empty vaults and folders are not created (1 of each). Create them.
7. **LOW (API):** the secrets list documents up to 500 per page but returns 100 even when asked for 500, and `offset` is ignored (only `page` works). Make it honour both, or document the real behaviour.
8. **LOW (UI):** the format names in the import wizard's dropdown break mid-word ("Generi c CSV"). Fix the CSS (no `word-break: break-all`).
9. **LOW (console):** non-admins get 403 on `api/setup/status` and 404 on `api/v1/site-directory`. Don't call admin-only endpoints for non-admins, and remove or route the dead call.

Release with the next keepiq beta. Finished when 1-6 are merged and released (7-9 may follow in the same run if cheap). Then create accounts/done/keepiq-passwork-import-fixes-1220. Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No trailers. Kill processes by PID only. Hand back as `READY keepiq#<pr> keepiq-passwork-import-fixes-1220`.
