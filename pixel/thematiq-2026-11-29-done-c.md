# thematiq pixel pass 2026-11-29 (c), done-thematiq cloud (04:38Z-)

Stack: NC 34.0.6, PostgreSQL 16, nginx + php-fpm 8.3 (opcache, APCu, Redis locking); OpenRegister main b88a1941; thematiq development d6d250c (after #2307 Layout Save model, #2308); Zuiddrecht via tests/compdiff/seed.sh after the full e2e run; admin in en_GB; Buildiq NOT installed (every board's orange header square reads as one missing header button). Tooling: design-system compdiff runall.sh at main 0561c89 (with design-system#1224: TqPersoonlijk rebuilt fresh, DATE regex reads English month names). Rows: tests/compdiff/admin-boards.tsv minus TqVoorbeeldSessie (dossiq) and TqLettertypen (font seed alone). The board redraw of the 04:35Z decision (option c, REQ-ASET-103 leave-outs drawn out) is NOT on design-system main yet, so the leave-out flags below stand until it lands.

## Per screen (paired / board components, flags)
| board | paired | flags | state |
|---|---|---|---|
| TqTerugNaarNextcloud | 2/2 | 0 | matched |
| TqBasistokens | 2/3 | 0 | matched |
| TqOverridesUploaden | 2/2 | 0 | matched |
| TqTokenToevoegen | 2/2 | 0 | matched |
| TqTokenUitfaseren | 2/2 | 0 | matched |
| TqOverridesOpslaan | 1/2 | 0 | matched |
| TqVersieHerstellen | 1/3 | 0 | matched |
| TqMenuRondleidingMeer/Ordenen/Vastzetten/Nieuw/Opnieuw | - | 0 | matched (tour reset with occ user:setting ... apps_menu_walkthrough_seen_version --delete; the e2e run marks it seen) |
| TqMenuRondleiding, TqMenuRondleidingApps | 1/4 | 1 | compdiff artefact noted 28 Nov (CnWalkthrough close button outside its header) |
| TqMenuRondleidingInstellingen | - | error | step click timed out after the tour advanced (sequence-dependent; was flag-free in run b) |
| TqEigenSets | - | error | step 2 click timed out; the row menu and its Delete button exist live (checked by hand); seed now has a second own set 'Zuiddrecht elections' left by e2e |
| TqPersoonlijk | 0/16 | 0 | now measured (board fresh); 0 paired = Nextcloud's own Appearance form is not restyled to the board; the board draws a settings dialog frame the archived task 3.22 names as not built: belongs in the option (c) redraw |
| TqDonker 6, TqTokenSet 4, TqComponenten 4, TqEigenComponent 1, TqBeweging 2 | | | REQ-ASET-103 leave-outs -> option (c) redraw |
| TqLayout | 15/15 | 4 | after #2307 (Save model); not re-examined this run |
| TqTheming | 8/17 | 3 | core Theme card (NC 34 hashed classes) + env |
| TqEigenCss 3, TqEmailDocumenten 5, TqAiAssistent 2, TqWissels 3, TqEigenTokens 1, TqLogboek 1 | | | header 'buttons -1' = Buildiq square (env) plus seed/date items as in run b |
| TqGroepen 1, TqMerkPerApp 4, TqOmgevingsmarkering 6 | | | seed/env: no group mappings, no installed app brands, no environment marker set |
| TqContrastrapport 1, TqBundel 1, TqGalerij 3, TqSetUploaden 1, TqTokensetToepassen 1 | | | as in run b (focus state of the safe choice, gallery seed) |

Flag-free and measured: 12/37 (run b: 14/37; the difference is TqEigenSets and TqMenuRondleidingInstellingen erroring on steps this run).
