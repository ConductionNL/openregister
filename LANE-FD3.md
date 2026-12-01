# Lane FD3: La Frankendesk pages = the new boards (launchpad + dossiq config, frankendesk seed; split from FD 1 Dec 17:35)
FX redesigned the La Frankendesk boards after La Suite (design-system main: screens-src/frankendesk). FD3 builds the
PAGES: LpToday (launchpad frankendesk-boards seed; #2943/#2945 are in), LpTeamLead (new board), DqCases + DqCase
(dossiq menu_overlay/config: tabs row, filter row, Type/Status labels not ids, "Mijn zaken", saved views),
PqOrganisation / contact page (pipelinq config), with dates in Dutch on the Dutch boards. Config first; shared code
behind options with old defaults. Coordinate with FD (seed/data owner) through NOTE FD lines. Rules: BUILD-BRIEF
(NO CI, [skip ci], MEASURE-REQUEST frankendesk). Exit: 0 high, <=2 explained medium on those boards.
