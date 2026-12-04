# done-launchpad (cloud) 2026-12-04: compdiff of launchpad's demo boards on sandbox demo stacks

The stacks are sandbox copies of the workspace-demo setups, not the demo images:
- **Server:** NC 34.0.6 + PostgreSQL 16, php -S, APCu + Redis.
- **Apps:** launchpad development ec729b27, thematiq development ec29225, dossiq development 45e9158d, pipelinq development 95e4185, OpenRegister main 9d1dc0ba. The zuiddrecht stack also ran opencatalogi, portaliq and buildiq development.
- **Seeds:** workspace-demo `demos/<setup>/snapshot/seed.sh`, without Mail, Talk, Deck, Euro-Office, OIDC, OpenProject or the mail servers.
- **Rows:** compdiff from design-system main, with the rows from workspace-demo `.github/compdiff/<setup>.tsv`.

## kvk (launchpad#3296)

Counts are high / medium.

| board | before #3296 | after #3296 | remaining |
|---|---|---|---|
| kvk-Dashboard | 5 / 0 | 4 / 0 | sandbox chrome only: no Mail app, so the search field is 56px wider, the Agenda and Mail links are missing, and the bell count is 5 instead of 3 |
| kvk-LpStart | 6 / 0 | 6 / 0 | sandbox chrome, plus 3 Werkinstructies "structure differs" flags. Those are a position-pairing shift: the first row is 65px shorter because Vandaag eerst has 3 rows against the board's 4 (data). |
| kvk-LpTeamLead | 3 / 0 | 3 / 0 | sandbox chrome only |

- Before #3296, kvk-Dashboard's Agenda measured gapBelowTitle 33.8 against 30.8. The header gap went from 14px to 11px and it now measures 30.8 / 30.8.
- **Row fix needed:** since launchpad#3290 a signed-in `/apps/launchpad/start` renders the organisation's `start` dashboard. The kvk.tsv rows kvk-LpStart and kvk-LpTeamLead must use `/apps/launchpad/`, which redirects to the user's own start page; these measurements used it.

## La Frankendesk (launchpad#3296)

frankendesk-LpToday measures 11 / 4 against the baseline of 12 / 4. pageHeader titleX is 112 / 112 (was 104) and titleY 124.8 / 124 (was 181.5); the band fix is in #3296. frankendesk-LpTeamLead measures 13 / 2 against a baseline of 14 / 1.

What is left on LpToday:
- the heading weight, 600 against 700 (thematiq frankendesk set);
- the figure value line-height, 28.6 against 32.5;
- the Vandaag eerst row insets;
- the Mijn zaken status-summary chips;
- the Nieuws gap, Element title top and Documenten structure;
- the colours of the In behandeling pills (dossiq).

## Zuiddrecht (launchpad#3296)

The guard is green: no row is above its baseline.

| board | high / medium | baseline |
|---|---|---|
| LpDepartment | 10 / 4 | 11 / 4 |
| LpManagement1440 | 10 / 6 | 10 / 6 |
| LpIntranet1440 | 11 / 4 | 11 / 4 |
| LpStart | 14 / 5 | 15 / 5 |
| LpToday | 26 / 8 | 29 / 9 |
