# dossiq pixel, live-dossiq-3 (run c), 2026-12-07 07:54Z-

NC 34.0.6 + PostgreSQL 16 (system PG16), php -S :8080/:8095, OpenRegister main 9b45fde8, opencatalogi development, dossiq development (24a21643 -> d31ed9f8), Zuiddrecht set (OC_PASS strong; Collectives absent), menu_structure simple, pieter nl, 1440px, --ds zuiddrecht --exempt 'banner|side-states'. Boards rebuilt locally (build.py --only; stale in preview). Case 'Verlichting fietspad Lindelaan' (2026-4873) for the case-page boards; overflow tabs open from the strip's Acties menu.

| board | user | paired / board | change | left |
|---|---|---|---|---|
| DqCaseParties | pieter | 14/18 | dossiq#8832 Toegang hides __system__; #8834 tab 'Betrokkenen', 'Betrokkene toevoegen' | Contacts not installed (SANDBOX), no advice request (data), refusal side state |
| DqCaseNotes | pieter | 10/18 | nextcloud-vue#3206 composer placeholder translated (dossiq bump pending) | no notes on the case (data); the board's card title + subtitle and the hint line are not drawn (bare notes widget) |
| DqCaseRelated | pieter | 12/22 | - | refusal side states, advice card (data) |
| DqCaseContact | pieter | 14/26 | - | no messages on this case (data), KCC call (pipelinq) |
| DqCaseHistory | pieter | 11/18 | - | installation audit log is the board's second frame; refusal state |
| DqCaseEmail | pieter | 11/16 | - | scheduled mails (data) |
| DqCaseAssistant | pieter | 6/15 | - | hermiq not installed (SANDBOX); macro wording |
| DqMyWork | pieter | 14/14 own frame | - | the rest is the board's Mijn team frame (DqMyTeam) |
| DqCloseDay | pieter | 7/7 | - | - |
| DqOrganisation | pieter | 9/12 | dossiq#8837 empty register tabs under More (strip now Overzicht/Zaken/Contactmomenten) | board wraps the strip to two rows, library folds under Meer |
| DqTenant | admin (en) | 14/18 | - | board's Waterland tenant not seeded; next-step card is data |
| DqPersonalSettings | pieter | 3/6 | nextcloud-vue#3208 view names translated | notification table empty: OPENREGISTER (notification-preferences tenant-filtered, COORDINATOR-QUEUE) |
| DqSendMessage | pieter | 2/2 | - | theme font/colour only |
| DqRequestAdditionalInfo | pieter (2026-4853) | 2/10 | - | APP RED builder-size, builders-idle: AanvullingVragenModal is text fields where the board draws item rows, party picker, capped term select, reason |
| DqLinkToCase | pieter | 2/3 | - | suggested case 2026-4837 is not readable to pieter in this set (data) |
| DqNextcloudDashboard | pieter | 0/4 | - | widgets available and enabled; pieter's dashboard layout is not seeded (data) |
| DqFilterInMenu | pieter | 8/10 | - | after a sandbox-only DB fix: OPENREGISTER (example-set views stamped Default Organisation, invisible to their owners; COORDINATOR-QUEUE) |

Fleet finding: nextcloud-vue#3207 API reads send the user's Nextcloud language as Accept-Language; before, a Dutch user with an English browser read English status names ('Received', 'In progress') on the case stage bar.
