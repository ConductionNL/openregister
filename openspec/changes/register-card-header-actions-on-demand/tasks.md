# Tasks

## 1. Client

- [x] 1.1 `RegisterSchemaCard` mounts its header action menu together with the schema-row menus on the card's first `pointerenter` or `focusin` (`prepareRowActions()`); until then the header shows a primary stand-in button.
- [x] 1.2 Activating the header stand-in mounts the menus and opens and focuses the header menu (`openHeaderActions()`).
- [x] 1.3 Focus that entered the card on a stand-in (header or row) moves to the real trigger once the menus mount (`prepareRowActions(event)`).

## 2. Verification

- [x] 2.1 Jest: `RegisterSchemaCard.render.spec.js` (header stand-in before interaction on register and schema cards, menu after pointer or focus, focus moves from a stand-in to its real trigger, the stand-in opens the header menu).
- [x] 2.2 Live on the sandbox reference stack: Registers and Schemas total and first content before and after, in the PR body.
      > 5 Dec 2026 (or-03), sandbox reference stack (nginx, php-fpm 8.4, MariaDB, Redis), NC 34.0.6, OpenRegister main 84447c898 (after) vs the same with fded61fce and a98908c9d reverted (before), 27 registers / 42 schemas, 3 interleaved rounds of 5 warm loads (survey.js), pooled medians. Registers: total 817 ms after / 769 ms before, first content 564 / 516; Schemas: total 734 / 683, first content 520 / 624; Dashboard floor 550 / 507 in the same rounds, so over the floor Registers +267 / +262 and Schemas +184 / +176. No gain measurable at this size (a unit suite ran beside it); both pages stay over the 150 ms budget, which this change does not address (NOTE in COORDINATOR-QUEUE.md).
      > 5 Dec 2026 (or-03, TESTING): not run, needs the sandbox reference stack (nginx, php-fpm, MariaDB, Redis), not built this run.
