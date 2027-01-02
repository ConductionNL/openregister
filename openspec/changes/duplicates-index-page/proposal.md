# Proposal: duplicates-index-page

## Why

The Duplicate Candidates page (`/duplicates`) was a hand-built view, `DuplicatesIndex`, with its own table, pager and register/schema selection. Every other list in OpenRegister is a shared index page, so this one looked and behaved differently (story ConductionNL/openregister#21763, from #21664).

## What changes

- `/duplicates` is a manifest `type: "index"` page over the `endpoint` source on `duplicate#index`. The reader picks the register and schema (`sourcePicker`), and the endpoint url takes them as path tokens (`/api/objects/duplicates/{register}/{schema}`).
- The columns are Object A, Object B, Score and Matched on. Merge is an `open-modal` row action that opens `MdmMergeWizardModal` for the row's pair. After a merge the modal signals `cn:page:refresh`, so the merged pair leaves the list.
- `duplicate#index` gives each pair an `id`, `<objectA>:<objectB>`, so the list keys its rows.
- `DuplicatesIndex.vue` and its spec are deleted. `@conduction/nextcloud-vue` moves to 2.313.0-dev.97, which carries the path tokens (nextcloud-vue#3809) , the source picker (nextcloud-vue#3870) and the session pick (nextcloud-vue#3988).

## Impact

The page, the manifest, the registry, the merge modal and one controller method. No data change. A link `/duplicates?register=<slug>&schema=<slug>` still opens on that pair of lists; the picker reads slugs.
