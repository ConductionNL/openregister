# Tasks

## 1. Client

- [x] 1.1 `RegisterSchemaCard` mounts its header action menu together with the schema-row menus on the card's first `pointerenter` or `focusin` (`prepareRowActions()`); until then the header shows a primary stand-in button.
- [x] 1.2 Activating the header stand-in mounts the menus and opens and focuses the header menu (`openHeaderActions()`).
- [x] 1.3 Focus that entered the card on a stand-in (header or row) moves to the real trigger once the menus mount (`prepareRowActions(event)`).

## 2. Verification

- [x] 2.1 Jest: `RegisterSchemaCard.render.spec.js` (header stand-in before interaction on register and schema cards, menu after pointer or focus, focus moves from a stand-in to its real trigger, the stand-in opens the header menu).
- [x] 2.2 Live on the sandbox reference stack: Registers and Schemas total and first content before and after, in the PR body.
      > 5 Dec 2026 (or-03, TESTING): not run, needs the sandbox reference stack (nginx, php-fpm, MariaDB, Redis), not built this run.
      > 5 Dec 2026 (or-x6): sandbox reference stack (nginx, php-fpm 8.4 static + opcache, MariaDB, APCu, Redis), Nextcloud 34, OpenRegister main b27d8e1c (after) against the same tree with this change's RegisterSchemaCard diff reverted (before), 8 registers of 5 schemas each. Four interleaved rounds (before, after, ...), 5 warm loads per page per round, nc-vue measureLoad; pooled medians over 20 loads:
      > - Registers: total 725.5 ms before, 732 ms after; first content 534 ms before, 494 ms after.
      > - Schemas: total 684 ms before, 658 ms after; first content 628 ms before, 542 ms after.
      > - Floor, core Dashboard in the same rounds: 546 / 545.5 ms total.
      > Totals move within the round-to-round spread (about 100 ms) at this card count; first content is earlier on both pages. No regression.
