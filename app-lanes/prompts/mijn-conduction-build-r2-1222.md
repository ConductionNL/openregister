# Lane mijn-conduction-build-r2-1222: build the round-2 boards of Mijn Conduction (BUILD)

Repos: ConductionNL/portaliq (site + widgets), nextcloud-vue (shared widgets, when a board needs a new generic one), and the owning app for data (shillinq contracts/invoices, integriq strip cards, pipelinq messages). Base `main`. Live: https://mijn.conduction.nl/ (portaliq site `mijn-conduction` on cloud.conduction.nl).

## Boards to build (merged, design-system; on identity.conduction.nl/screens, design system `conduction`)
From design-system#1594: **PtMessagesEmpty**, **PtStripCards**, **PtContracts**, **PtContractSign** (each with Dark and Phone variants). The PR body of design-system#1594 lists per board the widgets, any new generic widget with its props, and the data each part reads: start there.
More boards follow from lane mijn-conduction-boards-r2-1222 (PtHome strip-card card, PtDocuments, menu, header tools, account/team, forms, ticket types, invoices); when this file gets an UPDATE naming them, build those too.

## Data this lane relies on (lane mijn-conduction-data-1222 builds it)
Contract signing actions on shillinq contracts (sign/decline/viewDocument), the strip-card collection from integriq, payment term (shillinq#4131 merged). If a board needs data that lane has not delivered yet, build the page with the widget reading the declared collection and say in the PR what it waits on; do not build the data side twice: check that lane's PRs first.

## Rules
- Pages are manifest config (site file) over reusable widgets; a widget is named by what it does. Match the board at 1440 and 390, render signed in (seeded client, see portal-boards-conduction-1220 lastrun for how: seed, then provision-user once more) and attach before/after screenshots.
- A register or schema change bumps the register and schema version above main's AT THE MOMENT you write READY; after READY push nothing more to that branch.
- One PR per board (or two small boards together). Touched tests, `npm run lint`, `composer check:strict` once before push (COMPOSER_PROCESS_TIMEOUT=0). Write `READY <repo>#<pr> (head <sha>)` in `accounts/lastrun/mijn-conduction-build-r2-1222`. The laptop coordinator merges, releases and deploys; never deploy to cloud.
- No AI trailers in commits. Never rebase a pushed branch. Kill processes by PID only.
