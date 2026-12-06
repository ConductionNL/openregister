# The dashboard's Objects by Schema table gets its rows in batches

## What was wrong

The OpenRegister dashboard shows an Objects by Schema table widget with one row per
schema that holds objects or is listed. On a fleet install (dossiq + pipelinq) that is
~380 rows, all rendered in the task that runs when the dashboard panels answer: a
255-317 ms long task during the page load, for a widget tile that shows about eight
rows without scrolling.

## What changes

- The table gets its first 24 rows with the answer and every next 24 when the browser
  is idle (`renderInBatches`, at the latest after 200 ms), until it holds every row.
- New chart data keeps at least the rows already shown; leaving the page stops the
  batches.
- `renderInBatches` moves from the register view to `src/services/renderInBatches.js`,
  shared by the register page's schema cards and this table.

The same rows in the same order end up in the table; its sorting and row clicks are
unchanged.

## Out of scope

- The other dashboard widgets (KPI cards, Objects by Register: ~30 rows, the pie).
