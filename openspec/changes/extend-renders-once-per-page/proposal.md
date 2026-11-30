## Why

A list read with `_extend[]=caseType` renders the extended object once per row.
On dossiq's My work page, 100 cases point at one case type, so that one case
type was rendered 100 times: 58 ms of the answer's ~155 ms CPU, and the read
took 274-333 ms against the 100 ms API budget.

## What Changes

- Within one page render (`RenderObject::renderPage`), an extended object with
  nothing further to extend is rendered once per uuid, depth and cycle state.
  The other rows get that first rendering; each row's own link exposure is
  still applied.
- An extend that reaches further (`status.next`, `all`) still renders per row,
  because its rendering walks the row's own path.
- A single object read and the next page render as before. The read check on
  extend targets runs in `getObject()`, before any rendering, so it is
  unaffected.
- The PERF-8 page-render flag is now the page's extended-render store being set
  (`pageRenderActive()`); start and end of a page render are unchanged.

## Impact

- Affected specs: `object-interactions` (one added requirement).
- Affected code: `lib/Service/Object/RenderObject.php`.
- API: answers are byte-identical, `syncWatermark` aside (checked on five
  extend shapes).
