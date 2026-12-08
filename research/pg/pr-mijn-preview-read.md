mijn-pages-on-grid task 7b (REQ-MPG-009): an editor reads a Mijn page as one of the accounts the portal offers for preview.

## What is generic
- `lib/Contribution/SubjectCollectionRows.php`: the screen's row passes (scoped read, branch, visible-from, hidden case types, user names, case type names, columns) moved out of `ContributionController`, which now delegates to it (built from its own collaborators, so its construction and tests are unchanged). The resident's list, its PDF and the preview all read through one path, so a preview can never show a row the resident's own list would not.
- `lib/Service/Cms/PreviewPage.php`: builds the subject an account's session would carry, without minting a session (no token, no jti), trust `low` as the example resident's sign-in; reads that subject's aggregate, the page, its published grid arranged for that account (`PortalPageGrids::withGrids`) and the rows of the collections the page's blocks name. Collections come back without `rowActions` / `actions` / `itemList`. No writer is injected: nothing is marked read, nothing runs. Every read writes one audit row, verb `preview` (added to `AuditTrailService::VERBS`), actor the editor's user id, target app/page/offered account, detail `{account, portal}`.
- `GET /api/cms/preview?account&app&page[&portal]` on `CmsPreviewController`: page editors only (403 before anything is looked up); an account `PreviewAccounts::find()` does not offer, an unknown one and a page that account does not get all answer the same 404. `private, no-store`. Documented in `openapi.json`.

## How KvK configures it
Nothing new: the portal's `previewAccounts` (from #4027), e.g. `[{"account": "<portalAccount id of Fenna Roelofs>", "role": "eigenaar"}]`, plus the example set's residents.

## Verified
See the log line for this PR (local PHPUnit/phpcs/phpstan where composer allowed, else the runner check).

## Not in this PR
7c: the edit mode's 'Bekijken als' choice, the 'Bekeken als {name}, {role}' line and block widgets drawing the preview rows (JS, next PR).

## Decisions to confirm
- Preview trust is `low` (the example resident's own sign-in level), so a collection with a higher `minTrust` is left out of a preview rather than shown.
