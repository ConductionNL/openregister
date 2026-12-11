# Tasks: example-set-access-links-and-grants

## 1. Services
- [x] 1.1 `ObjectSharingService::grant()` takes optional `expiresAt` and `sharedAt`; live callers unchanged (D-3)
- [x] 1.2 A scope that runs one call as a given user and restores the previous one in `finally` (D-2)

## 2. Parts
- [x] 2.1 `ExampleSetAccessLinks`: refusal, write through `AccessLinkService::mint()`, lost (no row or revoked), revert by deleting the row (D-1, D-5)
- [x] 2.2 `ExampleSetGrants`: refusal, write through `grant()` as `sharedBy`, folder resolved or reported (D-4), lost, revert through `IManager::deleteShare()`
- [x] 2.3 Both registered in `ExampleSetEngineKinds`; written after objects and before changes (D-6)
- [x] 2.4 `--refresh` reverts and writes both parts again, then runs the changes (D-5)

## 3. Placeholder and check
- [x] 3.1 `ExampleSetValues` resolves `{{accessLink:<key>.<field>}}` for `id`, `uuid`, `url`; the check accepts a declared key before minting and refuses an unknown one
- [x] 3.2 The check refusals of D-7, each naming the file and the row key

## 4. Tests
- [x] 4.1 PHPUnit per part: install, second install writes nothing, missing after a revoke, refresh mints a new link, remove deletes exactly the held rows
- [x] 4.2 PHPUnit: a grant whose `sharedBy` may not share is reported, the set goes on
- [x] 4.3 PHPUnit: two grants by different accounts in one refresh job leave no session behind (D-8)
- [x] 4.4 PHPUnit: the anchor never appears in the record or the report

## 5. Consumers
- [x] 5.1 portaliq Zuiddrecht fragment: Sanne's link, the change that names it on the `caseShare`, and the Juridische zaken grant by Pieter
  - On the two Zuiddrecht fragments: portaliq's `example-sets/zuiddrecht.json` mints Sanne's link on its `woo-fietspad` case and names it; dossiq's `zuiddrecht.d/67-lindelaan-access-link.json` now does the same on `woo-fietspad-besluitklaar`, the case DqCaseParties draws (dossiq#8270), and `67-lindelaan-case-grants.json` holds the Juridische zaken grant by Pieter. Live 5 Dec 2026 (lane portaliq, overflow; NC 34.0.6 on PG 16.16, OR main, dossiq 1ef78281, portaliq 770b6c2b), `occ openregister:example-set:install zuiddrecht`: two active read links by `pieter` labelled Sanne de Vries, each `caseShare` carrying its link's id, uuid and url (the url opens anonymously, 200), and the group share to Juridische zaken by Pieter, read only, with its expiry.
- [x] 5.2 Re-measure DqZaakBetrokkenen Toegang after a window with the set refreshed
  - Measured 6 Dec 2026 16:25Z (live-6): NC 34.0.6 + PostgreSQL 16.16, OpenRegister main 76c2ae3b, dossiq development c2382515, opencatalogi development; `opencatalogi:value-lists:refresh`, then `occ openregister:example-set:install zuiddrecht --password-from-env` and again with `--refresh`. As pieter on Openbare verlichting fietspad Lindelaan (2026-4853), Acties > Partijen: the Toegang card reads, as board DqCaseParties draws it, Juridische zaken "Lezen · gedeeld door Pieter Jansen op 25 nov" with pill "Tot 20 dec", and "Link voor Sanne de Vries" "Alleen lezen, zonder account · de link kan eindigen" with pill "Verloopt 20 dec" and its revoke control, both dated against the refreshed install day; the zaaktype grant reads "Lezen en wijzigen · via het zaaktype" Vast. Measured against the board card (same extractor both sides): title 17px/700, subtitle 14px/400, row titles 15px, metas 13px/400, pills 13px/600, row pitch 62 vs 60px, insets 23/67px equal. The OpenRegister half (link and grant rows after a refresh) holds. What still differs is drawn by dossiq and nextcloud-vue, handed to dossiq in COORDINATOR-QUEUE.md: row title weight 500 vs 600, group rows with a group icon where the board draws initials (WI, JZ), the board's "Stand op" history row (dossiq has it in the sidebar Toegang tab, not on this card), a "..." row menu where live draws a revoke icon, and the board's second footnote sentence.
  - 5 Dec 19:05Z (or-05, overflow): not measured against the board yet. Live on NC 34 + PostgreSQL 16 (OpenRegister main d3bbeeb3, dossiq development 09f19ea4, opencatalogi development), `occ openregister:example-set:install zuiddrecht --password-from-env --daily` run twice (the second says "Daily refresh: zuiddrecht", caseShare 1 already there, 1 found afterwards). The data half holds: on `woo-fietspad-besluitklaar` (Openbare verlichting fietspad Lindelaan) OpenRegister has Sanne's read link by pieter (`oc_openregister_access_links`, label "Sanne de Vries", expires in 14 days) and the grants read lists Juridische zaken, shared by Pieter Jansen, with an end date. Blocked on dossiq for the screen: (a) the case page offers no Parties tab (More holds only Assistant and History, for admin and pieter), so `case-access-card` with the link rows does not render; the Overview side card shows the grants only, by design; (b) `GET /apps/dossiq/api/access-links/case/{id}` answers 403 "not assigned to this case" to pieter, who is the case's owner and assignee (admin gets the link), so his Toegang card would miss the link row even where the card renders. NOTE in COORDINATOR-QUEUE.md for dossiq.
