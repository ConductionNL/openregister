# thematiq pixel pass 2026-11-29 (b), done-thematiq cloud (02:38Z-04:30Z)

Stack: NC 34.0.6, PostgreSQL 16, php -S (8 workers, opcache, APCu); OpenRegister main 31da83d3; thematiq development 7bced3f6 (after #2303 #2304 #2305 #2306); Zuiddrecht via tests/compdiff/seed.sh; admin in English (en_GB). Buildiq NOT installed, so every board's orange header square reads as one missing header button. Tooling: design-system compdiff runall.sh at main 395c324, rows tests/compdiff/admin-boards.tsv minus TqVoorbeeldSessie (dossiq) and TqLettertypen (font seed alone).

Full run: flag-free 14/37: TqTerugNaarNextcloud TqBasistokens TqOverridesUploaden TqTokenToevoegen TqTokenUitfaseren TqEigenSets TqOverridesOpslaan TqVersieHerstellen TqMenuRondleidingMeer/Ordenen/Vastzetten/Nieuw/Instellingen/Opnieuw. TqPersoonlijk refused (stale flattened board, queued by b-thematiq 03:53Z).

## Fixed this run (merged on development)
| PR | board | what |
|---|---|---|
| thematiq#2304 | TqDonker | Light/Dark previews show the set's logo (dark logo in Dark) from the token files instead of an empty slot; the lent dark switch is 14 px body text |
| thematiq#2306 | TqTokenSet | Work area row (--<set>-color-surface) heads Surface; brand stripe 'Red, blue, red in 6 : 3 : 1, 5 px high'; sample parts transparent against the [class*='panel'] catch-all (white blocks in Dark, white work area in Light); flags 6 -> 4 (on top of b-thematiq #2305) |

## Per screen, remaining with reason
- TqWissels: matched in substance. Flags = Buildiq square (env) + compdiff DATE regex reads 'nov' (live month November) as a Dutch deadline word; the board draws 'Oct'.
- TqDonker: 6 flags, all features thematiq does not have (archived task 3.6, REQ-ASET-103 'left out and named'): Custom dark value column (which also moves Warnings only under the longer intro), Clear overrides, Generate dark variant; preview title insets = board draws an emblem in Light and a wordmark in Dark, Zuiddrecht ships one wordmark.
- TqTokenSet: 4 flags, task 3.1 leave-outs: Duplicate/Edit/Save header buttons, Actions button beside the tabs, the explainer card 'What you see while a house style is not confirmed'.
- Header 'buttons -1' on TqEmailDocumenten, TqEigenCss, TqLogboek, TqEigenTokens, TqWissels, TqAiAssistent: Buildiq square (env).
- TqComponenten / TqEigenComponent / TqBeweging, TqMerkPerApp, TqGroepen, TqLayout (b-thematiq lease), TqTheming core Theme card, TqPersoonlijk: as in thematiq-2026-11-29-done.md (real gaps or env/seed).
