# Design audit, Conduction style, group "platform"

Instance: http://localhost:8810 (house style conduction-new, thematiq 1.3.0-beta.2, Nextcloud 34). Viewport 1440x900, phone check at 390x844. Logged in as admin. Screenshots under `~/audit-lanes/out/conduction/<app>/`.

Not done: the phone check of personal settings. The demo container stopped answering (connection refused, Docker API 500) during the last pass and the brief forbids restarting it. Every other screen was captured before that.

## The one cause behind most of it

Three thematiq rules explain the majority of the findings below. Fix them once and most apps improve at the same time.

1. **Body text is the brand blue.** `css/tokens/conduction-new.css` line 87: `--conduction-color-text-default: var(--c-blue-cobalt)` (#21468B, which is also `--conduction-color-brand-primary`). `--nldesign-color-text` inherits it, and `systems/nldesign/theme.css` applies it with `!important` to every `p:not(.cn-look-board *)` (line 913) and every `h1..h6:not(.cn-look-board *)` (lines 850 to 875). So paragraphs and headings in the Text editor, sidebar titles, dialog titles, settings section titles and widget copy are all painted in the link colour, while `--color-main-text` itself is the correct #0A172F. This is the "editor text is blue as if it were a link" Ruben saw in Notes.
2. **Secondary text is a second blue.** `--conduction-color-text-muted: var(--c-cobalt-400)` (#4D69A4) feeds `--color-text-maxcontrast` (`systems/nldesign/overrides.css` line 97). Every file size, extension, timestamp, description and empty state line reads as a link. Contrast is 4.83:1 on the page background, so it passes AA, but it removes the difference between text and links.
3. **Every anchor is underlined.** `systems/nldesign/theme.css` line 605: `a:not(...button-ish...) { text-decoration: var(--nldesign-component-link-text-decoration) !important }` with the default `underline`. Block links (file rows in the dashboard widget, people cards, search results, recommendations) are underlined including their subtitle lines, and the apps' own `text-decoration: none` loses to the `!important`.

Add to that an orange focus ring (`--nldesign-color-focus` = rgba(198,78,11,.5), textbox border on focus = #C64E0B) that paints a double orange frame around any focused input and around the whole Text editor.

## Dashboard (Launchpad home, the default app) and the Nextcloud Dashboard

**Verdict:** Launchpad home looks designed and calm at a glance, but half the text is in link blue and the walkthrough gets in the way. Score 3. The Nextcloud Dashboard is one centred widget with every line underlined. Score 2.

| Severity | What is wrong | Screenshot | Cause | Fix belongs to |
|---|---|---|---|---|
| major | The walkthrough (5 steps) cannot be dismissed with its X; it comes back on the next action, and when its anchor disappears it jumps to the centre of the screen, covering the More menu. | dashboard/01-launchpad-home.png, dashboard/04-launchpad-more-menu.png, dashboard/03-launchpad-home-bottom.png | Launchpad tour component; the dismissed state is not persisted (or is reset per step) | launchpad |
| major | Page description, section subtitles, widget copy ("Nothing needs your attention", "No events today", "files · this afternoon") are blue (#4D69A4) and read as links. | dashboard/01-launchpad-home.png | `--color-text-maxcontrast` = cobalt-400, see cause 2 | thematiq theme |
| major | In "Find a colleague" the name, job title, department and e-mail are all underlined blue links, four underlined lines per person. | dashboard/03-launchpad-home-bottom.png | `a:not(...) { text-decoration: ... !important }` in thematiq `systems/nldesign/theme.css` line 605 beats `.cn-people-widget__link { text-decoration: none }` | thematiq theme (exclude block links / `.cn-*` widgets), or add the widget class to the `:not()` list |
| minor | "First thing today" widget is a 1380 x 190 box with one line of text; "Calendar today" has 300 px of empty band under "No events today". Empty bands, not empty states. | dashboard/01-launchpad-home.png | Widget min-height in launchpad widget CSS | launchpad |
| minor | The three logo tiles (Conduction, Sendent, Nextcloud) have no label or hover state; they look decorative, not like links. | dashboard/01-launchpad-home.png | Launchpad link widget | launchpad |
| minor | Nextcloud Dashboard: a single 320 px widget centred in 1440 px, every file name and "Last updated" line underlined in blue, the "Edit widgets" dialog title in brand blue. | dashboard/05-nc-dashboard.png, dashboard/06-nc-dashboard-customize.png | cause 3 (links), cause 1 (h2) | thematiq theme |
| minor | Phone: the apps-menu button and the search icon sit so close that they read as one glyph. | dashboard/07-phone-launchpad.png | thematiq `header-workplace.css` compact header | thematiq theme |

**Good:** Header, banner widget, section rhythm and the "Pick up where you left off" rows are tidy; the More menu is a clean two-column panel; the phone layout stacks cleanly with no horizontal scroll (scrollWidth = 390).

## Files

**Verdict:** The list works and is readable, but the theme paints the table header as separate blocks, secondary cells in link blue and underlines everything in the recommendation strip. Score 3.

| Severity | What is wrong | Screenshot | Cause | Fix belongs to |
|---|---|---|---|---|
| major | The column header is painted as three separate blue blocks (Name / Size / Modified) with white gaps between them. | files/01-files-list.png | `th:not(.cn-look-board *) { background-color: var(--nldesign-component-table-header-background-color) !important }` in thematiq `systems/nldesign/theme.css` line 936; the Files list uses flex `th` cells with margins, so a per-cell background shows gaps. Upstream keeps the `thead` transparent. | thematiq theme (scope the th background out of `.files-list`) |
| major | Size column, file extensions, "7 hours ago" and the sidebar subtitle are blue. In a dense list the sizes look clickable. | files/01-files-list.png | `.files-list td { color: var(--color-text-maxcontrast) }` (upstream) + cause 2 | thematiq theme |
| major | Recommendation strip: name and "Last updated" are both underlined blue, six underlines in a row. | files/01-files-list.png | cause 3 | thematiq theme |
| major | Sidebar title "Documents", the subtitle line and the section headings "Internal shares / External shares / Additional shares" are brand blue; the share search field sits inside a second bordered box (double frame). | files/02-files-sharing-sidebar.png | h2/h3 rules (cause 1); `.vs__dropdown-toggle` gets `border: 1px solid #4D69A4` plus box-shadow from thematiq textbox rules while NcSelect draws its own frame | thematiq theme |
| major | Viewer: the file name in the dark viewer bar is brand blue on near-black, 2.0:1, fails AA. | files/04-files-viewer-image.png | `h2:not(.cn-look-board *) { color: ... !important }` (cause 1) hits the viewer header | thematiq theme |
| minor | The list footer row (file count, total size) is cut off at the bottom of the frame and a stray 44 px box is visible bottom-left. | files/01-files-list.png, files/05-files-new-menu.png | `.files-list` card border + height from thematiq `workplace-layout.css` (`#app-content-vue .files-list { border: 1px solid var(--color-border) !important }`) versus the sticky footer | thematiq theme |
| minor | Sidebar tabs look like boxed browser tabs (border on each, 1 px gaps), heavier than the rest of the UI. | files/02-files-sharing-sidebar.png | thematiq nldesign tab styling on `.app-sidebar-tabs__tab` | thematiq theme |
| minor | Phone: the Readme header text is clipped mid-line ("up at the top" cut) and the recommendation strip pushes the list below the fold. | files/07-phone-files.png | upstream Files folder header | upstream Nextcloud |

**Good:** Empty state (Favorites) is centred and calm; the New menu is well grouped; the row hover and selection bands are subtle; row height and icon sizes are consistent.

## Office (Nextcloud "office" overview app 1.0.0) and the Text editor

**Verdict:** The overview is fine; opening a document is where the theme does the most damage: all body text blue, an orange frame around the page. Score 2.

| Severity | What is wrong | Screenshot | Cause | Fix belongs to |
|---|---|---|---|---|
| blocker | Every paragraph and list item in the editor is brand blue (#21468B) and every heading too; the whole document looks like one big link. Text's own `div.ProseMirror p { color: var(--color-main-text) }` loses. | office/02-office-open-document.png | `p:not(.cn-look-board *) { color: var(--nldesign-component-paragraph-color) !important }` thematiq `systems/nldesign/theme.css` line 913, with `--nldesign-color-text` = cobalt (cause 1) | thematiq theme |
| major | A 2 px orange frame is drawn around the whole document area while editing (the focus ring applied to a contenteditable that fills the page). | office/02-office-open-document.png | thematiq focus ring: `--nldesign-color-focus` rgba(198,78,11,.5), accent #C64E0B | thematiq theme |
| minor | The editor toolbar is stretched over the full 1025 px modal width with the buttons spread out (`justify-content: flex-end`, gaps of 50 px), while the page itself is 770 px. | office/02-office-open-document.png | upstream Text menubar + thematiq button sizing | upstream Text, thematiq |
| minor | Template cards show the preview cropped: a 256x256 preview in a 101x200 card with `object-fit: cover`, so the thumbnails start mid-word ("r info using this documen"). | office/01-office-overview.png | upstream office app `.template-card__image` | upstream Nextcloud office |
| minor | "Recent Text document" is awkward copy and the heading is blue. | office/01-office-overview.png | upstream wording; cause 1 | upstream, thematiq |
| minor | Phone: the office page rendered only "No office suite installed" with nothing else; captured while the container was failing, so treat as unverified. | office/03-phone-office.png | unknown | retest |

**Good:** The create strip with its soft blue gradient and the All / Mine / Shared filter look intentional; the recent list rows are evenly spaced.

## Header: app menu, user menu, unified search, notifications

**Verdict:** The header bar itself is the best styled part of the instance; the notification panel is broken. Score 2 because of the notifications.

| Severity | What is wrong | Screenshot | Cause | Fix belongs to |
|---|---|---|---|---|
| blocker | Notifications panel: the subject is rendered one letter per line ("D o s s i q b a c k g r o u n d ..."), the message is 0 px wide, the time sits top right next to the close icon, the app icon floats alone halfway down. Unusable. | header/03-notifications.png | thematiq `css/token-overrides/conduction-new.css`: `#notifications .notification { display: grid; grid-template-columns: 36px minmax(0,1fr) auto }` and `.notification-subject { grid-column: 2 }`. The real markup puts `.notification-heading` (time + close) first, then `.notification-subject`, then `.notification-message` (grid-column auto); the result is a 36 / 86 / 170 px grid and a 34 px subject cell. | thematiq theme (remove or rewrite the override for the notifications app markup) |
| major | Unified search: the input has a 1 px orange border plus a 2 px orange outline (double orange frame) on focus, with the label floating over it; result rows are underlined blue, two lines each. | header/04-search-open.png, header/05-search-results.png | thematiq textbox focus: `--nldesign-component-textbox-border-color` + `--nldesign-color-focus` orange; cause 3 for links | thematiq theme |
| major | App menu walkthrough (7 steps) opens automatically the first time and covers the menu; its text is blue. | header/01-app-menu.png | thematiq app-menu walkthrough | thematiq |
| minor | User menu: "Replay walkthrough" has no icon and is indented differently from the other rows. | header/02-user-menu.png | thematiq menu entry | thematiq |
| minor | Unified search modal has an empty 40 px band at the bottom and "Unified search" title in blue. | header/04-search-open.png | upstream modal footer; cause 1 | upstream, thematiq |

**Good:** The dark blue bar with the hex pattern, the orange New button, the hex avatar and the wide search field are consistent on every page and on the phone; the app menu grid (4 columns, 720 px, Create section, Menu settings) is clean once the tour is gone (header/06-app-menu-clean.png); the user menu is a tidy list.

## Personal settings

**Verdict:** Readable and in line with the rest, but the theme paints headings, help text and selects. Score 3.

| Severity | What is wrong | Screenshot | Cause | Fix belongs to |
|---|---|---|---|---|
| major | Language, Locale, First day of week and Timezone selects show a second empty bordered box inside the select ("English (US) [     ] v"). | settings/01-personal-info.png | thematiq textbox rule `input[type="text"], input[type="search"], ... { border-color: ... !important }` in `systems/nldesign/theme.css` also hits NcSelect's internal `.vs__search` input | thematiq theme |
| major | All section titles (Profile picture, Full name, Password, Two-Factor Authentication, Passwordless Authentication, Appearance and accessibility settings) are brand blue; help lines ("Primary email for password reset", "Enter your date of birth") are the second blue. Nothing on the page is plain text except input values. | settings/01-personal-info.png, settings/04-security.png, settings/03-appearance.png | causes 1 and 2 | thematiq theme |
| minor | Personal info: 100 px empty gap between Full name and Email, 90 px between Email and Location; the grid breathes unevenly. | settings/01-personal-info.png | upstream settings grid | upstream Nextcloud |
| minor | Security: the Password form sits on the page background while the next sections are white cards; the first card starts with a 40 px empty band. | settings/04-security.png | upstream section markup + thematiq card painting | upstream, thematiq |
| minor | Appearance: the explanatory paragraph is blue with four underlined links inside it, so the links and the text are the same colour. | settings/03-appearance.png | cause 1 + cause 3 | thematiq theme |

**Good:** Navigation (Personal / Administration groups, active rail), card radius and spacing, button sizes and the toggle are consistent with Files and Launchpad. Phone check not done (instance down).

## Top 5 across the group, by impact

1. **Body text and headings are the brand blue everywhere** (thematiq `tokens/conduction-new.css` line 87 `--conduction-color-text-default: var(--c-blue-cobalt)` plus the `p` and `h1..h6 !important` rules in `systems/nldesign/theme.css`). Blocker in the Text editor, major on every other screen. One token change plus dropping the `!important` element rules fixes Notes, Text, settings, sidebars and dialogs at once.
2. **Notifications panel renders one letter per line** (thematiq `token-overrides/conduction-new.css` `#notifications .notification` grid override). Blocker; the panel is unusable with 73 notifications.
3. **Every link underlined, including block links and their subtitle lines** (`a:not(...) { text-decoration: ... !important }`, theme.css line 605). Dashboard widgets, recommendations, search results and people cards all show stacked underlines.
4. **Secondary text uses a second link-like blue** (`--color-text-maxcontrast` = #4D69A4). File sizes, dates, descriptions and empty states all read as links; passes AA but kills the text hierarchy.
5. **Orange double focus frame on inputs and around the whole Text editor** (thematiq focus tokens, accent #C64E0B). Loud, and the editor frame draws a 2 px orange box around the page while typing. Close behind: the Files table header painted as three separate blocks by the global `th` background rule.
