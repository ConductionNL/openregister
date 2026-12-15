## 2026-12-14T18:31:39Z cb-8
- Read main run 49313137324 (latest completed with jobs; 18:16Z runs cancelled). Red: eslint, phpcs, phpmd, psalm, phpstan, Hydra Gates, check:schema-l10n (dossiq#9962), format (dossiq#9964 merged), check:debt-ratchet, Quality Report.
- phpcs: 3 line-length errors -> dossiq#9965. eslint: 2 errors -> dossiq#9966.
- Next: psalm (exit 255 per COMMON.md), phpstan, phpmd, check:debt-ratchet (+2 eslint disables, +5 phpmd, +3 phpunit skips, +3 psalm per cb-5), Hydra gates (24 after gate-4). vendor cached at ~/w/vendor-dossiq-88f52488a87e only in this sandbox.
