# Lane mijn-conduction-data-1222: data and wiring for Mijn Conduction round 2 (BUILD, no new UI design)

Repos: ConductionNL/shillinq, pipelinq, integriq, stackiq, portaliq (base `main` each). Live: https://mijn.conduction.nl/ (portaliq site `mijn-conduction` on cloud.conduction.nl). Ruben's review of 22 Dec 2026. Boards for the UI side are drawn in lane mijn-conduction-boards-r2-1222; this lane does the data and behaviour that do not wait for those boards. One PR per item, ready as soon as green.

Hard rules: generic code named by what it does (procedures and clients are configuration); pages are manifest config over reusable widgets; any register or schema change bumps the register AND schema version in the same PR (OpenRegister skips a register whose version did not change); after READY push nothing more to that branch.

## Items
1. **Payment term per client**: Conduction's default is **14 dagen** (today the site text says "Betaaltermijn 30 dagen"). Store the term on the client (or its contract) in the app that owns invoicing (shillinq), default 14, overridable per client; the portal shows the client's own term (no hardcoded number in the site file).
2. **Contracts signable in the portal**: wire shillinq contracts to portaliq's existing signing flow (portaliq docs/operations/signing-a-document.md): on the contracts collection declare row actions `sign` ({consent:true}, fields ["consent"]), `decline` ({reason}), `viewDocument` ({documentName,mimeType,contentBase64}), with rowField/scopeClaim; shillinq records signature and evidence (SignoffDecisionService exists). A contract waiting for signature is a row the portal can list on Overzicht and under Documenten > Contracten.
3. **Contracten page loses the main menu**: on mijn.conduction.nl, Documenten > Contracten renders without the header menu (screenshot: only the Mijn Conduction lockup and nav are missing below "DOCUMENTEN / Contracten" title area; other pages keep it). Find why (page shell / route) and fix generically.
4. **Ticket types and per-type fields** (pipelinq): standard request types Bug, Storing, Vraag, App of omgeving aanvragen as configuration; per type the fields that apply: environment (from stackiq clientEnvironments of the client), app (from the environment's apps), topic for a question, app to install; each choice list includes Anders and N.v.t. Expose them so the portal's form can offer them (the form's look follows the boards later).
5. **Strip cards in the portal**: integriq syncs strippenkaarten from Jira/Tempo (StrippenkaartSync, configurations/atlassian-jira-tempo). Expose per client a collection the portal can read: card, hours bought, used, left, valid until, bookings. Scope to the signed-in client.
6. **Organisation switch**: a contact linked to several organisations can switch the active organisation in the portal (backend: list the contact's organisations, set the active one for the session; the menu UI follows the board).
7. **Account and Team as separate pages**: split the site's "Account en team" page into two routes (account: own profile, notifications, language; team: organisation people, admin only) using existing widgets; labels: user menu entry "Account".
8. **Language switch next to the bell**: move the language choice from the user menu to the header tools beside the notification icon (header tools are portal config; keep it generic).

## Verify
Per PR: touched unit tests, lint, `composer check:strict` once before push (COMPOSER_PROCESS_TIMEOUT=0); render signed in where the portal changes. Write `READY <repo>#<pr>` lines in `accounts/lastrun/mijn-conduction-data-1222`. The laptop coordinator merges, releases and deploys; never deploy to cloud.

## Rules
No AI trailers. Never rebase a pushed branch. Kill processes by PID only.

UPDATE 22 Dec 22:05 (coordinator): shillinq#4131 MERGED. One correction on item 1: Ruben said "the standard payment term at Conduction is 14 days, but we can deviate per client". So 14 must be the DEFAULT, not only data on existing customers: a customer without its own paymentTermDays reads (and invoices with) 14. Do it as the schema default with a register + schema version bump in the same PR, or as the fallback where invoices compute the due date AND where myBilling reads the field; pick one and say which. Small follow-up PR in shillinq, then the portaliq site half (no hardcoded "30 dagen").

UPDATE 23 Dec 04:15 (coordinator): shillinq#4152 MERGED (14-day default). One rule: do NOT change the app version in appinfo/info.xml in a feature PR (you set 0.6.0-beta.2). The release step sets that version when it cuts a release; a feature bump makes the next release skip a number. Schema/register version bumps stay required as before. Next: the portaliq half of item 1, then items 2 to 8.

UPDATE 23 Dec 08:20 (coordinator): portaliq#4975 MERGED. pipelinq#5535 NOT merged: its ticket fragment says version 1.31.0, but pipelinq#5526 (message archive, conduction lane) already merged ticket 1.31.0 at 07:00. Merge origin/main into #5535, set the ticket schema to 1.32.0 (one above main), check which fragment sorts last so its version wins, push, READY with head sha. Rule reminder: read main versions right before READY, not when you start.
