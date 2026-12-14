# Lane or-main-quality-green (coordinator, 14 Dec 2026)

Self-contained one-off fix lane. OpenRegister `main` must stay green (accounts/BRANCH-MODEL.md), but its quality workflow is red on code that is already on main: merge-a (cc-7, COORDINATOR-QUEUE 2026-12-14T10:20:31Z) found that openregister#15844 (head 6c32869e, a 3-file PHP diff) runs every quality job red because of main itself: phpcs reports 58 files (line-length errors in MagicCrossTableReaderInterface, WebhooksController, FlowWebhookController and others, none of them in the PR) and stylelint fails on a PHP-only diff. Every PR to main that runs CI inherits these reds, so nothing can be merged "when CI is green".

## Do
1. Clone ConductionNL/openregister main (attach it with access push). Install as accounts/WORKER.md 'Composer in the cloud sandbox' says; `npm ci` for stylelint.
2. Reproduce exactly what the quality workflow runs (read `.github/workflows/` for the phpcs and stylelint steps and their arguments; run those commands, not your own variants). Record the failing file list.
3. Fix the reds on main's code, behaviour unchanged: phpcbf where it is safe, hand-wrap long lines, fix stylelint findings in `src/`. If stylelint fails for a reason in the workflow or config rather than in the code (for example it runs with no matching files on a PHP-only diff and exits non-zero), fix the config/workflow invocation instead and say why. Never add exclusions, baselines or `// phpcs:ignore` just to get green, never lower a rule's severity, never touch tests to skip them.
4. Branch `feature/fix-main-quality-green` from main; open ONE PR to main, title and head commit WITHOUT `[skip ci]` so the checks run. If it is large, split by tool (phpcs PR, stylelint PR), each from its own `feature/fix-...` branch.
5. When its checks run, read them. Green (apart from failures you can show are unrelated and pre-existing in another job) -> append `- <UTC> or-main-quality-green MERGE PLEASE openregister#<n> <sha8> (base main; fixes main's phpcs/stylelint reds) [skip ci]` to COORDINATOR-QUEUE.md. Still red on its own files -> fix and push again.
6. After that PR is merged: merge main into openregister#15844's branch (a merge commit WITHOUT [skip ci], so its quality suite re-runs) and, if green, append `- <UTC> or-main-quality-green openregister#15844 re-run green on main <sha8>; laptop merge may take it [skip ci]`.

Write `accounts/waiting/or-main-quality-green` while you wait for CI or the merge (WORKER.md step 6).

## Finished
The lane is finished when main's phpcs and stylelint jobs are green and #15844 has re-run (or is merged/closed). Then say finished, so the worker creates accounts/done/or-main-quality-green.
