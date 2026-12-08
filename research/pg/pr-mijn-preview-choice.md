mijn-pages-on-grid task 7c (REQ-MPG-006, REQ-MPG-009; board kvk/PtHomeEdit): in the edit mode of a Mijn page the editor picks "Bekijken als" an account the portal offers, and every block widget then draws that account's rows.

## What is generic
- `src/editor/mijnPreview.js`: `previewLine()` ("Bekeken als {name}, {role}", or just the name without a role), `previewRowsFor()` (a block's collection rows as text: the collection's `titleField`, else title/name/subject/label/omschrijving/id; null when the preview holds no such collection so the widget keeps its sample) and `createPreviewReader()` over `GET /api/cms/preview-accounts` and `GET /api/cms/preview` (portal passed as on the editing context; a refused read is null).
- `SiteEditMode.vue`: on a Mijn page with offered accounts, the version line carries a "Bekijken als" select (Voorbeeldinhoud + the accounts with their role) and, once chosen, "Bekeken als Fenna Roelofs, eigenaar · Elke widget toont de gegevens van Fenna Roelofs." A refused read shows "Deze pagina kan niet bekeken worden als dit account." Public pages are unchanged.
- `PageGridEditor.vue`: a `mijn<Type>` widget draws `previewRowsFor(mijnPage.preview, block)` in place of its sample while previewed; sample content otherwise, as before (no data request without an account).
- l10n keys in `l10n/source/{en,en_US,nl}.json`, `l10n:build` output.

## How KvK configures it
The portal's `previewAccounts` (portal admin), e.g. Fenna Roelofs with role `eigenaar`; the example set's residents are offered without configuration.

## Verified
`tests/mijn-preview.spec.mjs` 6/6 (in check:specs as check:mijn-preview); `npm run check:specs` green; eslint 0 errors on the changed files; stylelint clean; `npm run build` green; css/site-theme.css untouched. Not verified live: needs the server endpoint (the 7b PR, feat/mijn-preview-read) and a Nextcloud; task 8's Playwright journey covers it.

## Decisions to confirm
- The choice is a plain select in the edit mode's version line (below the bar), so the board's six bar actions stay six.
