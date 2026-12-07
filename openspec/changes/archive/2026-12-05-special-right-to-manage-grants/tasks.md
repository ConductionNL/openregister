# Tasks: special-right-to-manage-grants

## 1. The right
- [x] 1.1 `OrganisationSpecialRights::holdsOn()` reads a special right from the record's organisation, fail closed
- [x] 1.2 An entry is a group id, or a group narrowed to a register and schemas
- [x] 1.3 `Organisation::getDefaultAuthorization()` declares `grant_manage` with nobody holding it
- [x] 1.4 `OrganisationSpecialRights::give()` and `giveInEveryOrganisation()` for code shipped with an app

## 2. Where it is checked
- [x] 2.1 `ObjectSharingService::listGrants()`, `grant()`, `revoke()`
- [x] 2.2 `ObjectOwnershipService::setOwnerGroup()`
- [x] 2.3 A holder may not grant to itself or name its own group as the owner
- [x] 2.4 The scope, a link and an invitation stay owner and administrator only

## 3. Who assigns it
- [x] 3.1 `OrganisationController::update()` refuses a change to `grant_manage` from a member who is not the owner or an administrator

## 4. Tests
- [x] 4.1 A holder writes, lists and revokes a grant on a record it does not own
- [x] 4.2 A non-holder is refused with 403 through the sharing controller
- [x] 4.3 A holder is not admitted to the record itself, and the read side does not know the right
- [x] 4.4 An owner and an administrator behave as before
- [x] 4.5 A member may not change who holds the right

## 5. Live
- [x] 5.1 A grant written by a service account that holds the right, on a running instance (the consuming app's live pass)
  - 4 Dec 2026 (helper-dossiq-2), live: NC 34.0.6 + PostgreSQL 16, OpenRegister main 9d1dc0ba, dossiq development 6cc1efbe, opencatalogi development, the Zuiddrecht example set. dossiq's reviewer-access walk (`occ maintenance:repair`, as `dossiq-background`, which holds `grant_manage` on the private record schemas) was refused on every grant: 12 cases, 0 added, 39 refused, each 'A share cannot carry more than you may do with this object' on `documentReview` and `wooDocumentAssessment`. The sharer ceiling (rights-administration-hardening) measured a holder by its own read of the private record, which the right never gives. With the ceiling taken from the schema's rules (`GrantHolderCeiling`) and the share made in the folder account's name: 12 cases, 39 added, 0 refused; `dossiq-background` holds no share of any folder; the case handler `pieter` reads all 20 `documentReview` records of his cases through the objects API.
- [x] 5.2 `grant_manage` in the organisation editor's Special Rights tab (it is assignable through the API and `give()` only)
  - Built: a third row in `SPECIAL_RIGHTS` (`src/modals/organisation/organisationRights.js`), offered without "Everyone" because the server admits nobody through `*` under this right. Entries narrowed to a register or schemas (`{group, register?, schemas?}`) are not edited by the group picker: `splitEntries()` separates them, the table lists them under the picker in words (`narrowedEntryLabel()`), and `mergeEntries()` writes them back in front of the picked group ids, so saving the editor never drops one. Strings in en, nl and de. Verified by `organisationRights.spec.js` (the row, the split, the merge, the labels, the options per row) and `EditOrganisation.dom.golden.spec.js` (a narrowed entry survives a change of the picked groups; snapshots gain the row).
