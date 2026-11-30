# KVK demo boards: can the current apps build them by configuration?

Read-only analysis, 30 November 2026. Boards: design-system `feat/kvk-screens` (PR #1271), worktree commit `0d20802be`, sources `screens-src/kvk/*.dc.html`.

Code read from fresh shallow clones under `~/kvk-demo/feasibility/`:

| repo | branch | commit |
|---|---|---|
| dossiq | development | `0af87d98` |
| pipelinq | development | `8ab52cc` |
| launchpad | development | `77d1a80` |
| buildiq (the real repo name; `openbuild` redirects) | development | `a100166` |
| thematiq | development | `765d6ca` |
| nextcloud-vue | development | `d7292397` |
| openregister | main | `bf7f5b90` |

Classes: **A** available now through configuration, **B** needs a new option on an existing widget or component, **C** needs new functionality, **D** theming only.

One caveat for everything below. "A" means the capability exists in code and a manifest, case-type or app-config key reaches it. Most A items still need someone to write that config (a manifest fragment, case-type JSON, a launchpad template, thematiq settings), and none of it was rendered on a live instance in this pass.

## Summary

### Counts per board

| board | A | B | C | D | elements |
|---|---|---|---|---|---|
| Kop | 5 | 4 | 0 | 1 | 10 |
| Zijbalk | 6 | 0 | 0 | 1 | 7 |
| AppMenu | 5 | 0 | 0 | 1 | 6 |
| Login | 4 | 1 | 1 | 2 | 8 |
| Dashboard (Nextcloud) | 6 | 1 | 2 | 1 | 10 |
| LpStart | 7 | 3 | 1 | 1 | 12 |
| LpTeamleider | 6 | 4 | 0 | 1 | 11 |
| DqWerkvoorraad | 12 | 2 | 0 | 1 | 15 |
| DqZaakEenmanszaak | 12 | 2 | 0 | 0 | 14 |
| DqZaakJaarrekening | 11 | 2 | 0 | 0 | 13 |
| DqZaaktypen | 6 | 4 | 0 | 0 | 10 |
| DqOnderneming | 11 | 2 | 2 | 0 | 15 |
| PqOnderneming | 10 | 2 | 3 | 0 | 15 |
| PqContact | 9 | 3 | 0 | 0 | 12 |
| **total** | **110** | **30** | **9** | **9** | **158** |

About 70% of what is drawn can be configured today. The case pages and the work queue are the best covered, because dossiq's case page already reads most of its shape from the case type. The organisation pages are the weakest: the data model behind them is missing, not the widgets.

### Prerequisite (configuration, not a gap)

None of the case boards render without data. On `development` today dossiq ships `handelsregister-inschrijving` (5 case types) and `handelsregister-mutaties` (9), at `dossiq/lib/Settings/packages/`. `handelsregister-kwaliteit` (P14 to P23) is not there yet. There is no `kvk` example set in openregister, dossiq or pipelinq yet; only `zuiddrecht` exists. Lanes C1 and C2 are building these.

### Top 10 gaps, ranked by demo impact

| # | gap | class | size | repo |
|---|---|---|---|---|
| 1 | **Organisation data model.** `kvkCompany` holds only kvkNumber, tradeName, legalForm, address, description, masterEntityRef, parentOrganisation, indicators (`dossiq/lib/Settings/register.d/25-brp-kvk.json:180`). Missing: officers (functionarissen) with authority and start date, UBOs (nature and size of interest), status, registration and incorporation dates, SBI, employees, statutory seat, financial year, predecessor. Branches exist only in openregister's mock `kvk` register (`openregister/lib/Settings/kvk_register.json:194`), not linked to `kvkCompany`. | C | M | openregister (kvk register), dossiq |
| 2 | **One organisation, one page in both apps.** dossiq's page reads `dossiq/kvkCompany`, pipelinq's reads `pipelinq/client` (`pipelinq/src/manifest.json:2215`). They are two records and two hand-written page definitions. `pageTemplates` exists in the v2 manifest schema but is per manifest and no app uses it. Needed: a shared organisation identity (OpenRegister's `x-openregister-registry` kvk identity is already on `kvkCompany`) plus one page definition both apps instantiate. | C | M | nextcloud-vue, dossiq, pipelinq, openregister |
| 3 | **KVK look in thematiq.** The `kvk` set (`thematiq/token-sets.json:1664`) pins primary to magenta and the header to petrol, with no `layout` block. The boards want a white header, petrol as primary-element, magenta only for the one action button, and the magenta-to-orange band ABOVE the bar. The brand stripe draws along the bottom edge of the bar only (`thematiq/css/brand-stripe.css` header comment). | D (+B for top placement) | S | thematiq |
| 4 | **Buildiq cannot add a page to dossiq.** dossiq builds its routes from the bundled manifest (`dossiq/src/main.js:335`), so a buildiq delta that adds a page (a KVK work queue, a KVK company page) has no route. pipelinq rebuilds routes from the final manifest (`pipelinq/src/main.js:349`), so it works there. | B | S | dossiq |
| 5 | **Per-case-type page layout is partial.** dossiq asks buildiq's `buildiq-page-layout` leaf for a layout per case, but only applies the task panel placement (`dossiq/src/services/servedPageLayout.js:108`). nextcloud-vue's `tabsFrom` (`CnDetailPage.vue:3160`) would let a case type pick its tabs, but dossiq does not wire it and `caseType` has no `tabs` field. | B | S | dossiq |
| 6 | **KCC call screen.** `TicketDetail` (`pipelinq/src/manifest.json:4708`) has no side column, the knowledge base widget only searches what you type, and there are no quick actions that write into dossiq (note on a case, start a case). | B | M | pipelinq, nextcloud-vue |
| 7 | **"Stap 4 van 5" and step dots.** No cell or header token shows a status's position in its case type. Needs a `steps` look on the `progress` cell (`CnCellRenderer.vue:306`) and derived `statusOrder`/`statusCount` on the case. Same token in the case header. Also a "missed" (red) step in the stages widget. | B | S | nextcloud-vue, dossiq |
| 8 | **Terms that are not start + duration.** Hrw 20 is a window around a property (company start date, one week before to one week after). The annual accounts deadline is a chain (end of financial year, adoption, 8 days, 12-month cap). The case deadline today is `startDate + processingDeadline`. Needs a term anchored on a property, plus a rule list that explains a computed date. | B | M | dossiq, openregister (calculations) |
| 9 | **Teamleider start.** Lead time per case type as a bar chart against a norm (the `chart` widget has count aggregates, not an average duration), a per-row next action in "Termijnen in gevaar", and team presence with role and status. | B | M | nextcloud-vue, launchpad |
| 10 | **Case types per package.** The index can group in a folder sidebar only (`CnIndexPage.vue:735`), not as one card per group with a header and "Pakket bewerken". Also no cell that lists related records (the steps column) and no column for the fee. | B | S-M | nextcloud-vue |

Also missing, lower impact: a merged "Vandaag eerst" feed across dossiq, calendar and pipelinq (C, M, nextcloud-vue widget); a pipelinq Nextcloud-dashboard widget for open requests and call-backs (C, S; `pipelinq/lib/Dashboard/DashboardRegistrar.php:46-51` registers none); a split login page with photo (B, S, thematiq); live figures on the login page (C; recommend static copy instead).

### Buildiq verdict

**Yes for changing the pages KVK already has, partly for new pages, no for new widget kinds.**

What exists:
- A fleet app's customisation is one shared keyed delta per instance, stored by buildiq as a hybrid Application (`buildiq/lib/Service/AppOverrideService.php:6-20`) and merged in the browser over the app's bundled manifest. dossiq and pipelinq both load it at boot for every user (`dossiq/src/main.js:294`, `pipelinq/src/main.js:384`). The merge is by id, so a delta can change, add, remove and reorder widgets, menu items, columns and tabs (`buildiq/lib/Service/ManifestDeltaMerger.php:6-15`).
- An administrator edits in the app itself: `CnBuildiqEditButton` gives Edit page, Add widget, Edit menu, Edit sidebar and a cog per widget. The dashboard, detail and index page types are edit-aware (`cnEditingBody` in `CnDetailPage.vue`, `CnIndexPage.vue:2192`, `CnDashboardPage.vue`).
- dossiq's case page already varies per case type without any buildiq: `sideColumnFrom`, `quickActionsFrom` and `primaryActionFrom` read `caseType.sideCards`, `caseType.quickActions`/`headerActions` and `caseType.primaryAction` (`dossiq/src/menu-layout.simple.json:1419-1422`), and widgets carry `visibleWhen` on `@context.caseType.<field>`. A KVK admin edits those in dossiq's own case type editor.

So what KVK can customise itself, today: the case page per case type (side cards, header buttons, primary action, next-step checklist, which panels show), the work queue (columns, tabs, filters, saved views), the sidebar menu and its counters, launchpad start pages per group, the app menu and pinned apps, login copy, and any widget's settings through the cog.

What it cannot yet:
- Add a new page in dossiq (gap 4). Workaround until fixed: menu entries and saved views that point at existing routes with a query, which is how dossiq's "My case types" works.
- Give a case type its own tab set (gap 5).
- Edit the richer keys in a form. Buildiq's Design-tab editor for a detail page covers register/schema, sidebar, tabs and widgets (`buildiq/src/components/page-editor/DetailPageEditor.vue:1-10`). `sideColumn`, `band`, `typePill`, `statusPill`, `headerActions`, `quickFilters` and cell widgets are reachable only through Raw JSON or the per-widget cog. "Without code" then means "with JSON" for those keys.
- Make a widget that does not exist (step dots, merged today feed). That is nextcloud-vue code, after which it is configurable everywhere.

Recommendation: deliver the KVK configuration as a buildiq hybrid delta per app plus case-type packages, not as edits to dossiq's bundled manifest. Then the demo itself shows the point: KVK changes it in buildiq.

## Per board

Cited paths are relative to `~/kvk-demo/feasibility/`.

### Kop (shared top bar)

| element | class | how |
|---|---|---|
| Magenta to orange band at the very top | B + D | thematiq `brand_stripe` with `--nldesign-brand-stripe-image: linear-gradient(...)`; the stripe sits on the bar's bottom edge, so it needs a "top" placement option (`thematiq/css/brand-stripe.css`, `brand_stripe_placement`) |
| White bar with hairline | D | `kvk` set `layout.header_style: workplace` and a white header token (`thematiq/css/header-workplace.css`) |
| Wordmark, divider, "KVK" over the app name | B | `CnBrandBar` draws emblem, organisation and app name (`nextcloud-vue/src/components/CnBrandBar/CnBrandBar.vue`); logo via thematiq `app_brands`. The emblem slot is square; the 88x24 wordmark needs a width option |
| App grid button | A | thematiq workplace header |
| Pinned apps (Intranet, dossiq, pipelinq, Agenda, Mail), active one tinted | A | thematiq `menu.pinned` admin default + `menu.topBarTitles` (`thematiq/lib/Service/AppMenuPins.php`, `AppMenuTopBarTitles.php`); active style is D |
| Search, "Zoek op KVK-nummer, naam of zaaknummer" | B | Nextcloud unified search works; the placeholder is not a setting |
| "Nieuwe zaak" in the bar | B | `menu.showCreateButton` exists (`thematiq/lib/Service/AppMenuSettings.php:60`); the label per app (Nieuwe zaak / Nieuw contactmoment) does not |
| Bell with orange count | A | Nextcloud notifications; orange is D |
| Contacts | A | `showContactsMenu` |
| Name and role chip | A | `js/header-user.js` with the profile role |

### Zijbalk (app sidebar)

| element | class | how |
|---|---|---|
| Magenta primary button | A | manifest menu primary action; colour D |
| Groups with captions | A | menu `type: caption`, `section` |
| Counters (Mijn werk 7, Werkvoorraad 42) | A | `menuItem.count` as filtered count object (v2 schema `menuItem.count`) |
| Active row tint and inset bar | D | |
| Mijn weergaven (pinned saved views) | A | saved views in nav (`savedViewTree`, `defaultSavedViews`) |
| Werkbord, Taken, Zaaktypen, Ondernemingen, Personen | A | existing dossiq pages (`Cases` board view, `Tasks`, `CaseTypes`, `Organisations`, `Contacts`) |
| Hulp en werkinstructies, Geavanceerd | A | nav footer, `nav.settingsLabel`; pipelinq variant (Wachtrij KCC, Kennisbank) is the same mechanism |

### AppMenu

| element | class | how |
|---|---|---|
| App tiles with a payoff line | A | thematiq `app_menu` block per set or `app_menu_config` (`thematiq/lib/Service/AppMenuService.php`), `titles`, `payoff` |
| Own names (Intranet, Werkinstructies, Besluiten) | A | `menu.titles` |
| Current app highlighted | A | |
| "KVK-systemen" external links in a new tab | A | `AppMenuExternalApp` (`{id,title,payoff,url,icon}`) |
| Drag to pin, "Appmenu instellen" footer | A | |
| Orange line icons | D | |

### Login

| element | class | how |
|---|---|---|
| Band | D | `brand-stripe-login-only.css` |
| Wordmark above a card, title and subtitle copy, footer line | A | thematiq `login` block / `login_copy` (`thematiq/lib/Service/LoginCopyService.php`), `workplace-login.css` |
| "Inloggen met je KVK-account" | A | Nextcloud OIDC or SAML app, outside the fleet |
| Password, remember me, forgotten, device login | A | Nextcloud core |
| Magenta button | D | |
| Photo panel beside the card | B | thematiq login layout option (split with image) |
| Live "1.248 nieuwe inschrijvingen today" | C | no source; use static copy |

### Dashboard (Nextcloud dashboard)

| element | class | how |
|---|---|---|
| Greeting | A | Nextcloud dashboard |
| Summary sentence with counts | C | Nextcloud has no such slot; launchpad does (below), so prefer launchpad as the start page |
| Widgets aanpassen | A | |
| Mijn werk | A | dossiq `MyOpenWorkWidget` (`dossiq/lib/Dashboard/`); urgency mark and case-type tag per item are B |
| Vragen van het KCC | C | pipelinq registers no widget for open requests or call-backs |
| Agenda, Mail, Recente bestanden | A | Nextcloud apps |
| Nieuws van KVK | A | launchpad `NewsWidget` (`launchpad/lib/Dashboard/NewsWidget.php`) |
| Card with orange top line | D | |

### LpStart (launchpad, registratiemedewerker)

Launchpad renders the shared nextcloud-vue widget catalogue (`launchpad/src/constants/widgetRegistry.js:1-45`), so every catalogue widget is available here.

| element | class | how |
|---|---|---|
| Date and greeting | A | `TitleWidget` greeting |
| Summary sentence with live counts | B | greeting with count tokens |
| Four KPI tiles | A | `stat` widget on OpenRegister counts with `@me`; the balie appointment count needs a calendar source (B, folded in) |
| Vandaag eerst (dossiq + agenda + KCC, in time order) | C | no merged feed widget |
| Mijn werkvoorraad | A | `AssignedCasesWidget` or `record-list` on dossiq cases |
| Agenda | A | `CalendarWidget` |
| Snel naar tiles | A | tiles / `quicklinks` |
| Nieuws with tag and lede | A | `NewsWidget` |
| Werkinstructies with "nieuw" | B | `WikiPagesWidget` lists pages; no new badge |
| Team with avatars and "9 aanwezig" | B | `people` widget without user status |
| Different start per role | A | launchpad admin templates per group |
| KVK card look | D | |

### LpTeamleider

| element | class | how |
|---|---|---|
| Greeting with team summary | B | as above |
| Five KPI tiles with trend line | A | `stat` with `previousField`/`deltaField` (`CnStatWidget.vue:345`) |
| Werkvoorraad per medewerker, overdue first | A | `team-workload` widget |
| Herverdelen in dossiq | A | link |
| Doorlooptijd per zaaktype against a norm | B | `chart` aggregates counts; needs an average-duration measure and a threshold colour |
| Termijnen in gevaar table | A | `object-table` on dossiq cases with deadline filter and KVK number via the requester |
| Per-row action (Signaal aan het OM, Herverdelen, Rappel sturen) | B | row action taken from the case's own next action |
| Team vandaag with role and status | B | `people` widget with Nextcloud user status and profile role |
| Agenda, Nieuws | A | |
| "Klok gepauzeerd" | A | dossiq pause fields (`pauseWaitingOn`, `waitingSince`) |
| Card look | D | |

### DqWerkvoorraad (dossiq `Cases`)

Existing page: `dossiq/src/manifest.json:298`, default profile `dossiq/src/menu-layout.simple.json:77`.

| element | class | how |
|---|---|---|
| Eyebrow, title, count line | A | `countText`, `countTextByView`, `countValues` |
| Kolommen, Exporteren, Nieuwe zaak | A | `headerButtons` |
| Tabs Open / Termijn deze week / Wacht op ondernemer / Afgesloten with counts | A | `quickFilters` with `showCount`, `viewCounts` |
| Mijn zaken / Team / Alles | A | `viewSwitch` or `queryPresets` with `@me`, `@myTeam` |
| Filters Zaaktype, Stap, Behandelaar, Kanaal | A | `quickFilters`, `relatedFieldFilters` |
| Search | A | |
| Zaak column (type + number) | A | `title` with `secondary` |
| Onderneming + KVK-nummer | A | `requester` resolved with `secondaryRefs` to `kvkCompany` |
| Stap name with dots | B | gap 7 |
| Status pill in status colour | A | `badge` with statusType `colour` (palette per status name) |
| Termijn in red/orange | A | `date` with `variantWhen` |
| "klok gepauzeerd" instead of a date | B | date cell fallback text while paused |
| Behandelaar avatar and name | A | `avatar` |
| Own rows tinted | A | `rowClass` |
| Bulk select, paging | A | |
| Orange active tab | D | |

Buildiq: yes. Columns, tabs and filters are a delta on the existing `Cases` page. A separate "Werkvoorraad Handelsregister" page would need gap 4; a saved view on `Cases` works today.

### DqZaakEenmanszaak (dossiq `CaseDetail`)

Existing page: `dossiq/src/manifest.json:3333`, default profile pills, side column and per-type keys at `menu-layout.simple.json:1419-1422`.

| element | class | how |
|---|---|---|
| Breadcrumb Werkvoorraad / company / number | A | `breadcrumb` with context crumbs |
| Type eyebrow, status pill | A | `typePill` (caseType colour), `statusPill` (statusType colour) |
| "HR-… · stap 4 van 5 · behandelaar" | B | `headerMeta` works; the step token is gap 7 |
| Company name as heading, applicant line under it | A | title template, `headerMeta` |
| Aanvulling vragen, Weigeren (Hrb 5), Inschrijving bevestigen | A | `caseType.headerActions` + `primaryAction` (`register.d/90-case-type-header-actions.json`). Note: Ruben ruled on 12 Sep that dossiq moves a case by clicking a stage, not with transition buttons; the board draws buttons. Decide which wins for KVK |
| Steps with a line per step | A | `stages` widget over `statusHistory` |
| Inschrijving card (KVK-nummer, vestigingsnummer, fee, explanation) | A | `facts` over case properties; `inschrijfvergoeding` is a shipped propertyDefinition |
| Opgave facts | A | `case-data-panel` |
| Beoordeling (Hrb 4 en 5) checklist | A | `statusType.checklist`, `nextStep` checklist |
| Documents with type chips and a draft letter | A | case files + `caseType.documentDrafts` |
| Termijn (Hrw 20 window around the start date) | B | gap 8 |
| Betrokkenen with roles | A | roles / `parties` |
| Taken | A | case tasks |
| Verloop and Notitie | A | timeline + notes |

Buildiq and case-type config: yes. Everything A is per case type through case type fields and `visibleWhen` on `@context.caseType.category`. A KVK-only tab set per case type needs gap 5.

### DqZaakJaarrekening

| element | class | how |
|---|---|---|
| Header, "Te laat" in red | A | as above; palette |
| "22 dagen te laat" line | A | `headerMeta` with a relative date |
| Herinnering, Deponering registreren, Signaal aan het OM | A | flow transitions exist (`packages/handelsregister-mutaties/flows/kvk-deponering-jaarrekening.json`) |
| Missed step in red | B | stages widget has no missed state |
| "Economisch delict, geen besluit" notice | A | `status-explainer` or banner with `visibleWhen` on the case type's remedy |
| Boekjaar en termijn facts with red values | A | `facts` with colour map; `uitersteDeponeerdatum` is a shipped property |
| Termijnberekening (BW2 394 en 210) | B | gap 8 |
| Documents incl. "nog niet ontvangen" | A | required document types |
| Gerelateerde zaken with status | A | `record-list` on `relatedCases` |
| Termijn aside | A | `countdown` |
| Betrokkenen incl. the OM | A | |
| Taken, incl. automatic follow-up on the related case | A | flow `automaticActions` |
| Verloop | A | |

### DqZaaktypen (dossiq `CaseTypes`)

Existing page: `dossiq/src/manifest.json:14292`, `menu-layout.simple.json:9245`.

| element | class | how |
|---|---|---|
| Title and intro | A | |
| Pakket importeren, Nieuw zaaktype | A | dossiq Store page / `occ dossiq:package:install`, create form |
| Four KPI tiles | A | `statRow` counts |
| One card per package with header and Pakket bewerken | B | gap 10 |
| Nr, Zaaktype, Gestart door, Termijn, Besluit en bezwaar | A | `identifier`, `title`, `initiatorAction`, `processingDeadline` formatter, `remedy` |
| Stappen (names of the statuses) | B | cell that lists related records |
| Kosten | B | column over a property default or a fee field |
| Yes/no chip for besluit | A | `badge` colour map |

### DqOnderneming (dossiq `OrganisationDetail`) and PqOnderneming (pipelinq `ClientDetail`)

Existing pages: `dossiq/src/manifest.json:17049` (schema `kvkCompany`), `pipelinq/src/manifest.json:2215` (schema `client`).

| element | dossiq | pipelinq | how |
|---|---|---|---|
| Breadcrumb | A | A | |
| Legal form pill, Actief, "ingeschreven … voortzetting van …" | A | A | `typePill` on `legalForm` exists in both; status and dates need data (row "data model") |
| KVK-nummer, hoofdvestiging, bezoekadres in the header | A | A | `headerFields` |
| Uittreksel, Wijziging doorgeven, Nieuwe zaak / Nieuw contactmoment | A | A | `headerActions` `open-form` with a preset case type |
| Tabs with counts | A | A | `tabs` with `countFrom` |
| Kerngegevens (12 facts) | A | A | `facts`; fields missing, see data model |
| Vestigingen table | A | A | `object-list` on openregister `kvk/vestiging` filtered by KVK number |
| Functionarissen table | B | B | `parties` widget with roles (`linkRoles`) is the right home; needs a table look with authority and start date |
| UBO's, restricted | C | C | no schema; access via schema authorization |
| Zaken | A | A | `record-list` (pipelinq reads dossiq through an endpoint) |
| Contactmomenten | A | A | dossiq `contactmoment`; pipelinq tickets |
| Contactpersonen | A | A | `parties` (`org-contact-persons`) |
| Signalen | B | B | notices with `visibleWhen` on related counts; no list-of-signals widget |
| Verbonden met | A | A | `object-links` / relation roles |
| Geschiedenis | A | A | timeline / audit trail |
| Data model behind all of it | C | C | gap 1 |
| One page for both apps | | C | gap 2 |

Buildiq: can rearrange both pages, but cannot make them one page, and cannot conjure the data.

### PqContact (pipelinq contact moment during a call)

| element | class | how |
|---|---|---|
| Breadcrumb | A | |
| Telefoon pill, "In gesprek 04:12" | B | status pill works; the call timer needs the CTI state (`pipelinq/lib/Controller/IncomingCallController.php`) |
| Caller recognised by phone number | A | pipelinq CTI caller lookup |
| Doorverbinden, Terugbelverzoek, Contactmoment afronden | A | `headerActions`, CTI transfer |
| Gesprek card (onderwerp, tweede onderwerp, vraag, antwoord) | A | `interaction-form` / `data` on the ticket |
| Snel toevoegen: note on a dossiq case, task for a colleague, start a dossiq request | B | gap 6 |
| Uit de kennisbank, found on the subjects | B | `kb-search` needs a query taken from a record field |
| Opvolging with owners | A | `tasks` on `crmTask` |
| Ondernemer card (verified, masked phone, BRP address) | A | `facts` with mask format |
| Onderneming card | A | `facts` over the client |
| Lopende zaken in dossiq | A | `record-list` with `endpointSource` (as `client-cases`) |
| Eerdere contactmomenten | A | `record-list` |

Buildiq: yes, once gap 6 lands; the page itself is `TicketDetail` plus a `sideColumn`, which `CnDetailPage` already supports.

## Proposed build order

1. **Data first (config, in flight).** `handelsregister-kwaliteit` package, openregister `kvk` cast, dossiq and pipelinq `kvk` example sets. Nothing renders without these.
2. **Thematiq KVK layout (gap 3).** One set change plus the top band option. Every board changes at once; best value per hour.
3. **Configuration pass, delivered as buildiq deltas.** Sidebar and counters, app menu and pins, login copy, the work queue columns, tabs and filters, the case page per case type (side cards, header actions, primary action, checklist), the two launchpad templates per group. All class A. Shipping it as a buildiq hybrid delta keeps it in KVK's hands.
4. **Organisation model and one shared page (gaps 1 and 2).** The weakest boards and the ones Ruben's own rule (identical in both apps) applies to.
5. **Small nextcloud-vue options (gaps 7, 10, plus the paused text, missed step, wordmark width, kb query from a field).** S each, all reusable fleet-wide.
6. **Buildiq reach in dossiq (gaps 4 and 5).** Route rebuild and `tabsFrom` with a `caseType.tabs` field. This is what makes "KVK builds its own pages" true for dossiq.
7. **KCC call screen (gap 6).**
8. **Teamleider and today feed (gap 9, merged feed).**
9. **Nice to have.** Split login page, a pipelinq dashboard widget, live login figures (recommend dropping these).

Open decision for Ruben: the boards draw transition buttons on the case page, while dossiq removed them in favour of clicking a stage (12 Sep). Keep the stages for KVK, or show the buttons through `caseType.headerActions`?
