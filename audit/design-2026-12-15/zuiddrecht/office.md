# Zuiddrecht demo (http://localhost:8095), group office: partial audit

Status: INCOMPLETE. Only the Dashboard home was audited. At 21:14 on 15 Dec the Docker Desktop engine behind this laptop stopped answering (`docker` CLI died with SIGBUS, `/var/run/docker.sock` returns nothing, both :8095 and :8810 return no HTTP response, WSL distro uptime 25 min at that moment, load average 14). The brief forbids restarting Docker, so Notes, Mail, Calendar, Contacts, Tasks, Deck, Talk and Tables were not reached. Sample content for them was already created through the apps' APIs before the outage (5 notes in Werk/Prive, 2 calendar events this week, 3 contacts, Deck board "Dashboard buitendienst" with 3 lists and 5 cards, Talk room "Dashboard project" with 4 messages, table "Widgetwensen" with 4 rows). Tasks could not be created: `personal` refuses VTODO (403) and MKCALENDAR for a VTODO calendar was also refused (403); create the two tasks through the Tasks UI when the audit resumes.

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

## Not audited (Docker outage)
Notes, Mail (log in as bram.hoekstra, the admin has no mailbox), Calendar, Contacts, Tasks, Deck, Talk, Tables.

## Top 5 so far (dashboard only)
1. thematiq paints every `<a>` link blue and underlined (theme.css + element-overrides.css); the stock dashboard and the colleague widget show it, and this is the same rule family behind the Notes complaint.
2. Launchpad opens with two stacked modals on top of each other.
3. A failed widget shows a red error band to every viewer of the organisation dashboard.
4. Phone banner button with invisible white-on-white label.
5. Nested scroller in "Find a colleague" cuts the first row.
