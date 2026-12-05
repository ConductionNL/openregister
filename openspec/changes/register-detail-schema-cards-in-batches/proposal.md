# The register page mounts its schema cards in batches

## What was wrong

The register detail page shows one card per schema of the register (title, actions
menu, two statistics, a pie chart that already waits until it is near the viewport).
Every card mounted in the same render. A register of a fleet install lists ~150-200
schemas (dossiq 198, pipelinq 147), so mounting the grid was one long task of
500-720 ms during the page load: the dossiq register page took 1371 ms against
1092 ms for a register with four schemas, and its first content came after that task.

## What changes

- The page mounts the first 24 cards at once and every next 24 when the browser is
  idle (requestIdleCallback, at the latest after 200 ms), until every card is mounted.
- When the schema list changes (a refresh), the page keeps at least the cards it
  already showed. Leaving the page stops the batches.

Nothing else changes: the same cards in the same order, the empty and loading states
as before.

## Out of scope

- The cards' content and the pie charts (already mounted near the viewport).
