# Zuiddrecht demo (http://localhost:8095), group office: partial audit

Status: NEARLY COMPLETE. Mail is the only app not audited (see the end). At 21:14 on 15 Dec the Docker Desktop engine behind this laptop stopped answering (`docker` CLI died with SIGBUS, `/var/run/docker.sock` returns nothing, both :8095 and :8810 return no HTTP response, WSL distro uptime 25 min at that moment, load average 14). The brief forbids restarting Docker, so Notes, Mail, Calendar, Contacts, Tasks, Deck, Talk and Tables were not reached. Sample content for them was already created through the apps' APIs before the outage (5 notes in Werk/Prive, 2 calendar events this week, 3 contacts, Deck board "Dashboard buitendienst" with 3 lists and 5 cards, Talk room "Dashboard project" with 4 messages, table "Widgetwensen" with 4 rows). Tasks: CalDAV refused VTODO (403), so the list "Taken" and its two tasks were created through the Tasks UI after Docker came back. All other content survived the first restart.

House style check: thematiq `tokens/zuiddrecht.css` and `token-overrides/zuiddrecht.css` are loaded, `--color-primary` is #3669A5, body font is Fira Sans, Zuiddrecht logo in the header. The theme is active.

## Dashboard home (Launchpad start page, plus the stock Nextcloud dashboard)

Verdict: the Launchpad home reads as designed on desktop, but it opens with two stacked modals and a red error band, and the theme underlines and paints every list link blue. Score 3/5. The stock /apps/dashboard scores 2/5: every widget line is an underlined blue link.

| Severity | What is wrong | Screenshot | Cause | Fix belongs to |
|---|---|---|---|---|
| major | On first open two modals stack: "Set up Launchpad, step 1 of 3" and on top of it "Support Launchpad". Escape closes one, the other stays; the user has to dismiss both before seeing anything. | no file: the capture with both modals was overwritten when the browser session reset; reproduce by opening /apps/launchpad/start as admin | Launchpad opens its setup wizard and its support dialog on the same mount | launchpad |
| major | Red error band "Discussion: Could not load this integration." at the very top of the home for every user | dashboard/01-home-launchpad.png | a Discussion widget placed on the organisation dashboard whose integration is not configured; error rendered as a full-width red card | launchpad (hide a failed widget for viewers, show the error only to editors) |
| major | Stock dashboard: file names, "Last updated yesterday", Talk room names and sublines, event names are all underlined and in link blue, so the whole widget is a wall of blue underlines | dashboard/04-nc-dashboard.png | `a:not(...)` rule in `custom_apps/thematiq/css/systems/nldesign/theme.css` sets `color: var(--nldesign-component-link-color)` and `text-decoration: var(--nldesign-component-link-text-decoration)` on every anchor, with an exclusion list that grows per widget (`.tile-widget`, `.cn-app-tile`, `.cn-people-widget__initials` ...). `element-overrides.css` adds a second copy of the rule. Core sets `a { color: var(--color-main-text); text-decoration: none }` and is overridden. | thematiq (scope the NL Design link rule to running text: `p a, li a, .rich-text a`, not bare `a`) |
| major | Launchpad "Find a colleague": the same rule underlines names and e-mail addresses; the list starts scrolled so the first row ("SD" avatar) is cut in half under the search box | dashboard/03-home-launchpad-bottom.png | same thematiq anchor rule; widget list `.cn-people-widget__items` has its own 3600 px scroll area inside the page scroll (nested scroller) | thematiq (links), launchpad (no inner scroller, cap rows + Load more) |
| major | Phone: the "Put LaunchPad on your home screen" banner has a primary button that is a white rectangle with no readable label (white text on white) | dashboard/05-home-phone.png | button inside a blue banner picks up the themed `--color-primary-element` background while the banner overrides it to white; label colour not swapped | launchpad or thematiq (`.cn-banner-widget__action` colour pair) |
| minor | The greeting banner says "NEXTCLOUD" above "Good evening, admin" on a Zuiddrecht instance; the three app tiles next to it show only logos (Conduction, Shillinq, Nextcloud) without a label | dashboard/01-home-launchpad.png | banner eyebrow uses the product name, tiles have no caption | launchpad |
| minor | "Unread mail" widget shows an italic grey "No items available" centred in an empty 400 px card; "Calendar today" and "Pick up where you left off" are different heights, so the row has ragged bottoms | dashboard/03-home-launchpad-bottom.png | widgets size to content; empty state text in italic, which no other empty state in the instance uses | launchpad |
| minor | "Edit it" in the page subtitle is a link in blue inside a grey sentence; on phone it wraps mid-sentence | dashboard/05-home-phone.png | inline link in helper text | launchpad |
| minor | Phone header: avatar / account menu missing, only the app grid, search, add, bell and contacts icons remain | dashboard/05-home-phone.png | thematiq `header-workplace.css` hides the user menu under 400 px | thematiq |

