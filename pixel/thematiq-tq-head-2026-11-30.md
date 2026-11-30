# thematiq item 23 compdiff re-run 2026-11-30 (local tq-head)

Stack: disposable NC 34.0.6 (nextcloud:34-apache), PostgreSQL 16, Redis, port 8198; thematiq development ac4cc8b (after #2358, the lead line in the action row); design-system main 561bccf (after #1258, item 24's redrawn boards); seed as in the 29 Nov DONE pass. The laptop ran at load 18-46 (other sessions).

Result: 7 of 40 rows clean (all paired, no flags, nothing missing). TqTheming hit a screenshot timeout in the batch and was measured again alone.

| board | paired | flagged | missing on live |
|---|---|---|---|
| TqTheming | 11/15 | 1 | 4 |
| TqTerugNaarNextcloud | 2/2 | 0 | 0 |
| TqBasistokens | 3/3 | 0 | 0 |
| TqOverridesUploaden | 2/2 | 0 | 0 |
| TqTokenToevoegen | 2/2 | 0 | 0 |
| TqTokenUitfaseren | 2/2 | 0 | 0 |
| TqLayout | 17/17 | 3 | 0 |
| TqDonker | 11/13 | 3 | 2 |
| TqEigenCss | 7/7 | 1 | 0 |
| TqLogboek | 6/7 | 1 | 1 |
| TqContrastrapport | 11/11 | 1 | 0 |
| TqBundel | 7/9 | 0 | 2 |
| TqAiAssistent | 10/10 | 1 | 0 |
| TqWissels | 9/9 | 2 | 0 |
| TqGalerij | 7/11 | 0 | 1 |
| TqEigenSets | 1/1 | 0 | 0 |
| TqGroepen | 7/10 | 1 | 2 |
| TqMerkPerApp | 8/11 | 2 | 3 |
| TqEmailDocumenten | 13/13 | 4 | 0 |
| TqEigenTokens | 10/10 | 2 | 0 |
| TqOmgevingsmarkering | 14/14 | 1 | 0 |
| TqTokenSet | 10/13 | 2 | 3 |
| TqComponenten | 14/19 | 11 | 5 |
| TqEigenComponent | 10/17 | 7 | 5 |
| TqBeweging | 9/11 | 6 | 2 |
| TqPersoonlijk | 0/12 | 0 | 12 |
| TqMenuRondleiding | 2/4 | 1 | 2 |
| TqMenuRondleidingApps | 2/4 | 1 | 2 |
| TqMenuRondleidingMeer | 2/4 | 1 | 2 |
| TqMenuRondleidingOrdenen | 1/4 | 0 | 3 |
| TqMenuRondleidingVastzetten | 2/4 | 1 | 2 |
| TqMenuRondleidingNieuw | 2/3 | 1 | 1 |
| TqMenuRondleidingInstellingen | 3/5 | 2 | 2 |
| TqMenuRondleidingOpnieuw | 2/4 | 0 | 2 |
| TqSetUploaden | 9/17 | 2 | 5 |
| TqTokensetToepassen | 2/5 | 1 | 3 |
| TqOverridesOpslaan | 2/2 | 0 | 0 |
| TqVersieHerstellen | 1/3 | 0 | 2 |
| TqBeheerNaamKleurLogo | 2/5 | 0 | 1 |
| TqBeheerLetters | 4/8 | 2 | 1 |

## What is left, and why it was not fixed in this pass
- `subtitle.gapBelowTitle` (the head flag of item 22) is gone from every panel row. The remaining `content.gapBelowTitle` flags (18) are per card and follow the card's content: the boards draw more lines under a title than the seeded data gives (TqEmailDocumenten, TqSetUploaden, TqTokenSet), not a spacing value.
- Token editor rows (TqComponenten, TqEigenComponent): the boards draw the dark line as a swatch plus a hex field; live shows a wide field with "Derived from the light value", because the server sends no derived dark value for Nextcloud's base tokens. Tried a swatch + narrow field, reverted: without the dark value it draws an empty checkerboard. Needs the dark values from the server first.
- Toolbar control borders (6 flags): the boards use --color-border (#D3D8DF), live uses Nextcloud's --color-border-maxcontrast. The board value is about 1.4:1 on white and fails WCAG 1.4.11 for a field outline, so live is kept; the boards should change.
- TqComponenten preview: live frames the content area in the primary colour (Nextcloud's own page ground), the board draws a grey ground. Design decision, not a defect.
- TqPersoonlijk 0/12: the board draws Nextcloud's theme previews as cards and a "House style of my groups" block that only a group admin with released house styles sees; the measuring admin has no such group. Needs a seed (a group admin user and `--login`), not code.
- Menu tours and TqEigenSets: moved to cloud lane tq-tours (branches nextcloud-vue fix/walkthrough-modal-only-when-centred, design-system fix/compdiff-dialog-close-labels). TqEigenSets ran 1/1 clean, no timeout.
- The panel-link row stays (thematiq#2358 body): seven panels have no other way in and no board draws one. Decision for Ruben.

