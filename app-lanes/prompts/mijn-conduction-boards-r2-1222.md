# Lane mijn-conduction-boards-r2-1222: boards for the next round of Mijn Conduction (DESIGN, Fable)

Repo: ConductionNL/design-system (boards on identity.conduction.nl/screens, ids `conduction/<Board>`, design system `conduction`). Boards are the UI canon: this lane draws, it does not build app code. Run on Fable.

## Context
Mijn Conduction (https://mijn.conduction.nl/, portaliq site `mijn-conduction` on cloud.conduction.nl) is a closed client portal. Ruben reviewed it signed in on 22 Dec 2026 and asked for the items below. Existing boards: conduction/PtSignIn, PtHome, PtTickets, PtTicket, PtInvoices, PtDocuments, PtTeam, PtMessages, PtEnvironment, PtCredentials (read them first; amend rather than replace).

Hard rules from Ruben:
- Pages stay buildable: every board is made of REUSABLE widgets (manifest config over abstract nc-vue / portal widgets). Name the widget each part uses; a part that needs a new widget says so and describes it generically (named by what it does, not by Conduction).
- NL Design System base with the Conduction template (tokens, type, hex motif); no hardcoded colours.
- Writing: Conduction voice (hydra `.claude/skills/writing`), no em-dashes, no Title Case, "je".

## Boards to draw or amend (desktop 1440 and phone 390 each)
1. **Main menu** (conduction/PtChrome or amend PtHome header): the menu "could use some love". Today a menu item with children (Tickets > Tickets, App of omgeving aanvragen) opens a plain white dropdown with a dotted focus box and a thick underline. Draw a proper dropdown/flyout in the Conduction style.
2. **User menu and header tools**: the language switch sits NEXT TO the notification bell (not inside the user menu); the user menu entry that today reads "Mijn Conduction" reads **Account**; a contact who belongs to several organisations can **switch organisation** from the user menu (show current organisation, list the others).
3. **Account and Team as separate pages**: today "Account en team" is one page (own profile card, Team, Meldingen, Organisatie in a side menu). Draw PtAccount (own profile, notifications, language) and PtTeam (organisation's people, invite, roles; admin only) as two pages.
4. **Forms** (conduction/PtForm): the request forms (e.g. "Vraag een app of omgeving aan": plain textareas "Onderwerp", "Omschrijving", button "Verzoek indienen") and the step flow ("Stap 1 van 3: wat wil je", radio cards) need a real design: NL DS form components in the Conduction template. The portal's form presentation is DYNAMIC per client setting (draw the two or three presentation variants the setting chooses between and name the setting).
5. **Ticket flow with types** (amend PtTicketNew or the PtOrder step flow): standard ticket types **Bug melden**, **Storing melden**, **Vraag stellen**, **App of omgeving aanvragen**. Per type the client picks the fields that apply: the environment and/or app where the bug or outage happened, what the question is about, or the app to install; every choice list carries **Anders** and **N.v.t.**.
6. **Documenten** (PtDocuments): give the page a design (folders side menu + list; today it is bare text "Mappen", "Facturen", "Alle documenten").
7. **Contracten** (PtContracts): the contract list, a contract's detail, and **signing** a contract in the portal (the portal's signing flow: read, tick "Ik heb dit document gelezen en ik onderteken het", sign or decline with a reason). The main menu stays visible on this page (today it disappears there).
8. **Facturen** (PtInvoices amend): payment term shown per client (Conduction default **14 dagen**, a client may have another term).
9. **Berichten** (PtMessages): a designed conversation list and conversation, plus the empty state.
10. **Strippenkaarten**: a figure card on Overzicht (hours left / used per strip card) and a detail list with bookings under Documenten, next to contracts and invoices.

## Output
One design-system PR per 2 or 3 boards (non-draft when the board renders on /screens), each PR body listing per board: the widgets used, any NEW generic widget with its props, and the data each part reads (app + collection/field). Write `READY <prs>` in `accounts/lastrun/mijn-conduction-boards-r2-1222` and stop. The laptop coordinator turns the boards into build lanes.

## Rules
No AI trailers in commits. Never rebase a pushed branch. Kill processes by PID only.
