# Lane gate53-cn-templates (coordinator DECIDED 17 Dec 2026)

Ruben van der Linde (owner of the ConductionNL GitHub organisation) delegated this decision to the pool coordinator. Decide everything yourself, never ask. Rules: accounts/WORKER.md and accounts/BRANCH-MODEL.md (git identity Ruben van der Linde <ruben@conduction.nl>, no AI trailers, no [skip ci], never force-push).

Problem (queue 17 Dec 13:43:58Z main-green-pipelinq, 13:49:52Z main-green-dossiq, 14:03:04Z env-green-launchpad-frontend): Hydra gate 53 (effective-manifest-crossref) in ConductionNL/.github `hydra-gates/` builds each app's effective manifest with a vendored expandPageTemplates / build_effective_manifest.js that does not know nextcloud-vue's built-in `cn:*` page templates (nextcloud-vue `src/pageTemplates/`, for example `cn:organisation-detail` in organisationDetail.js) nor their `{{...list}}` spread params. It reports "unknown templateRef cn:..." and drops a page that works at runtime. Red on pipelinq, dossiq and launchpad main; any app using `cn:*` refs is hit.

Task, repo ConductionNL/.github, base main, branch feature/fix-gate53-cn-templates:
1. Read gate 53's code and how it vendors expandPageTemplates. Compare with nextcloud-vue development `src/pageTemplates/` (and its expand function, spread params included).
2. Make gate 53 resolve `cn:*` templateRefs the way the library does: vendor the library's built-in page templates and expansion (a sync script plus the vendored copy, like the manifest schema sync, is preferred over hand copies), so a `cn:*` ref that the library knows passes and an unknown one still fails. Do not weaken the gate: an unknown non-library ref stays an error.
3. Add a test fixture for a manifest using `cn:organisation-detail` (pass) and `cn:does-not-exist` (fail). Run the hydra-gates tests and gate 53 against pipelinq, dossiq and launchpad main locally; report before/after counts.
4. Open ONE PR to main, non-draft when green (draft while unfinished; READY line per WORKER.md). Do not touch .github#1094 (schema 2.251.0 vendor, separate).
Finished when the PR is open and ready: write the done file.
