# Design audit, Conduction style, group "our-apps"

Demo: http://localhost:8810 (container `workspace-demo-conduction-nextcloud-1`), house style conduction-new (thematiq 1.3.0-beta.2), logged in as admin. Viewport 1440x900, one phone check at 390x844 per app. Boards opened from https://identity.conduction.nl/screens with `ds=conduction`. Screenshots under `~/audit-lanes/out/conduction/<app>/`; `board-*.png` are the drawn boards for comparison.

Versions: dossiq 0.5.0-dev.0, pipelinq 0.6.0-beta.2, portaliq 0.3.0-beta.3, launchpad 1.2.0-beta.2, stackiq 0.3.0-beta.1.

## Cross-cutting findings (seen in more than one app)

These four come back in every app below; they are listed once here with their cause and only referenced per app.

| # | What is wrong | Cause | Fix belongs in |
|---|---|---|---|
| X1 | The sidebar toggle button sits over the first letters of every page title ("My work" reads "ly work", stackiq "Applications" reads "plications"). The button has an opaque white background, so it hides the text instead of just overlapping it. | `.app-navigation-toggle-wrapper { position: absolute; inset-inline-end: calc(0px - var(--app-navigation-padding)) }` from NcAppNavigation (bundled in each app's `nextcloud-vue.css`); toggle rect x 272..306, y 72..106, while `h1.cn-page-header__title` / `h1.cn-detail-page__title` starts at x 293, y 92. The Cn page header components leave no room at the top left for the toggle. | nextcloud-vue (Cn page headers: CnPageHeader, CnDetailPage, CnListPage; or NcAppNavigation toggle placement) |
| X2 | In every table the first column (title) is cramped and cut off while narrow columns waste width: pipelinq "Factuurnummering na ...", Client column collapsed to "..."; portaliq "Mijn Conducti...", "conduction-...", "default-organisati..."; dossiq case titles wrap onto two lines next to an empty Team column. | `.cn-data-table { table-layout: fixed; width: 100% }` plus `.cn-table-col--title { max-width: 200px; min-width: 120px }` in `nextcloud-vue.css`. With fixed layout every other column gets an equal share (143 px each at 1440) regardless of content. | nextcloud-vue (CnDataTable column sizing: let the title column grow, size chip and date columns to content) |
| X3 | First open shows two or three overlays at once: the "Support <app>" dialog, the "Set up <app>" wizard underneath it, and then the step tour. In stackiq the wizard lies under the support dialog (wrong stacking) and reopens on every page until dismissed. Portaliq shows support dialog, wizard and a six step tour in a row. | `cn-support-dialog` and the setup wizard (`cn-dialog`, `data-testid-modal="cn-support-dialog"`) are both mounted on first visit by the app shell; no "one overlay at a time" rule. | nextcloud-vue (shared support dialog / setup wizard sequencing), per app for the trigger order |
| X4 | All muted text (subtitles, hints, empty states, meta lines) is brand blue, so it reads like a link: "The dashboard everyone starts on...", "No events today", "Cases you open show up here". Contrast is 5.4:1 on white, so AA passes; the boards also draw muted text in a blue grey, so this is close to canon, but the same token paints every upstream app (this is the Notes "blue body text" report). | `--color-text-maxcontrast: var(--nldesign-color-text-muted)` = #4D69A4 in `thematiq/css/systems/nldesign/overrides.css` (`:root`) and `theme.css` (`body`); `--color-main-text` is #0A172F. | thematiq (conduction-new tokens: give `text-muted` a neutral or desaturated value that is clearly not the link colour #21468B) |
| X5 | The header is painted dark blue (#21468B) with an orange "New" button, while every board under the Conduction design system shows a white header with a light search field. Not wrong in itself, but it is the one place where the running instance and the canon disagree on every screen. | `#header { background: var(--nldesign-component-header-background-color, var(--nldesign-color-header-background)) }` in `thematiq/css/systems/nldesign/theme.css`. | thematiq (decide: white header per boards, or update the boards) |

## launchpad

Verdict: looks designed and follows the boards closely; score 4.

Board compared: `launchpad/LpToday` (start page), `launchpad/LpMore` (More menu), `launchpad/LpAdminGeneral` (admin settings). The start page matches LpToday in structure: title row with one More button, banner plus three tiles plus weather, "First thing today", section headings with cards. The More menu matches LpMore (dashboards left, this dashboard right, settings, "Powered by"). The admin page matches LpAdminGeneral almost one to one.

| Severity | What is wrong | Screenshot | Cause | Fix |
|---|---|---|---|---|
| major | Sidebar toggle over the title (X1); on the admin settings page the toggle floats at the top left of the content over "Launchpad administration: general". | launchpad/04-admin-settings.png | X1 | nextcloud-vue |
| minor | "First thing today" is a full width card 190 px tall holding one line of muted text; the board shows a compact "Vandaag eerst" card beside an announcement. Empty band. | launchpad/01-start.png | `.attention-widget` keeps its full grid height when empty | launchpad (collapse the widget when empty, or give the empty state a short height) |
| minor | The title subtitle is a long explanatory sentence plus "Last changed today 13:11"; the board uses the date and week only. Reads as noise on every visit. | launchpad/01-start.png | `.lp-title-widget__line` text | launchpad |
| minor | Admin settings has 13 tabs that wrap onto two rows (General ... Demo data, then Group dashboards, Detail fields, Profile fields); the board draws the same, so this is canon, but two rows of tabs are hard to scan. | launchpad/04-admin-settings.png | tab count | launchpad (group tabs or move the three field tabs into a second level) |
| minor | Muted text in blue (X4): subtitle, "Nothing needs your attention right now", "No events today", "files · this afternoon". | launchpad/01-start.png | X4 | thematiq |

Good: tiles, banner and weather card match the board pixel for pixel in composition; the More menu is tidy; the onboarding tour is one small popover, not a modal; phone layout stacks cleanly with a sensible "Put Launchpad on your home screen" card (launchpad/05-start-phone.png).

## dossiq

Verdict: close to its boards and calm; a few layout defects in lists; score 4.

Boards compared: `dossiq/DqCase` (case), `dossiq/DqCases` (all cases), `dossiq/DqNewCase` (dialog). The case page matches DqCase: title, action row below it, chips plus breadcrumb, status stepper, "What now" card with Next step, tabs, right rail with Deadline, Requester, Handling. The list matches DqCases: quick filter chips, Save view, Filter, view switcher, search with active filter chips, bulk action bar, table.

| Severity | What is wrong | Screenshot | Cause | Fix |
|---|---|---|---|---|
| major | Sidebar toggle over the title (X1) on My work, All cases and the case page. | dossiq/02-my-work.png, dossiq/04-case-detail.png | X1 | nextcloud-vue |
| major | In All cases the Case column is 190 px wide so titles wrap onto two lines ("Waar stel ik de beslistermijn / in?") and the "In progress" status pill wraps inside itself, while Type, Team (all empty) and Deadline columns are wide. The board also wraps "In behandeling" in the pill, so the pill wrap is near canon; the column balance is not. | dossiq/03-cases.png | X2 | nextcloud-vue |
| minor | "Deadlines this week" shows five grey day columns 130 px tall each saying "No deadlines": a big empty band for an empty state. | dossiq/02-my-work.png | widget renders the full week grid when empty | dossiq |
| minor | "Recent activity" lists objects by UUID: "Portal availability per day 04a70573-fad8-4744-8880-cf4368afec83 updated". | dossiq/02-my-work.png | activity label uses the object id when no title | dossiq (use a title, hide the id) |
| minor | Setup wizard step strip truncates the last step to "D..." at the dialog width (six steps in 720 px). | dossiq/01-main.png | step list has no wrap or compact mode | nextcloud-vue (setup wizard steps) |
| minor | Phone: the three header buttons (Download, Actions, New case) stack vertically and the bulk action bar shows six disabled buttons taking a full screen before the list starts. | dossiq/06-cases-phone.png | CnListPage header and bulk bar have no narrow layout | nextcloud-vue |
| minor | Muted text in blue (X4): "Cases you open show up here", "You have no open tasks", list meta lines. | dossiq/02-my-work.png | X4 | thematiq |

Good: the case page is the best screen in the group, the stepper, "What now" card and right rail read exactly like the board; the New case dialog is well structured (two columns, hints under fields, Save draft on the left); chips and buttons share one size and radius; the empty states are short sentences, not illustrations.

## pipelinq

Verdict: matches its boards in structure but the ticket list is hard to read; score 3.

Boards compared: `pipelinq/PqDashboard` (My customer contact), `pipelinq/PqTicket` (ticket). The dashboard matches PqDashboard: KPI row, "Start a contact" search, Waiting for me, Callback requests, Latest contact. The ticket page matches PqTicket: title with actions on the right, chips plus breadcrumb, "What now" card, tabs, Customer and Time limit rail.

| Severity | What is wrong | Screenshot | Cause | Fix |
|---|---|---|---|---|
| major | Tickets table: the Subject column is 201 px so every subject is cut off ("Factuurnummering na ...", "Extra opslag voor het d..."), and the Client column shows only "..." for every row, while Type, Status and Channel (one word each) get 143 px. The two columns people scan are the two that are unreadable. | pipelinq/02-tickets.png | X2 (`table-layout: fixed`, `.cn-table-col--title max-width: 200px`) | nextcloud-vue |
| major | Sidebar toggle over the title (X1) on the dashboard, tickets list and ticket page. | pipelinq/01-main.png, pipelinq/03-ticket.png | X1 | nextcloud-vue |
| minor | KPI "Waiting for me" shows 0 in dark red; red for zero reads as an alarm where nothing is wrong. The board colours the count only when it carries a warning. | pipelinq/01-main.png | KPI tone bound to the card, not to the value | pipelinq |
| minor | The tickets list first paints "0 of 0 tickets" with a spinner for several seconds before "8 of 53"; the quick filter chips already show 53. Reads as an empty list. | pipelinq/02-tickets.png (earlier capture) | list and counts load separately | pipelinq |
| minor | At 1280 px wide the six quick filter chips wrap onto three rows and the Filter and view switcher drop below them, leaving a 120 px empty band above the search field. | (seen while the viewport was 1280 wide) | chip row has no overflow menu until very narrow | nextcloud-vue (CnListPage quick filters) |
| minor | Phone: the title "My customer contact" wraps to three lines beside two stacked buttons. | pipelinq/05-dashboard-phone.png | page header keeps title and actions side by side | nextcloud-vue |
| minor | Muted text in blue (X4): "Start a contact" paragraph, "Nothing is waiting for you", KPI captions. | pipelinq/01-main.png | X4 | thematiq |

Good: the New request dialog is clear (type as four toggle buttons, BRP and KVK lookups as chips, "Open after creating" in the footer); the ticket page is calm and the Customer card is well spaced; the KPI row and the "Contact today per channel" bar look designed.

## portaliq

Verdict: the public site is calm, the admin side is not finished as a screen; score 2.

Boards compared: `portaliq/Home` (website home) and `portaliq/SignIn` (log in). The demo portal "Mijn Conduction" is a client portal, so it maps to the SignIn board rather than the municipal Home board; its hero plus login card follows the Conduction style. There is no board for the portal detail page, and the Portals list follows the shared list pattern (as `dossiq/DqCases`).

| Severity | What is wrong | Screenshot | Cause | Fix |
|---|---|---|---|---|
| blocker | The portal detail "Overzicht" tab renders the settings "Layout of contributed blocks" and "Notes under contributed blocks" as raw data tables squeezed into 160 px columns: words break per character ("pip / elin / q", "hid / den", "a / p / p"). It looks broken. | portaliq/04-portal-detail.png | the detail field renderer prints an array of objects as an HTML table inside a three column field grid | portaliq (render these as a list or move them to a tab; never a table inside a field) |
| major | First open stacks three onboarding layers: "Support Portaliq" dialog, "Set up Portaliq" wizard, then a six step tour popover. | portaliq/01-main.png, portaliq/02-dashboard.png | X3 | nextcloud-vue, portaliq |
| major | Portals table cuts off every text cell ("Mijn Conducti...", "conduction-...", "default-organisati...") while Pages, Last published and Status have room to spare; with only two rows and seven columns nothing should be cut. | portaliq/03-portals.png | X2 | nextcloud-vue |
| major | Sidebar toggle over the title (X1) on Dashboard, Portals and the portal page. | portaliq/02-dashboard.png | X1 | nextcloud-vue |
| minor | Dashboard: "Open toegangsverzoeken" is a 375 px card with one line; "Availability, las..." card title is cut off next to its "Rapport over 12 maanden" link; the widget grid mixes English and Dutch titles ("Recente inzendingen", "Traffic, last 7 days"). | portaliq/02-dashboard.png | widgets keep grid height when empty; card header has no min width for the title | portaliq |
| minor | Portal page: a 60 px empty band between the breadcrumb and the KPI row, because the Period switch is right aligned on its own row; "Not measured" is painted green for Engaged sessions and blue for the other three. | portaliq/04-portal-detail.png | period selector row; KPI tone | portaliq |
| minor | Public site: below the hero the page is an empty white band of 320 px down to the footer; the orange house style switcher square sits in the site header as if it were part of the site. | portaliq/05-public-site.png | page has only a hero; the thematiq switcher is injected into public pages | portaliq (content), thematiq (hide the switcher on public pages) |
| minor | Public site takes several seconds showing a bare "Loading..." text at the top left before the hero appears. | portaliq/05-public-site.png (first capture) | no skeleton | portaliq |

Good: the public site (hero, check list, login card, footer) is the calmest screen in the whole group and follows the Conduction style; the Portals list reuses the shared list pattern; the setup wizard with three steps is the right size.

## stackiq

Verdict: inconsistent with its boards and with the other apps; score 2.

Boards compared: `stackiq/SkDashboard` and `stackiq/SkApplications`. The dashboard board shows a title with subtitle and "Live" chip, a "Vandaag eerst" attention card, four KPI tiles with icon and caption, sync progress, and an assistant panel. The running dashboard shows four bare KPI tiles (icon, link, 0), a planned maintenance card, an info box and an object statistics table. The Applications board is a full list page (title, counts, tabs, quick filters, bulk bar, left filter panel, table with Standaarden, BBN, DPIA, Volledigheid); the running page is a different layout ("faceted catalog index").

| Severity | What is wrong | Screenshot | Cause | Fix |
|---|---|---|---|---|
| blocker | First open: the "Set up Stackiq" wizard lies under the "Support Stackiq" dialog (the wizard close button cannot be clicked, Playwright reports the support dialog intercepts pointer events), and the wizard opens again on every page until it is dismissed. | stackiq/01-main.png, stackiq/03-applications.png (first capture) | X3, plus the wizard is mounted per route | nextcloud-vue, stackiq |
| major | Applications page ignores the board: the page title is an `h2.faceted-catalog-index__title` at x 273 and is clipped behind the sidebar toggle ("plications"); the toolbar is an icon only save button, "Find duplicates" (a link into Open Register) and a tall Export button at mixed heights; the GEMMA filter panel holds five empty selects; a "Default Organisation" badge plus button floats at the bottom left over the panel. | stackiq/03-applications.png | app specific `FacetedCatalogIndex` component instead of CnListPage; X1 | stackiq (rebuild on CnListPage per `stackiq/SkApplications`) |
| major | Dashboard: heading is an `h2` with no subtitle, KPI tiles are a link and a count with no caption, and the "Beheer van Organisaties" info box repeats a paragraph that belongs in help. Nothing of SkDashboard's attention card, sync panel or assistant is there. | stackiq/02-dashboard.png | dashboard not built to the board | stackiq |
| major | Phone: the four KPI tiles stay in one row as four 65 px columns with the icons clipped to half. | stackiq/05-dashboard-phone.png | KPI row has no wrap below 600 px | stackiq |
| minor | Sidebar toggle over the title (X1) on the application page; the application page itself ("APPLICATION / Voorbeeld Zaaksysteem") uses a different header style (overline plus title, Edit and Actions right) than dossiq and pipelinq detail pages. | stackiq/04-application-detail.png | X1; own detail header | nextcloud-vue, stackiq |
| minor | Sidebar entries "Architecture" and "Reports & Compliance" link to `#` and "Reports & Complia..." is cut off at the sidebar width. | stackiq/02-dashboard.png | long labels with a chevron | stackiq |

Good: the application detail page (fields in two columns, "Show all 19 fields", Documentation and Vendor rails) is tidy and consistent with the other apps' detail cards; the sidebar grouping is clear.

## Top 5 across the group, by impact

1. Sidebar toggle hides the first letters of the page title on every list, dashboard and detail page in all five apps (X1). One fix in nextcloud-vue Cn page headers.
2. Shared table truncates the title and client columns and wastes width on chip columns (X2): pipelinq tickets, portaliq portals, dossiq cases. One fix in CnDataTable.
3. Onboarding overlays stack on first open (X3): support dialog over the setup wizard over a tour; in stackiq the wizard is unreachable and reopens per page. Sequence them in the shared shell.
4. Muted text is brand blue everywhere (X4), the same token that paints Notes body text blue. One token change in thematiq conduction-new.
5. Two screens are off canon: portaliq's portal detail prints block configuration as per character tables, and stackiq's Applications page is a different layout from `stackiq/SkApplications`.
