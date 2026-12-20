# Lane thematiq-new-menu-1220: one "Nieuw maken" with the apps' own create actions

Repositories: ConductionNL/thematiq (header "Nieuw" button, app menu `js/app-menu.js`, `lib/Service/AppMenu*`), plus whichever app has to register its create action (pipelinq, dossiq), and ConductionNL/design-system for the board (`screens-src/conduction/` header / app menu). Base `main` (nextcloud-vue: `development`). Write `Refs #n`, never `Closes`.

## Ruben's request (20 Dec 2026, on cloud.conduction.nl, with two screenshots)
1. "Ik mis nieuwe lead/zaak/klantticket in het nieuw menu (en meer fold out en de opties die nu in meer van het hoofd menu zitten)".
   - The orange header "Nieuw" button today lists Nieuw document, spreadsheet, presentatie, whiteboard, diagram, tekstbestand and Nieuwe afspraak.
   - It must also offer "Nieuwe lead" and "Nieuw klantticket" (pipelinq) and "Nieuwe zaak" (dossiq).
   - Plus a "Meer" fold-out holding the options that today only sit under "Meer" in the app menu.
2. "Ons hoofd menu heeft twee secties nieuw maken". The app menu (waffle) shows the "NIEUW MAKEN" row (Nieuw document, spreadsheet, presentatie, whiteboard, Meer) AND, below "Menu-instellingen", a second unlabelled row (Afspraak, Tekstdocument, New whiteboard, Meer). There must be one.

## Work
1. **Find the second row's source** (thematiq itself, another app's injected entries, or Nextcloud's own new-file entries) and merge it into the one Create section. Keep "Menu-instellingen" switches working for every item. "New whiteboard" is English inside a Dutch menu: fix that too.
2. **Create actions are registered, never hard-coded.** Thematiq must not name pipelinq or dossiq.
   - Use or add a registration path: an initial-state/provider list, or Nextcloud's own new-file/creatable API where it fits, so an app declares its create actions (label, icon, target route or dialog).
   - pipelinq declares "Nieuwe lead" and "Nieuw klantticket"; dossiq declares "Nieuwe zaak". Each opens that app's own create form (new-object dialog or route).
   - The header button and the app menu's Create section read the same list.
3. **Order and "Meer":** the header button shows the most-used items first, then a "Meer" fold-out with the rest. The app menu shows the same set, so both menus offer the same actions. Respect the user's Menu-instellingen.
4. **Board first:** amend the design-system header/app-menu board, rebuild it, keep the WCAG gate clean, and merge. The menus are keyboard reachable: the fold-out opens with Enter or Arrow keys and closes with Escape.

## Verify
- Full PHPUnit and vitest (thematiq, and each app you touch) with main merged in.
- Core-apps check is the laptop's job: say READY and it runs it.
- Live in a Nextcloud 35 with pipelinq and dossiq:
  - the header Nieuw button shows Nieuwe lead, Nieuw klantticket and Nieuwe zaak, and each opens the right create form;
  - Meer folds out;
  - the app menu has exactly one Create section.

Do not release; the laptop releases and deploys.

## Hand back
`READY thematiq#<pr> [pipelinq#<pr> dossiq#<pr> design-system#<pr>] thematiq-new-menu-1220 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
