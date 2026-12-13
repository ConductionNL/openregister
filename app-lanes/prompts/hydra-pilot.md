# Lane hydra-pilot (Ruben, 13 Dec 2026)

Goal: prove that Hydra's pipeline runs inside a Claude cloud session, including its own Nextcloud with a browser. Plan: accounts/HYDRA-ON-CLOUD.md. Log every step with UTC time in `app-lanes/log/hydra-pilot.md` (push after each step; the next run continues from the log). Rules of accounts/WORKER.md apply (identity, trailer, no Co-Authored-By, [skip ci] on state-branch commits, never force-push, kill by PID, never zaakafhandelapp or Softwarecatalogus).

Evidence rule: a step counts only with its real output in the log (command, exit code, the test runner's pass/fail counts, URLs answered with HTTP status). "Verified" without output is not evidence. If something cannot run in this session, say exactly what and why; never fake it.

## Part A: Nextcloud + browser in the session
1. Read hydra's `images/nextcloud-test/Dockerfile`, `images/builder/Dockerfile` and `scripts/run-quality.sh` (ConductionNL/hydra main) to see what the containers installed.
2. Install natively in this session what is needed: PHP 8.3 with the Nextcloud extensions, composer, a database (Postgres if it installs, else SQLite), a Nextcloud server checkout of the branch the target app supports, OpenRegister and the target app. Start it (php -S or apache) and show `status.php` answering 200.
3. Install Playwright with Chromium and run ONE existing e2e spec of the target app against that Nextcloud. Log the runner's summary line.
4. Run the target app's PHPUnit suite (or its unit subset) against it and log the summary.
5. Turn what worked into `scripts/cloud/bootstrap-nextcloud.sh` on a branch `feat/cloud-bootstrap` in ConductionNL/hydra; open a PR to its integration branch (read hydra's CLAUDE.md for which); body ends with an AI-assistance disclosure. Do not merge.
Record wall time per step: it decides whether every stage can afford its own Nextcloud.

## Part B: one issue through every stage
Target: one small open issue labelled `build:queued` (or `ready-to-build`) in a small fleet app (planninq, larpinq or versioniq first). If none exists, pick one open, well-scoped issue there and say why. Follow hydra CLAUDE.md for each stage and its labels on the ISSUE:
1. build (persona Al Gorithm): implement on a branch, push early;
2. gates: `diff-check.sh` / `run-hydra-gates.sh` style static checks, then PHPUnit and the browser test on the session's Nextcloud;
3. code review (persona Juan Claude): review the diff, apply only bounded fixes;
4. security review (persona Clyde Barcode): semgrep, gitleaks, trivy plus a read of the diff;
5. verdict: go / no-go in the PR body. Do NOT merge; a human merges. Without `yolo`, end at `ready-for-review` (or the current CLAUDE.md name).
Note which GitHub identity each step ran as (`gh api user --jq .login`).

## Report
Write `accounts/hydra-pilot/REPORT.md` (no benchmark figures, no account emails): per step what worked, the evidence, wall time, what failed and the fix, and what the stage lanes need. Then draft the ADR "Hydra on the Claude cloud stack" as a PR in ConductionNL/hydra (openspec ADR format of that repo), including the accepted losses (egress allowlist, uid drop, OpenRegister flow control). Do not merge. When both exist, say the lane is finished.
