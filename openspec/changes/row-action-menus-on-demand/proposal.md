# Table rows mount their action menu on demand

## What was wrong

Every OpenRegister list in table view draws a three-dots action menu per row
through `src/components/shared/ActionMenu.vue`. Each one mounted a closed
`NcActions` (trigger button, popover from floating-vue, one action vnode per
entry) during the first render, although none is open. Audit trails shows 50
rows, so the page mounted 50 closed menus before it could paint: about 20 ms of
main thread per load on the sandbox reference stack (unminified-build CPU
profile: NcActions, NcPopover and floating-vue own render), on the slowest
OpenRegister page.

`register-card-row-actions-on-demand` and
`register-card-header-actions-on-demand` did this for the register and schema
cards; this change does it once, in `ActionMenu`, for every row menu.

## What changes

- The plain dots menu (not `primary`, not `inline`) shows a stand-in until it is
  first pointed at, focused or activated: a button drawn like the menu's own
  tertiary icon trigger (dots icon, `aria-label` "Actions",
  `aria-haspopup="menu"`, same 34 px box), so nothing moves when the menu mounts.
- Pointing at the stand-in mounts the menu before the click lands.
- Focus that lands on the stand-in moves on to the real trigger that replaces it.
- A stand-in activated directly (assistive technology, a scripted click) mounts
  the menu, opens it and focuses its trigger.
- `primary` and `inline` menus mount at once as before (they show named
  buttons); `:onDemand="false"` keeps a plain menu eager.
- The entries of every menu are unchanged.

## Out of scope

- Cheaper date cells (`NcDateTime`) in the audit trail rows.
