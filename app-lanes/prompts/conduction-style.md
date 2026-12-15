# Lane conduction-style-<part>: fix the Conduction house style (Ruben, 15 Dec 2026)

Args: LANE, PART. Read accounts/WORKER.md and accounts/BRANCH-MODEL.md first (no AI trailers, no [skip ci], PR to main from a feature/ branch, MERGE PLEASE line).

Ruben: "fixing the conduction style" is one of tonight's three goals, after his complaint that Notes looks wrong (body text blue like a link, an avatar drawn over a word, cramped list). A design audit of the Conduction demo found that most problems come from a few rules. Read the reports first: audit/design-2026-12-15/conduction/platform.md and our-apps.md on this state branch (screenshots next to them), plus zuiddrecht/office.md when present.

Rules for every part:
- Fix at the source the report names, the smallest change that removes the cause. A theme fix must also hold in regular Nextcloud theming and in the other house styles unless it is deliberately Conduction-only (say which in the PR).
- Follow the NL Design token sets verbatim; the drawn boards at identity.conduction.nl/screens are the canon for the Conduction design system; where a board fails WCAG AA the accessible value wins.
- Verify: unit/lint of what you touched, and in thematiq `npm run test:core-apps` against your own Nextcloud stack when you can build one (accounts/WORKER.md 'No Nextcloud in this environment?'). If you cannot render, say so in the PR; the coordinator renders it on the laptop demo.
- One PR per part. Put before/after values (computed colour, contrast ratio) in the PR body.

## PART=colours (thematiq)
1. Body text and headings are brand cobalt: `--conduction-color-text-default: var(--c-blue-cobalt)` in css/tokens/conduction-new.css (around line 87), forced with !important on p and h1..h6 in css/systems/nldesign/theme.css (about lines 850-875, 913). Text must be the neutral text colour of the token set; headings may differ only as the set defines.
2. `--color-text-maxcontrast` maps to `--nldesign-color-text-muted` = #4D69A4 (systems/nldesign/overrides.css): secondary text reads as links. Use the set's neutral muted grey (AA 4.5:1).
3. Header: thematiq paints the header #21468B while every Conduction board has a white header. Follow the board unless that fails AA.
4. Viewer title bar contrast 2.0:1 (follows from 1).

## PART=rules (thematiq)
1. `a:not(...) { text-decoration: ... !important }` (theme.css about line 605, copy in element-overrides.css) underlines every anchor, including block links (people widget, file widget, recommendations, search results). Scope underlines to links in running text.
2. Notifications panel: `#notifications .notification { display:grid; grid-template-columns: 36px minmax(0,1fr) auto }` + `.notification-subject { grid-column: 2 }` (css/token-overrides/conduction-new.css) does not match the notifications app markup: one letter per line, message at 0 px. Blocker.
3. Double orange focus frame (1 px border + 2 px outline) on inputs and the whole Text editor: one focus indicator, AA-visible.
4. Global `th` background (theme.css about line 936) paints the Files table header as three blocks; NcSelect shows a second empty bordered box (textbox border rule hitting `.vs__search`).

5. (found in the Zuiddrecht pass, same shared theme.css) `.button-vue:not(.action-button) { padding: 8px 16px }` breaks icon-over-label NcButtons: sidebar tabs clipped in Tasks and Talk, Talk's conversation-type tiles overlap.
6. The global `:focus-visible` ring (theme.css + workplace-layout.css) hits `div.ProseMirror[contenteditable]`: 2 px blue lines down both sides of the Notes/Text editor, and a ring around the header logo on phone.

## PART=zuiddrecht (thematiq, Zuiddrecht set only)
Zuiddrecht tokens map navigation badges and the active entry to the red accent (`--nldesign-component-navigation-badge-background-color` in css/token-overrides/zuiddrecht.css, navigation-active-soft.css): every counter in Notes, Contacts, Tasks, Talk, Deck and Tables reads as an alert. Use the set's neutral/primary badge per its tokens. Details: audit/design-2026-12-15/zuiddrecht/office.md.

## PART=ncvue (nextcloud-vue, base development)
1. The sidebar toggle (`.app-navigation-toggle-wrapper`, absolute, opaque) covers the first letters of every page title in all apps: CnPageHeader / CnDetailPage / CnListPage start the h1 under it.
2. CnDataTable: `table-layout: fixed` plus `.cn-table-col--title { max-width: 200px }` cuts title and client columns while one-word chip columns get 143 px each. Size columns by content.
3. Onboarding overlays stack on first open (support dialog over setup wizard over tour; in stackiq the wizard is unreachable and reopens on every page): sequence them in the shared shell, one at a time, never reopen a dismissed one.

## PART=portaliq
Portal detail prints the "Layout of contributed blocks" config as one table row per character (blocker). Render it as the board shows (audit our-apps.md, portaliq section).

## PART=stackiq
The Applications page is a different layout (faceted catalog index, clipped h2, icon-only toolbar, floating org switcher) from board stackiq/SkApplications. Bring it to the board.

When your PR is open: MERGE PLEASE line, touch accounts/done/$LANE, end.

## PART=rules2 (thematiq, follow-up after #3474/#3475 were rendered on the laptop demo, 15 Dec 23:00Z)
Rendered result: audit/design-2026-12-15/render-after-3474-3475/ (files.png, notifications.png). Text colours are now right (p/h2 #0A172F, muted #4B5563). Still wrong:
1. Notifications panel (notifications.png): the message column is about 50 px wide, so "Configuration "Flow Timers" was updated" wraps every few letters; the relative time sits between icon and close button in a monospace font and takes the width. The rule from #3475 still does not match the notifications app markup: read the real DOM of the notifications app (NC 34, `.notification` and its children) and lay it out icon | subject + message (fills) | time + close, with the app's own font.
2. Files table header (files.png): Name, Size and Modified are painted as three separate light-blue blocks with gaps. One continuous header row, or no fill at all, per the set; the global `th` background rule is the cause (theme.css).
Verify by rendering if you can (accounts/WORKER.md stack steps), else say so; the coordinator re-renders on the laptop.
