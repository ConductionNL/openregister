# Bringing stable2.1 (and beta) fixes into main

`stable2.1` forked from main on 2026-10-30 and holds 179 commits whose patch is not on main (beta is fully inside stable2.1). `ledger.tsv` lists each with its family, how much of its added code already exists on main (`content_on_main`: PRESENT >= 80 %, PARTIAL 30-80 %, MISSING < 30 % of added lines found verbatim on main), and whether its diff applies to main as text. Main restructured a lot of this code, so MISSING often means "rewritten", not "absent".

## A lane's job (one family)

For every commit of your family (`git show <commit>`), decide one of:

- **present**: main already has the behaviour. Proof is a file:line on main and, where one exists, the test on main that pins it.
- **ported**: main lacked it; your PR adds it, adapted to main's current code, with a test.
- **obsolete**: a release chore (version bump, release commit), a revert of something never on main, or superseded by a different design on main; say which.

Security fixes (anything from the #7908 review, or-a-*, or-b-*, oc-*) get extra care: read the guard on main and the call paths that reach it; "present" needs the guard on every path the stable fix covered.

## Output

- Forward-port PRs against `main`, small (about 1,500 changed lines max), titled by what they fix, body listing the stable2.1 commits they carry and their verification (php -l, phpstan on changed lib files, the touched tests, `vendor/bin/phpunit --no-coverage tests/Unit/Architecture/ComponentDependencyRulesTest.php`, `python3 tools/sig/modularity_check.py --check`). Branch names `port/s21-<family>-<topic>`. Commit messages carry `[skip ci]`.
- One report PR per family: branch `port/s21-<family>-report`, adding `reports/<family>.md` to THIS branch (base `port/stable2.1-ledger`), with one line per commit: `<commit> | present / ported / obsolete | proof or PR`.
- Never merge. No PushNotification, no routines.
