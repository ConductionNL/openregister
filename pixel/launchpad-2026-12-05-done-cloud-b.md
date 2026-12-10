# done-launchpad (cloud) 2026-12-05 13:08Z-: launchpad zuiddrecht demo boards on a sandbox copy of the workspace-demo zuiddrecht setup

- Server: NC 34.0.6 + PostgreSQL 16, php -S, APCu + Redis. Apps: launchpad development 56cc93b8 (14a29c67 for the first LpToday rounds), OpenRegister main fcffde7d, thematiq development d918fe5 (+ thematiq#2972 for baarn). No dossiq, pipelinq, Mail, Talk, Deck, OpenProject, XWiki.
- Seed: `launchpad:demo:load --seed zuiddrecht-boards`; the baarn style is applied as workspace-demo's apply_style does (set confirmed on the sandbox, logo, logoheader, name, rename Zuiddrecht=Baarn, menu.json; no weather).
- Rows: compdiff design-system 291a78e with workspace-demo `.github/compdiff/zuiddrecht.tsv` / `zuiddrecht-baarn.tsv`, gate against zuiddrecht.baseline.json.

| board | zuiddrecht high/medium | baseline | baarn |
|---|---|---|---|
| LpStart | 10 / 0 | 15 / 5 | - |
| LpToday | 19 / 3 | 29 / 9 | 19 / 3 (with thematiq#2972; 20 / 3 without) |
| LpDepartment | 7 / 6 | 11 / 4 | 6 / 7 |
| LpManagement1440 | 10 / 6 | 10 / 6 | - |
| LpIntranet1440 | 11 / 5 | 11 / 4 | - |

- Medium above the baseline (LpDepartment 6, LpIntranet1440 5): tiles and pills of apps the sandbox lacks (TOPdesk, Council information, Talk, Files, Word, Contacts, staff guide, leave/roster, expense claims: `Not registered yet, skipped`). Sandbox, not app.
- Fixed this run: LpDepartment title row (titleY 118.5 -> 96.5/96, gap 17.6/17.5; seed values from #3534, archived title-kind-text + title-text-gap in launchpad#3535); Baarn Sendent tile #2d3748 -> #333 (thematiq#2972: baarn --sc-work-text = ink, as the design system's baarn set).
- LpToday title row: zuiddrecht 0 flags; baarn titleY 118.9/116.7 (2.2 px). Brand tiles 0 flags in both.
- Not measured this run: the kvk, frankendesk, ministry and education setups, and the non-demo launchpad boards.
