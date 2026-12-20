# Lane keepiq-passwork-json-import-1220: import a Passwork JSON export into keepiq (fallback route)

Ruben, 20 Dec 2026: the old passwork.me cloud shuts down on 1 January 2027 and has no API. The main route is Passwork's new cloud plus keepiq's merged API sync (passwork-sync). This lane builds the fallback, a browser-side importer for Passwork's **JSON export**, so the passwords reach keepiq even if the new cloud is a dead end. Deadline: merged and released before 30 Dec.

Repository: ConductionNL/keepiq, base `main`. Existing importers to follow: `src/import/parsers/{bitwarden,csv,cxf,keepassXml,ncPasswords}.js`, `src/dialogs/ImportWizardDialog.vue`, `lib/Service/ImportService.php`, `docs/importing.md`, spec `secret-import`. Everything stays end-to-end encrypted in the browser, as the other parsers do.

## The real export format (measured on Conduction's own export on 20 Dec; structure only, the file never leaves the laptop)
```
{ "vaults":   [ { "id", "name", "folders"?: [ { "id", "name", "parentId": str|null, "lvl": int } ] } ],
  "passwords":[ { "id", "vaultId", "vaultName", "folderId"?, "folderName"?,
                  "path"?: [ { "id", "name", "parentId": str|null } ],
                  "tags"?: [str],
                  "fields": { "name", "password", "login"?, "url"?, "note"?,
                              "custom"?: [ { "name", "type": "text"|"password", "value" } ] } } ] }
```
Counts: 68 vaults (18 with folders), 197 folders (up to 3 levels deep), 1,185 passwords. 432 sit at the vault root (no folderId/path), 74 have custom fields (136 fields: 70 text, 66 password), 7 have tags. Every password is plaintext in the file (the export decrypts them), and there is no TOTP field type in this export. Build synthetic fixtures with exactly this shape, never real values.

## Do
1. Use the format above (also check Passwork's docs for other variants: CSV, or a TOTP custom type) from Passwork's docs (passwork.pro user guides "Export data": JSON keeps the vault and folder structure; CSV is flat; attachments are not included). Find any public sample or schema. If none is documented, write the parser defensively: unknown fields are kept as custom fields, never dropped. Write `src/import/parsers/passworkJson.js` plus a CSV variant if it is cheap.
2. Mapping: vault → keepiq vault or collection, folder tree → folders, item name/login/password/url/description/tags/custom fields/TOTP → keepiq fields. An item that had attachments gets a note "attachment not included in the Passwork export".
3. Wire it into ImportWizardDialog as "Passwork (JSON export)". Add a spec delta on secret-import, vitest with synthetic fixtures (no real data), Playwright for the wizard path, and a docs section.
4. Release it with the next keepiq beta.

Finished when merged and released. Then create accounts/done/keepiq-passwork-json-import-1220. Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No Co-Authored-By, Signed-off-by or Assisted-by trailers. Kill processes by PID only. Hand back as `READY keepiq#<pr> keepiq-passwork-json-import-1220`.
