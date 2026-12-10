# launchpad pixel pass 2026-11-29, done-launchpad (cloud, 01:08Z-)

Stack: sandbox NC 34.0.6 + MariaDB 10.11 (php -S, APCu), OR main, launchpad development + #2536, demo seed `occ launchpad:demo:load --retire-showcases` + tests/e2e/seed.sh. Board render: design-system main preview/screens/boards/LpBeheerRollen.html at 1920x1080, compared by eye with per-card element screenshots.

| board | route / state | result | fixed this run | remaining (reason) |
|---|---|---|---|---|
| LpBeheerRollen | admin, #roles-permissions | fixed (structure + card style) | launchpad#2536: four cards in the drawn order (Who may do what, Starting layout per role, Allowed widgets per group, delegated managers), 12 px cards, h2 17 px; role lines 'Custom layout · N widgets' + Edit, Add starting layout; group select + widget search + Allowed / Not allowed lines by name + Save; e2e admin-roles-board 2/2 + 55 related green | matrix rows are action ids x every group (REQ-ACT-003) vs the board's 7 labelled actions x 4 roles: SPEC vs BOARD queued; 'Dashboard administrators' (people, Revoke/Add) vs delegated groups via Nextcloud Administration privileges (27 Nov decision); board omits Add role permission / Delete rule (REQ-RFP-007 kept) |

Tip: in a fresh browser the setup wizard covers the admin page; Escape closes it (or run tests/e2e global setup first).
| LpBeheer* tab strip | admin, any tab | fixed | launchpad#2540: count pills on Announcements, Templates, Roles (rows the tab lists, decision 28 Nov) | pill is outlined (nextcloud-vue CnTab), board draws grey filled |
| LpBeheerAlgemeen | admin, General | fixed (Default settings + default-app cards) | launchpad#2541: Save per card, Launchpad as default app as its own card, board hints; REQ-ASET-008 amended (decision 28 Nov) | permission select hint not drawn; filter-usage + grid columns kept (specced); allowed websites list with Remove per row not reviewed |
| LpBeheerDelen | admin, #sharing | titles fixed | launchpad#2542: Who may share, and with whom / Order of groups / Dashboard register | Public start page card extra (specced); seed has no shares |
| LpBeheerOnderhoud | admin, #operations | order + titles fixed | launchpad#2542: drawn order Health, Prometheus, Export and import, Bulk actions, Confluence, Legacy Nextcloud widgets, Clean up | Embed usage, External image hosts, App catalogue undrawn (kept, after) |
| LpBeheerAnalyse | admin, #versioning-audit | order + title fixed | launchpad#2542: Views per dashboard first, visibility rules last | Tile clicks inside Views per dashboard (board: own card); Retention card not built -> builder item |
| LpBeheerSjablonen | admin, #templates | title fixed | launchpad#2542: 'Templates' | seed has no templates: Push changes / Ready-made reports cards not compared |
| LpBeheerNavigatie | admin, #org-navigation | title fixed | launchpad#2542: 'Organisation menu' | 'Preview for <person>' and 'Footer' cards not built -> builder item |
| LpBeheerAnalyse | admin, #versioning-audit | Retention card built | launchpad#2544: days field + bounds hint + Save, GET/PUT /api/admin/analytics/retention | opt-out switch: SPEC vs BOARD queued |
| LpBeheerNavigatie | admin, #org-navigation | Footer card built | launchpad#2548: Contact, E-mail, links, disclaimer, preview, Save (structured footer, inline) | Preview-for-person card not built; e-mail stored as the address line (schema has no e-mail key) |
| LpBeheerAlgemeen | admin, General | order fixed | launchpad#2550: Custom CSS after Allowed websites, obsolete Theming note removed, Save right-aligned | allowed websites keep an editable purpose select per row (board: purpose as text); undrawn cards (services, program tiles, office networks, group dashboards, embeds, search shortcuts) after |
