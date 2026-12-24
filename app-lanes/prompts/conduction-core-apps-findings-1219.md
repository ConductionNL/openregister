# Lane conduction-core-apps-findings-1219: the 19 core-apps findings of the conduction-new set

Repository: ConductionNL/thematiq, base `main`. Small PRs per app are fine. Write `Refs #n`, never `Closes`.

Measured 19 Dec 2026 on the laptop's workspace-demo conduction stack (Nextcloud 35 with Files, Talk, Tables, Calendar, Contacts; thematiq main 817f878; `npm run test:core-apps -- --base-url <url> --set conduction-new --user admin --password admin --occ '<occ>'`): 39 passed, 19 failed, and the same 19 fail on main, so they are the set's own debt, not a recent regression:
calendar-event, calendar-week, chrome-app-menu, chrome-user-menu, contacts-contact, contacts-list, files-folder, files-list, files-sidebar-details, files-sidebar-sharing, tables-list, tables-rows, talk-call-menu, talk-conversation, talk-list, talk-settings-dialog, talk-sidebar-participants, talk-sidebar-shared-items.
Typical findings: `clipped` (40x40 row-action buttons, e.g. `tr.files-list__row > td.files-list__row-actions ... button.button-vue`, outside `#content-vue.app-files` at 1440x836) and `button-size` (`button.files-list__header-grid-button` 44x44 in a compact bar, not size large).

## Do
- Fix each finding in the conduction-new set (or the shared sheet when the same finding appears under the plain `nextcloud` set too: the report says "N also under nextcloud"), keeping the board look; never by loosening the check.
- Mind the layout budget (`tests/vitest/layoutBudget.spec.js`): set-only rules go in the set's token override.
- After each PR: full vitest with main merged in. The laptop runs core-apps (it has the stack): end each PR's hand-back with `MEASURE PLEASE core-apps conduction-new` and name the apps it should turn green.

## Hand back
`READY thematiq#<pr> conduction-core-apps-findings-1219 <apps fixed>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
