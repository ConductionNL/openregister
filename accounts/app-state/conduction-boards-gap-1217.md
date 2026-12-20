
## 2026-12-20T08:20:44Z, cx-7
- pipelinq#5427 (READY, feature/fix-client-since-header): ClientDetail headerMetaWhen reads customerSince ({customerSince|longdate:year}); the example set already carried customerSince (541aadb). Needs a demo image rebuild to show.
- Left from rc-7's note: PtTicket page shape (portaliq#4586); LpToday KPI flags are Ruben's 15 Dec choice; the 'Vandaag' pin title is a launchpad/thematiq feature (no per-app title override).

## 2026-12-20T19:21:49Z, cc-7
- nextcloud-vue#3631 (READY, feature/page-header-eyebrow): CnPageHeader `eyebrow` (line over the h1, translated, hidden in visually-hidden mode), tokens --cn-page-header-eyebrow-{font-family,font-size,font-weight,letter-spacing,text-transform,color}, CnIndexPage `config.eyebrow` (also scope presentation), manifest schema 2.220.0 (hash ledger + version test). If another PR takes 2.220.0 first, bump to the next version and rerun `npm run update:manifest-schema-hash`.
- NEXT once #3631 is released and dossiq bumps nextcloud-vue: dossiq cases index page `config.eyebrow` ("Dossiq" or the team line), thematiq conduction-new sets the eyebrow tokens (board: Plex Mono 11px, cobalt-400, 0.08em; orange hex mark is a ::before in thematiq).
- Checked: portaliq greeting eyebrow 'klant sinds' is already in mijn-conduction.json (#4753/#4758/pipelinq#5417 merged); portaliq#4586 (PtTicket aside) still open, owned by env-portal-match-1220, which now carries all portal board work.
