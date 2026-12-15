> Finish: when every page config in shillinq's manifests declares `defaultSort` as a list (or has none), the PR is merged to main, and the list is checked on the pages named below, say finished and the worker creates accounts/done/fix-shillinq-default-sort.

# fix-shillinq-default-sort (found 15 Dec 2026 by jc-5 while covering inventory-lot-batch-expiry)

CnIndexPage reads a page's `defaultSort` as a LIST of `{field, order}` (nextcloud-vue CnIndexPage.vue prop `defaultSort`, type Array; undated or empty values sort last). Shillinq's manifests declare it as a STRING (`"defaultSort": "expiryDate"`, sometimes with a sibling `"defaultSortDirection"`) in 313 places across `src/manifest.json` and `src/manifest.d/*.json`. The string form is ignored: the Lots & Batches page showed lots in creation order (proved with a red Playwright spec, fixed for that one page in shillinq#3975, merged to feature/test-coverage).

Work:
1. Branch `feature/fix-default-sort` from main (build change/fix goes to main, no [skip ci], write MERGE PLEASE in the PR).
2. Turn each string `defaultSort` into `[{"field": "<key>", "order": "asc"|"desc"}]`, taking the order from a sibling `defaultSortDirection` when present (then remove that key; check `npm run check:manifest` accepts it). Use a small script that edits the JSON text in place so the diff stays minimal, then review the diff by eye.
3. A page whose string names a key that is not a column of that page: leave it out and list it in the PR.
4. Run `npm run check:manifest`, `npm run lint`, `npm run test:unit`, and the shillinq Playwright specs that read row order or the first row of an index (grep tests/e2e for `first()` on table rows after `goto`) on your own Nextcloud stack (cov-lane.md "Your Nextcloud stack"); fix specs that relied on creation order only when the new order is the spec's own (explain in the PR).
5. Check at least three pages by screenshot or text read: /inventory/lots, /cashflow/recurring, one more.
Also look at whether other fleet apps copy the same string form (`grep -rn '"defaultSort": "' src/manifest*.json` in each repo) and write the counts to accounts/FOR-RUBEN.md-free place: app-lanes/log/fix-shillinq-default-sort.md.
