# Lane ci-report-rest-<part> (Ruben, 17 Dec 2026): the CI backlog report's last open items

Read accounts/WORKER.md first. Background: a colleague's measurement (15-16 Dec) of ConductionNL Actions. Done already: ADR-142/144/145, ci-trim (docs path-gated), draft-no-ci, ci-report-github (.github#1095 supersession check, #1096 backport, #1097 release blob-less, #1098 staging; Ruben merges those), ci-report-apps (merge-hygiene shallow, release concurrency, nextcloud-vue one-job release, openregister suites by changed paths). These items are still open.

## PART=ncvue (ConductionNL/nextcloud-vue, base development, branch feature/ci-report-rest)
1. 'Documentation (Dev)' fails on every push to development, in the styleguide install-and-build step (latest runs 17 Dec 09:08Z and 11:00Z). Read the failing log (`gh run list -R ConductionNL/nextcloud-vue -b development -w "Documentation (Dev)" -L 1`, then `gh run view <id> --log-failed`), reproduce the styleguide build locally, fix the cause.
2. Code Quality on development: Playwright shards 1 and 6 were red on both development pushes inspected on 16 Dec. Check the latest development run; if any Playwright shard is still red, fix the test or the component (never skip or delete a test to get green; a flaky wait gets a real condition).
One PR, non-draft when both are green locally.

## PART=canary (ConductionNL/.github, base main, branch feature/ci-report-canary; start after .github#1098 merged, else write a waiting file and take another lane)
PHPUnit canary for the full matrix (towards beta/stable only; main already runs one leg per ADR-142): one leg first, the other legs only when it passes; keep fail-fast: false on the legs that do run. #1098's body notes the phpunit job would have to be duplicated; find the smallest form (a reusable workflow file for the phpunit job called twice, or a matrix-include on a needs-chain) and prove it with quality-selftest / test-tier-gating-fixture. Also gate Playwright's full shard set on the canary towards releases. Ruben merges .github PRs: open non-draft and write `MERGE PLEASE (Ruben) .github#<n>` in COORDINATOR-QUEUE.md.

## PART=mirror (ConductionNL/.github, base main, branch feature/ci-report-mirror)
The shared mirror-to-codeberg workflow (paused while Codeberg's quota is full) retries three times on 'Forgejo: Quota exceeded'. Make it stop at the first quota rejection without retrying and end as a notice (not a failure), so re-enabling it later cannot produce hundreds of red runs. Do not re-enable it. Same MERGE PLEASE (Ruben) rule.

## PART=measure (ConductionNL/.github, base main, branch feature/ci-report-measure)
A scheduled workflow (daily 05:00 UTC) that records the previous 24 hours of Actions for the ConductionNL organisation through the REST API: runs per workflow, outcome and trigger; cancelled share; queued at measurement with the oldest age; sampled runner-minutes per workflow (10 runs per workflow and outcome, jobs' completed_at minus started_at). Write the result as a job summary plus one JSON artifact. Targets to show beside the figures: under 350 runner-hours a day, under 20% cancelled, release queue wait under 5 minutes. Use only GITHUB_TOKEN-readable data, or a secret that already exists; no new secrets. Same MERGE PLEASE (Ruben) rule.

Touch accounts/done/$LANE when your PR is open.
