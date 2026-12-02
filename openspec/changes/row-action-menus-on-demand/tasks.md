# Tasks

## 1. Client

- [x] 1.1 `ActionMenu` shows a stand-in trigger instead of the plain dots menu until the menu is needed (`standingIn`, prop `onDemand`, default true; `primary` and `inline` menus stay eager).
- [x] 1.2 Pointing at the stand-in mounts the menu; focus on it moves to the real trigger; activating it opens the menu and focuses the trigger (`mountMenu()`).

## 2. Verification

- [x] 2.1 Jest: `src/components/shared/ActionMenu.spec.js` (stand-in before interaction, menu after pointer, focus hand-over, direct activation opens the menu, primary/inline/opt-out stay eager).
- [x] 2.2 Live on the sandbox reference stack: Audit trails main-thread time and total before and after, stand-in vs menu trigger pixel check, keyboard and pointer paths (PR body).
