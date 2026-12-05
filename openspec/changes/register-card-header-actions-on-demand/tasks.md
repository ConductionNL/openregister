# Tasks

## 1. Client

- [x] 1.1 `RegisterSchemaCard` mounts its header action menu together with the schema-row menus on the card's first `pointerenter` or `focusin` (`prepareRowActions()`); until then the header shows a primary stand-in button.
- [x] 1.2 Activating the header stand-in mounts the menus and opens and focuses the header menu (`openHeaderActions()`).
- [x] 1.3 Focus that entered the card on a stand-in (header or row) moves to the real trigger once the menus mount (`prepareRowActions(event)`).

## 2. Verification

- [x] 2.1 Jest: `RegisterSchemaCard.render.spec.js` (header stand-in before interaction on register and schema cards, menu after pointer or focus, focus moves from a stand-in to its real trigger, the stand-in opens the header menu).
- [ ] 2.2 Live on the sandbox reference stack: Registers and Schemas total and first content before and after, in the PR body.
      > 5 Dec 2026 (or-03, TESTING): not run, needs the sandbox reference stack (nginx, php-fpm, MariaDB, Redis), not built this run.
