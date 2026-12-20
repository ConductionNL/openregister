# Lane thematiq-tasks-new-input-1220: the Tasks "add a task" field shows its text twice

Repository: ConductionNL/thematiq (base `main`). Write `Refs #n`, never `Closes`.

## Ruben's report (20 Dec 2026, cloud.conduction.nl, conduction-new set, thematiq 1.3.0-beta.12, Nextcloud 35.0.4, Tasks app)
"There is a graphical bug in the task list". In Tasks, on a list, the add field at the top reads `Voeg een taak toe aan "Ruben prive takenlijst voor kerst"…` twice: once bold, and once normal and offset a few pixels below and to the right of the "+". The field's floating label and its placeholder (or the input text) both draw in the same spot. The field also looks taller and wider than the rest of the header row.

## Work
1. Reproduce it on the conduction-new set in a Nextcloud 35 with Tasks. Find which thematiq rule gives the label and the placeholder the same position: NcTextField/NcInputField label, `.input-field__label`, placeholder colour/opacity, or the conduction-new field-focus rule moved in #3607.
2. Fix it where it belongs: the shared nldesign element override, or the conduction-new token set. Do not add a Tasks-only selector unless the cause is Tasks-specific markup.
3. Add a core-apps check (`test:core-apps`) that fails on this. For example, on the Tasks add field, the label and the placeholder must never both be visible at the same position. The laptop runs it for every thematiq CSS PR, so it must catch the regression.
4. Check the same field pattern in Deck, Calendar and Talk quick-add fields.

## Verify
Full CSS PHPUnit + vitest with main merged in. The laptop runs the core-apps comparison: say READY.

## Hand back
`READY thematiq#<pr> thematiq-tasks-new-input-1220 <one line>` in COORDINATOR-QUEUE.md. Kill processes by PID only.
