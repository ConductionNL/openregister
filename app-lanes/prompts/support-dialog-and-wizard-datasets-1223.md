# Lane support-dialog-and-wizard-datasets-1223: support dialog close ring + footer, setup wizard example sets

Repositories: ConductionNL/nextcloud-vue (base `development`), ConductionNL/thematiq (base `main`) if the ring comes from a theme token, and design-system if the boards draw these. Write `Refs #n`, never `Closes`. Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md. No AI trailers. Kill processes by PID only.

Ruben, 23 Dec 2026, screenshots on cloud.conduction.nl (Integriq; applies to every app).

## 1. Support dialog ("Steun <app>", CnSupportDialog)
- **The X close button still has an odd orange circle around it.** It shows on opening, so it is most likely the focus ring of the close button, which gets focus when the dialog opens (thematiq's orange focus colour drawn as a thick ring round the hex button), or a leftover hover/active ring from the hex button style. Find what draws it (inspect on cloud with the thematiq conduction theme, light and dark). The close button must look like every other NcDialog/NcModal close button at rest. A keyboard focus ring stays (WCAG 2.4.7), but only on `:focus-visible`, in the standard thin outline, not on the programmatic focus at open. env-sweep-shared-r1 item 3 (16 Dec) reported the close button sticking out over the corner; this is the remaining part.
- **The dialog has a footer that should not be there**: under the button row ("Stel een functie voor", "Geef een review op de App Store") there is a divider line and an empty strip. Remove it: the buttons are the last thing in the dialog, with the normal dialog bottom padding. Per board conduction/Dialog.

## 2. Setup wizard example-set step (CnSetupWizard / CnExampleSetStep, "Voorbeeldgegevens laden?")
Today: two radio cards ("Geen, ik richt dit zelf in" and "Voorbeeldgegevens"), a secondary "Laden" button under the example card, and "Volgende" as the primary button in the footer. Ruben:
- **When example data is chosen, the "Laden" button takes the place of "Volgende" and is primary.** The user cannot go on to the next step without loading the selected data. After loading succeeds, the footer shows "Volgende" again (primary). With "Geen" chosen the footer shows "Volgende" as today.
- **An app can offer several example datasets, so the dataset choice becomes checkboxes, not radios.** "Geen, ik richt dit zelf in" stays as the way to skip: checking any dataset unchecks "Geen", and checking "Geen" clears the datasets. "Laden" loads all checked sets in one go (show progress per set; a failed set shows its error and keeps "Laden" available for a retry). Each card keeps its object count. Drop the per-card "Laden" button.
- Keep wizard-card-buttons-centred-1219 (done) intact, and do not collide with lane demo-seed-via-wizard-1223 (priority 0, same example-set service in OpenRegister): this lane changes the wizard's UI only; if you need an API change, write a NOTE in COORDINATOR-QUEUE.md first.
- Every app's setup wizard uses this step, so it changes fleet-wide through nc-vue. If an app renders its own copy of the step, list it in the hand-back.

## Tests and verify
vitest per component: the close button has no ring when the dialog opens and gets one on keyboard focus; the support dialog renders no footer element; the wizard footer shows primary "Laden" while a dataset is checked and nothing is loaded, "Volgende" otherwise; checkbox exclusivity with "Geen"; loading several sets. Full vitest + lint with the base merged in. Screenshots (support dialog light/dark, wizard step with two datasets checked) in the PR body.

## Hand back
`READY nextcloud-vue#<pr> [thematiq#<pr>] support-dialog-and-wizard-datasets-1223 <one line>` in COORDINATOR-QUEUE.md.
