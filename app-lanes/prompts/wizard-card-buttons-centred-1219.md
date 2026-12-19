# Lane wizard-card-buttons-centred-1219: a wizard card's action button sits centred at the bottom of the card

Repositories: ConductionNL/launchpad, ConductionNL/nextcloud-vue (base `development`), and design-system if a board draws these cards. Write `Refs #n`, never `Closes`.

Ruben, 19 Dec 2026, screenshot of Launchpad's setup wizard step 3 "Voorbeelddashboards" on cloud.conduction.nl (cards Gemeente intranet / KCC / Management, each with a "Laden" button): "the buttons should be centre bottom". Today each card is a column with `align-items: flex-start` (launchpad `src/components/WizardSampleCards.vue`, `.wizard-samples__card`), so the button is left-aligned directly under the text and sits at a different height in every card.

## Change
- Launchpad `WizardSampleCards.vue`: cards in a row share the row height; the action button is pushed to the bottom (`margin-top: auto` on the action) and centred horizontally (`align-self: center`); the card's text stays left-aligned. Same for the loaded/installed state of a card.
- nextcloud-vue: the same rule for the option/example-set cards of `CnSetupWizard` (`CnSetupWizard.vue` options with their dataset buttons, `CnExampleSetStep.vue`) and any wizard card in `CnWizardDialog`, so every app's setup wizard does the same.
- If design-system draws these cards (LpSetup board, Components), amend the board to centre-bottom first.
- Tests: a vitest per component that the action is the card's last child with the centring class/style; snapshot only if the repo already uses them.

## Verify
Full vitest + lint per repo with the base merged in. Screenshot of the Launchpad wizard step 3 (three cards, buttons on one line, centred) in the PR body.

## Hand back
`READY launchpad#<pr> nextcloud-vue#<pr> wizard-card-buttons-centred-1219 <one line>` in COORDINATOR-QUEUE.md. Kill processes by PID only.
