# Lane conduction-close-plain-x-1219: a dialog's close button is just the X

Repositories: ConductionNL/design-system (board conduction/Dialog, Components), ConductionNL/thematiq (conduction-new). Base `main`. Write `Refs #n`, never `Closes`.

Ruben, 19 Dec 2026, on cloud.conduction.nl, Launchpad's setup wizard ("Launchpad instellen, stap 1 van 5"): "the X top right gets an extremely weird and bad design (with orange in it and double borders and a square). It should just be the X." This SUPERSEDES his 14 Dec hex close button (memory the-dialog-close-button-is-just-the-x; README section "The hex close button: contract for thematiq" in design-system screens-src/conduction).

Seen: the close button drawn as a pointy-top hex with the cobalt-900 + KNVB-orange hex focus bands AND a square outline around it; the dialog opens with focus on the close button, so the ring shows immediately.

## Change
1. Board first: design-system conduction/Dialog (+Dark) and the Components blocks that draw the close button: a plain X. Transparent 44 x 44 hit area, 20 px cross (2 px, round caps) in the set's icon colour (cobalt-700; dark per the dark board), hover a light ground (cobalt-50) with the set's small radius, active cobalt-100; keyboard focus (`:focus-visible` only) the set's ordinary single focus ring, never on the programmatic focus a dialog sets on open. Remove the hex contract section from the README (replace with the plain-X contract). WCAG gate clean. Merge.
2. thematiq conduction-new: remove the hex close styling (`.modal-container__close`, `.cn-dialog-header__close`, NcButton `.button-vue__icon` hex, the `::before`/`::after` hex rings, clip-paths) and draw the board's plain X; make sure no second outline or square appears with Nextcloud's own focus styles (one ring only, `:focus-visible`). Guard spec: no clip-path polygon and no pseudo-element ring on the close button under conduction-new; focus ring single. Mind the layout budget.
3. Check every place a dialog opens: Launchpad setup wizard, NcModal in Files/Talk/Contacts/Calendar, nc-vue CnDialog, the portal's dialogs.

## Verify
Full vitest + CSS PHPUnit with main merged in. The laptop measures live (it has the conduction demo with Talk/Files): hand back `MEASURE PLEASE` naming the dialogs to open (Launchpad 'Instellen' wizard at least).

## Hand back
`READY design-system#<pr> thematiq#<pr> conduction-close-plain-x-1219 <one line>` + `MEASURE PLEASE` in COORDINATOR-QUEUE.md. Kill processes by PID only.