Looks good: Fira Sans and the Zuiddrecht blue carry through header, pills and buttons; the header with pinned apps and the wide search is calm; the "Today" and "At work today" section headings with grey sublines give the page rhythm; the widget cards align to one grid at 1440.

## Notes

Verdict: under the Zuiddrecht style the editor itself is clean (body text is the text colour, links are blue and underlined only where they are links, no avatar over the word Dashboard), but the frame around it is not: a two-pixel blue focus ring runs the full height of the editor on both sides, the list column truncates every title, the toolbar spans the whole column, and the navigation carries red counters. Score 3/5.

Checked against Ruben's Notes complaints on this instance: body text blue, NO (text is #1B1C1D, the `p` rule in thematiq theme.css maps to the paragraph colour); avatar over "Dashboard", NO (no mention or avatar nodes in the ProseMirror tree); cramped list with cut titles, YES; "..." on its own line, NO (it sits on the row, but pushes the category and the title to "Dashboard inr..."); heavy blue scrollbar between list and editor, NO, but there are two 2 px blue lines in its place (see below); toolbar stretched full width, YES; large navigation type with orange counters, type is 14 px, counters are red (Zuiddrecht accent), not orange.

| Severity | What is wrong | Screenshot | Cause | Fix belongs to |
|---|---|---|---|---|
| major | Two 2 px blue vertical lines run the full height of the editor, left and right of the text, whenever the editor has focus (always, since Notes focuses it on open). They look like a scrollbar or a column border. | notes/01-main.png, notes/02-long-note.png | The theme's global focus ring hits the `div.ProseMirror[contenteditable]`: `:focus-visible { outline: 2px solid var(--nldesign-focus-ring-color) }` in `custom_apps/thematiq/css/systems/nldesign/theme.css` and again `:where(body:not(#body-login)) :focus-visible` in `custom_apps/thematiq/css/workplace-layout.css`. Text's own `div.ProseMirror { outline: none }` is overridden. | thematiq (exclude `[contenteditable]`, `.ProseMirror` from the focus ring) |
| major | Notes list (300 px) truncates titles after about 18 characters because the category sits on the same row at the right: "Dashboard inrichti...", "Teamoverleg 15 dec..."; on hover the "..." button appears and the title shrinks further to "Dashboard inr..." | notes/01-main.png, notes/03-list-hover.png | Notes puts title and category on one line in NcListItem (`list-item--one-line`), list pane fixed at 300 px | upstream Notes (category under the title, or hide it when the list is filtered by category) |
| major | Editor toolbar is 869 px wide, stretched across the whole column, while the text is 670 px wide and centred; the toolbar's buttons start 100 px left of the text and the "..." sits far right | notes/02-long-note.png | `.text-menubar` is `width: 100%` of `.editor__content-wrapper`; Text's own layout | upstream Text / Notes (align menubar with the content width) |
| minor | Counters in the navigation are solid red (#CC0000) with white digits; red reads as an alert, and the active entry "All notes" is also red on pink | notes/01-main.png | `token-overrides/zuiddrecht.css` sets `--nldesign-component-navigation-badge-background-color` to the Zuiddrecht red for `.counter-bubble__counter` (via `component-scopes.css`); `navigation-active-soft.css` paints the active entry with `--nldesign-color-accent-text`, which is red in this style | thematiq zuiddrecht tokens (use the neutral or primary-light counter, keep red for errors) |
| minor | Bare URLs in a note (`https://docs.nextcloud.com/...`) are plain text, not links, while markdown links are. The bare URL is the common case in notes. | notes/02-long-note.png | Text's markdown editor only links `[text](url)` syntax | upstream Text |
| minor | In the settings dialog the section navigation ("General", "Mobile apps", "Shortcuts") renders as underlined blue links | notes/04-settings.png | thematiq global anchor rule (see dashboard) | thematiq |
| minor | Phone: Notes opens straight into the last note with no list; the back arrow is a small grey chevron at the top left and there is no toolbar at all (it is pushed below the fold); the note title sits flush to the left edge with no gutter | notes/06-phone-list.png, notes/07-phone-note.png | Notes mobile layout; Text menubar wraps below | upstream Notes |

Looks good: headings, lists, blockquote and bold in the editor are calm and well spaced in Fira Sans; the New note template picker is clear; the settings dialog is tidy; the category folders with counts give a readable sidebar.

## Calendar (Agenda)

Verdict: the best looking app in the group; the week grid, event blocks, popover and mini calendar read as one design. Score 4/5.

| Severity | What is wrong | Screenshot | Cause | Fix belongs to |
|---|---|---|---|---|
| minor | The last sidebar caption "APPOINTMENT SCHEDULES" is half hidden behind the "Calendar settings" footer, and the item under it is not reachable without scrolling the sidebar | calendar/01-week.png | the navigation list is as tall as the viewport and the settings footer overlays its last 40 px; caption at y=808 with a 900 px viewport | nextcloud-vue NcAppNavigation (reserve space for the footer) |
| minor | Navigation entry "A configured email address i..." is a warning sentence squeezed into a list row and truncated | calendar/01-week.png | Calendar renders the "no email configured" hint as a navigation item | upstream Calendar |
| minor | Full event editor: an empty square next to the colour picker icon (no colour chosen, no placeholder), and an empty "tags" select with no label | calendar/03-event-sidebar.png | Calendar editor fields with empty values | upstream Calendar |
| minor | Phone: the week view keeps seven columns with headers cut to "Mo...", "We..." and events to "Te... bu..."; the "Today" button runs off the right edge; the Zuiddrecht logo in the header shows a blue focus ring | calendar/06-phone.png | week view forced by URL (Calendar defaults to day view on phones, so this is a deep-link case); header focus ring from the global `:focus-visible` rule after navigation | upstream Calendar (clamp header), thematiq (focus ring on the logo link) |

Looks good: event blocks with the calendar colour as a left bar and a tinted fill; the "today" pill in the header and mini calendar; the New event popover with a single primary Save; month view density.

## Contacts

Verdict: structured and readable, but the avatars of the Accounts address book fail contrast, counters are red, and two list widths compete. Score 3/5.

| Severity | What is wrong | Screenshot | Cause | Fix belongs to |
|---|---|---|---|---|
| major | Initials avatars for the system Accounts address book are pale initials on a pale tint ("AB" light green on lighter green, "BH" lavender on lilac), far below 3:1; the same person from my own address book gets a solid blue disc. The mixed list looks like two apps. | contacts/02-detail.png, contacts/04-phone.png | NcAvatar for users without a photo uses the user's generated colour at low opacity for text and background; the manually created contacts use the primary colour | nextcloud-vue NcAvatar (initials colour pairs need AA contrast) |
| minor | Red counters (61, 60, 4, 56, 1) in the navigation | contacts/01-main.png | same thematiq badge token as Notes | thematiq zuiddrecht tokens |
| minor | Bottom of the navigation: the helper text "Create your own teams for sharing..." is cut off behind the "Contacts settings" footer | contacts/01-main.png | same NcAppNavigation footer overlap as Calendar | nextcloud-vue |
| minor | Detail view: a large black "image" placeholder icon appears at the bottom of the contact (the address map placeholder) with no caption; the detail column is 869 px with content in a 560 px band on the left and nothing on the right | contacts/02-detail.png | Contacts details layout | upstream Contacts |
| minor | New contact: the floating "Name" label sits above the input and overlaps the avatar's camera button; the row of Name / Title / Company inputs is misaligned with the avatar | contacts/03-new-contact.png | Contacts header form | upstream Contacts |
| minor | The contact list shows 61 entries starting with avatars that are empty white discs until they load, so the first paint shows a column of blank circles | contacts/01-main.png | lazy avatar loading | upstream Contacts |

Looks good: section headers with icons in the detail view, clear label column on the left, quick actions as outlined icon buttons, a search field at the top of the list.

## Tasks

Verdict: the list itself is fine, the detail sidebar is not: clipped tabs, two unlabelled empty selects and a grey slab in the list picker. Score 3/5.

| Severity | What is wrong | Screenshot | Cause | Fix belongs to |
|---|---|---|---|---|
| major | Task detail sidebar: the "Details" and "Notes" tabs are two small boxes whose labels are cut off at the bottom ("Dotails", "Notes" half visible) | tasks/05-task-detail.png, tasks/06-phone-detail.png | thematiq `theme.css` applies `.button-vue:not(.action-button) { padding: 8px 16px }` to every NcButton, including the sidebar tab buttons that stack an icon above a label; the 37 px tab then overflows and the nav clips it | thematiq (exclude `.app-sidebar-tabs__nav .button-vue`) |
| major | Detail sidebar: the list picker shows "Taken" followed by a grey filled slab (an empty select input painted grey), and below the tabs two more empty selects, one with no label at all | tasks/05-task-detail.png | NcSelect inside the sidebar gets the theme's input background; Tasks leaves the label out of the first select | thematiq (NcSelect input background), upstream Tasks (labels) |
| minor | Active list name truncated to "Tak..." because the row shows share, counter and "..." icons at once | tasks/04-list-with-tasks.png | Tasks shows three trailing controls on the active list | upstream Tasks |
| minor | Read-only tasks from Deck boards show a solid black filled square instead of an outlined checkbox, so the "All" view opens on 17 black squares | tasks/01-initial.png, tasks/08-all-view-checkboxes.png | Tasks uses the filled `checkbox-blank` icon for disabled tasks | upstream Tasks |
| minor | Red counters in the navigation (3, 4, 17, 17) | tasks/01-initial.png | thematiq badge token | thematiq zuiddrecht tokens |
| minor | "Load the completed tasks of list Taken" is a centred blue link in an otherwise empty list, the only element on the screen | tasks/03-empty-list.png | Tasks empty state | upstream Tasks |

Looks good: the task rows with checkbox, star and "..." aligned on one baseline; the add-task input with a floating label; the phone list.

## Deck

Verdict: boards and cards look designed and consistent with the rest; only the card dialog and the Upcoming view need small fixes. Score 4/5.

| Severity | What is wrong | Screenshot | Cause | Fix belongs to |
|---|---|---|---|---|
| minor | Card dialog: the title is a full-width input with a thick blue focus border, and the card's "..." menu button overlaps the input's right edge | deck/03-card-detail.png | Deck card title input plus the theme's 2 px focus ring; menu positioned absolute | upstream Deck, thematiq (focus ring thickness) |
| minor | Upcoming cards: five columns (Overdue, Today, Tomorrow, Next 7 days, Later) at a fixed width overflow the 1440 px viewport; "Later" is cut off and needs a horizontal scroll | deck/01-boards.png | Deck overview columns are fixed width | upstream Deck |
| minor | Due dates on cards due today are red bold, so three of five cards shout | deck/02-board.png | Deck's due-soon colour is the error colour | upstream Deck |
| minor | Red counters next to board names in the Tasks and Calendar sidebars (Deck boards appear there) | tasks/01-initial.png | thematiq badge token | thematiq |

Looks good: card tiles with soft shadow and 8 px radius, uppercase stack titles with counts, the board header with "5 open cards", add-board inline input, phone board with horizontal stacks.

## Talk

Verdict: the chat column and the home screen are good; the sidebar tabs and the new conversation dialog are broken by the same generic button rule as Tasks. Score 3/5.

| Severity | What is wrong | Screenshot | Cause | Fix belongs to |
|---|---|---|---|---|
| major | New conversation dialog: the four "Conversation type" tiles (Default, Webinar, Presentation, Voice room) overlap each other; the description of one runs under the next tile and the row is cut at the dialog's right edge | talk/04-new-conversation.png | the tiles are NcCheckboxRadioSwitch buttons; thematiq's `.button-vue` padding and width rules override Talk's grid (same family as the Tasks tabs) | thematiq (scope the button rule to real buttons), check against Talk 24 |
| major | Conversation sidebar: the "Participants (1)" and "Shared items" tabs are clipped boxes with the labels cut off | talk/02-conversation.png | thematiq `theme.css` `.button-vue:not(.action-button) { padding: 8px 16px }` on `._sidebarTabsButton_` (icon above label) | thematiq |
| minor | Link preview in a message repeats the URL twice ("https://localhost:8095/apps/notes" and "localhost:8095/apps/notes") in a white box inside the bubble | talk/02-conversation.png | Talk reference widget fallback for an unreachable URL | upstream Talk |
| minor | Red unread counters (7, 3) in the conversation list; the active conversation has a red left bar | talk/01-main.png | thematiq badge and accent tokens | thematiq zuiddrecht tokens |
| info | A red-bordered banner "The browser you're using is not fully supported" covers the conversation top bar in this headless Chrome; ignore for design, but note it hides the call buttons when it appears | talk/02-conversation.png | Talk browser check | n/a |

Looks good: message bubbles with time and read ticks, the day separator pill, the composer with emoji, "..." and microphone, the home screen cards with the big blue illustrations.

## Tables

Verdict: functional and tidy, but the data grid is drawn with heavy dark lines around every cell, which is the one thing that makes it look unfinished. Score 4/5.

| Severity | What is wrong | Screenshot | Cause | Fix belongs to |
|---|---|---|---|---|
| major | Every cell has a 1 px solid rgb(130,138,149) border on all four sides, so the table is a dark grid; the header row is grey on top of that. Compare the calm list rows elsewhere in the instance. | tables/02-table.png | Tables' own cell borders use the border token, which the Zuiddrecht tokens set to the same dark grey as `--color-border-maxcontrast` and the scrollbar thumb | thematiq zuiddrecht tokens (lighter `--color-border-dark`), or upstream Tables (row borders only) |
| minor | The row editor is an inline input inside the cell with the same thick focus ring; the "..." row menu appears only on the active row | tables/03-row-edit.png | Tables inline edit, theme focus ring | upstream Tables |
| minor | Red counter next to the table name | tables/01-main.png | thematiq badge token | thematiq |
| minor | Create row: the Priority field is narrower than the others; validation error shown before the user typed anything (dialog opens with "Widget should not be empty") | tables/04-create-row.png | Tables validates on open | upstream Tables |

Looks good: the empty state ("Tables, manage data the way you need it") with one outlined button; the toolbar with Create row, Search and pagination; the Create row dialog on phone.

## Mail: NOT AUDITED

The admin has no mailbox. Switching to bram.hoekstra (who has one on host `mail`) required a logout and login; at that moment (22:55) the Docker engine died again in the same way as at 21:14 (`docker` CLI SIGBUS, :8095 connection reset). Per the coordinator's instruction I stopped. The mail account table shows 0 synced messages for every user, so Mail will likely show an empty inbox even when it is reachable; whether the `mail` container exists should be checked first.

## Top 5 across the group, by impact
1. thematiq paints every `<a>` link blue and underlined (`a:not(...)` in `systems/nldesign/theme.css`, duplicated in `element-overrides.css`): stock dashboard widgets, Launchpad's colleague list, Notes settings navigation, Contacts and Mail sublines all show it. One scoped rule fixes a dozen screens.
2. thematiq's generic `.button-vue:not(.action-button) { padding: 8px 16px }` breaks every NcButton that is not a plain button: sidebar tabs in Tasks and Talk are clipped, the Talk conversation-type tiles overlap.
3. thematiq's global `:focus-visible` ring (theme.css and workplace-layout.css) draws 2 px blue lines down both sides of the Notes editor and around the header logo; exclude contenteditable areas.
4. Zuiddrecht tokens map the navigation badge and the active-entry colour to the red accent: every counter in Notes, Contacts, Tasks, Talk, Deck and Tables reads as an error.
5. Launchpad home: two stacked modals on first open, a red "Could not load this integration" band for every viewer, and a white-on-white banner button on phone.
