
## 2026-12-14T16:48:39Z cb-8
- @7d9a424e: tasks 1.2, 1.3, 1.4, 2.2 done (see tasks.md notes); recipient branch and main merged in. NEXT 2.1 dialog (src/dialogs/ShareLinkDialog.vue per CnKqShareCreate), 2.3 strings, close-out, PR to main. Open findings in the queue line.

## 2026-12-15T07:49:33Z cb-8
- Branch feature/keepiq-share-sender @0e15ae5 (from 15e6951), 8 commits. Task 2.1: src/dialogs/ShareLinkDialog.vue, registered as the 'share-link' modal and opened from the sidebar Sharing row. It has recipient name and e-mail, the client and its stackiq environments (only when the handover directory answers; otherwise no environment, per REQ-KSS-006), which fields go along (names only), expiry from the served defaults, the generated passphrase that is always required with phone or already-known delivery, and the note. It sends one view and shows live previews of the mail and the page (built from LinkShareMail and LinkShareAccess strings). Task 2.2: the "Wat wij wel en niet zien" block. 19 new strings in all 37 locales, test:l10n green.
- Verified: ShareLinkDialog.spec 17 and LinkShareStatusPanel.spec 8 pass. Full vitest 7750 pass, 2 fail = the inherited code-quality-promotion.spec. eslint 0 errors, stylelint clean, check:manifest and check:l10n-js clean. No PHP touched in this run, so check:strict was not run. Not rendered (no Docker).
- Open: the pipelinq contact picker. The handover contacts are portal subjects without e-mail or phone, and the board's recipient has no portal account, so this needs a new contact-person event that pipelinq answers. QUESTION queued in COORDINATOR-QUEUE. Also open: the call-now banner (needs the phone), 'Wat de link toont' (field names are only inside the encrypted snapshot), the portal invite, then 3.1 and 3.2 and the PR.

## 2026-12-15T08:28:48Z ag-7
- keepiq @9d90418: LinkShareContactsRequestedEvent (lib/Event/LinkShare), LinkShareContactsController + route linkShareContacts#index GET /api/v1/link-share-contacts?search=, test 5 OK, REQ-KSS-006 scenario. pipelinq#5261 answers it (listener, RBAC as session user).
- Next: ShareLinkDialog picker over that endpoint (debounced search, pick fills name/e-mail/phone, text fields stay as fallback when answered=false), then the call-now banner with the picked phone, 3.1/3.2, PR to main.
- 2026-12-15T08:31:24Z ag-7 @15a04bb: dialog picker built (searchLinkShareContacts store action, searchContacts/pickContact, recipientPhone in data, not sent). tasks.md 2.1 ticked. Next: call-now banner using recipientPhone (board CnKqShareSent), 2.3, 3.1/3.2, PR.
- 2026-12-15T08:34:10Z ag-7 @d092b3c: call-now banner built (sent dialog). Next: 2.3 close-out, 3.1/3.2, PR; 'Wat de link toont' needs a decision (store field names in clear?).
- 2026-12-15T08:37:22Z ag-7 PR keepiq#2256 opened (stacked on #2253). Left: 'Wat de link toont', portal invite, 3.2 archive after merge.
