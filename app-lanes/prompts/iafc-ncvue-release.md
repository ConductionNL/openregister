# Lane iafc-ncvue-release: prepare a nextcloud-vue release containing the flow canvas (22 Dec 2026)

ConductionNL/nextcloud-vue. #3640 (external note author) and #3641 (full flow canvas) are merged into `development`. openregister #16650 and integriq #5019 (the new flow screens) need a released nc-vue version that contains them.
1. Follow the repo's own release/promotion procedure (read its CLAUDE.md, docs and workflows, and the memories on releases if you have them).
2. Open the development → beta promotion PR the way the repo does it, and make sure it is green.
3. Do NOT merge into `beta` or `main` and do NOT publish to npm yourself: `--admin` covers development only. Write in `app-lanes/prompts/iafc/RESULTS.md` the PR number and exactly what a maintainer must do to release.
4. Once a release exists, the coordinator bumps openregister's `@conduction/nextcloud-vue` pin, and integriq's if it has one, in #16650/#5019.
When the promotion PR is open and green, create `accounts/done/iafc-ncvue-release` and say finished.
