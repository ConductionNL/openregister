> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane MOV: the demo movies (cloud, daily at 03:37 UTC)

Owner: the workspace-demo movie session. This routine keeps the movies moving while the laptop is offline.
It records and prepares. identity.conduction.nl is published by design-system's identity-worker workflow (every push to main, or dispatched); the Daily watch below may dispatch it on a mismatch.

## Each run

1. `git config --global user.name "Ruben van der Linde"; git config --global user.email ruben@conduction.nl`
2. Read `log/MOV.md` (this lane's log): the last handled line per source lane, and any open run.
3. If a run is open (an Image run you dispatched): `gh run view <id> -R ConductionNL/workspace-demo --json status,conclusion`.
   - Still running: write one line and stop.
   - Done, success: find its movie PR (`gh pr list -R ConductionNL/workspace-demo --search "recorded in run <id>"`). Check the log for jumps:
     `gh run view <id> --log | grep -E "opened by url|not listed|no visible way|did not take"`. Write the PR number,
     the length (`ffprobe`), and the jump lines to `log/MOV.md` as `READY-FOR-REVIEW <movie> PR <n> run <id>`, then go on with 'Review and publish' at the end of this file.
   - Done, failure: grep the log for `FAILED|stopped|Refused|Not on the instance|Could not resolve` and write them to
     `log/MOV.md` as `FAILED <movie> run <id>: <lines>`, plus a `FOR <lane>:` line to the lane that owns the cause.
4. Read `log/KC.md` and `log/KPB.md` (and `log/BHP.md`, `log/RHP.md`, `log/FD3.md` when they are active) for
   `FOR workspace-demo` lines newer than the last handled one.
5. For a new pin line: clone workspace-demo branch `chore/feedback-pins` (La Frankendesk: `feat/frankendesk-movie`),
   check each new pin is ahead of the current one (`gh api repos/ConductionNL/<app>/compare/<old>...<new>`; take the
   newest), edit `demos/<demo>/apps.env`, commit `chore(<demo>): <app> <sha8> (<lane>) [skip ci]` with the trailer
   `Assisted-by: ClaudeCode:claude-opus-5-5` (no Co-Authored-By), push, and dispatch one recording:
   `gh workflow run image.yml -R ConductionNL/workspace-demo --ref <branch> -f demo=<demo> -f movie=<movies>`
   (kvk: `demo=kvk movie=kvk`; Zuiddrecht/Baarn: `demo=zuiddrecht movie="zuiddrecht baarn"`; ministry: `demo=ministry movie=ministry`).
   Write `DISPATCHED <movie> run <id> on <sha> for <lane line>` to `log/MOV.md`.
6. One dispatch per movie at a time. Never cancel a run you did not start. Publish identity only through design-system's identity-worker workflow.
7. Commit `log/MOV.md` to `kvk-demo/state` and push. End.

## Rules

- KvK: dispatch kvk ONLY on the coordinator's relayed line 'coordinator: FOR workspace-demo: kvk DOSSIQ_REF=<sha>' (the KRX header-actions fix), and only if log/MOV.md shows no newer local kvk dispatch: pin that DOSSIQ_REF on chore/feedback-pins, dispatch `demo=kvk movie=kvk`, report READY-FOR-REVIEW. Otherwise do NOT dispatch kvk at all. Ruben decided on 7 Dec that the final KVK take is recorded and published by the local movie session; #13c lines no longer trigger a recording.
- op-connect (Nextcloud x OpenProject film, built by lane CB): dispatch only on the coordinator's relayed line ('coordinator: FOR workspace-demo: op-connect <lang> ...' with the SHAs checked), on the branch and demo that line names, `-f movie=op-connect`. English first, then Dutch. Then 'Review and publish' as for every take (no Euro-Office zoom; no music, Ruben).
- woo-portal is recorded by the local WOO lane; leave it alone.

- Merge `chore/feedback-pins` into `feat/frankendesk-movie` before a Frankendesk dispatch; keep the Frankendesk pins.
- Never rebase a pushed branch. Never force-push.
- Never close an issue opened by someone other than rubenvdlinde (Ruben, 10 Dec 2026). For other people's issues write 'Refs #n' (never Fixes/Closes/Resolves, which auto-close on merge), comment on the issue when the fix lands, and let the author close it. If you closed one, reopen it with a one-line comment.
- Use `timeout` on every git/gh network call.
- If nothing is new and nothing is open: write one line and stop within the first minute.

- State 2026-12-08: every film is published in NL and EN; op-connect has NO music (Ruben). Nothing is pending. Dispatch only on a new coordinator 'FOR workspace-demo:' line dated after 2026-12-08T00:00Z.
- Routines (12 Dec 2026, evening): the live one is trig_01XqDYvoQApsDPer6UTuJGpJ ('cloud movie watch MOV (daily)', 03:37 UTC) on the Danny Deploy account. trig_012kZTX7kXLmNJRQ66ob9FBc on the previous account is at its weekly limit until 19 Dec; if both run, the second sees a MOV line under 50 minutes old and ends with one line. After an account switch: list routines on the new account, create this one there if missing, never run two.
- Only one MOV routine runs at a time: if log/MOV.md shows another MOV run in the last 50 minutes, write one line and end.

## Daily watch (from 2026-12-08; runs once a day at 03:37 UTC, acct3)
1. New work: a coordinator line 'FOR workspace-demo: <movie> ...' dated after the last line in log/MOV.md -> dispatch as in 'Each run' above on `main` with `-f push=false -f review_branch=true` (one run per language the line names; both, if it names none). Then, in the same session, wait for it in the FOREGROUND in blocks under the 10-minute tool limit: repeat `timeout 540 gh run watch <id> -R ConductionNL/workspace-demo --exit-status --interval 60; gh run view <id> -R ConductionNL/workspace-demo --json status --jq .status` until it is `completed` (at most 7 blocks). Do NOT use the Monitor tool or a background task and do NOT end your turn while waiting: a routine session that ends its turn may never be woken again. Then go on with 'Review and publish' below. If it is not done after 7 blocks, write `DISPATCHED ... still running` and end.
0. Before anything else: a `DISPATCHED <movie> ... run <id>` line in log/MOV.md with no later `PUBLISHED`/`HELD`/`FAILED` line for that run is unfinished work. Review and publish it first (the run's artifact stays 90 days).
2. Otherwise verify what is published: for each of demo-{kvk,zuiddrecht,baarn,ministry,frankendesk,woo-portal,op-connect}.{nl,en}.mp4, compare the Content-Length of https://identity.conduction.nl/movies/media/<file> with the size of preview/movies/media/<file> on ConductionNL/design-system main (`gh api repos/ConductionNL/design-system/contents/preview/movies/media/<file> --jq .size`). Also check that https://identity.conduction.nl/movies/ shows 7 'download>Nederlands' and 7 'download>English'.
3. On a mismatch, redeploy identity from the cloud: `gh workflow run identity-worker.yml -R ConductionNL/design-system --ref main` (Ruben approved, 8 Dec: the workflow stages design-system main and deploys the Worker; it also runs on every push to main). Check once, ~5 minutes later, with `gh run list -R ConductionNL/design-system -w identity-worker.yml -L 1`, then repeat step 2. Write one line to log/MOV.md: 'WATCH ok 14/14', or 'WATCH MISMATCH <files> -> redeploy run <id> -> ok/still <files>'.
3b. Docs watch (added 10 Dec 2026, after the React 19 rollout): for each repo in openregister(main) opencatalogi integriq filinq thematiq(main) launchpad(main) stackiq larpinq dossiq pipelinq shillinq learniq decidiq buildiq keepiq hermiq humaniq versioniq planninq portaliq (base development unless marked), check two things through the GitHub API only (the sandbox cannot reach conduction.nl):
   a. `gh api "repos/ConductionNL/<r>/contents/docs/package.json?ref=<base>" -H "Accept: application/vnd.github.raw"` lists react ^19 and @conduction/docusaurus-preset ^3.54 or newer;
   b. the newest documentation.yml run on <base> with event push or workflow_dispatch has its 'Deploy Documentation' job completed/success (`gh api repos/ConductionNL/<r>/actions/runs/<id>/jobs`). A pull_request run never deploys and does not count.
   Write one line: 'DOCS ok 20/20', or 'DOCS <r>: <what is wrong>' per repo. Do not fix anything here; add a 'FOR coordinator: docs <r> ...' line instead.
4. Push and end. Use timeout on every network call.

## Review and publish (a recorded take; Ruben approved cloud publishing, 8 Dec 2026)
Do exactly what the local session did. When in doubt, do NOT publish: write `HELD <movie> <lang> run <id>: <why>`.
1. `gh run download <id> -R ConductionNL/workspace-demo -n movies-<demo> -D ~/take` (named after the demo: kvk, zuiddrecht, ministry, frankendesk, woo; op-connect records on ministry). In a workspace-demo clone run `cd movies && npm ci`, then per mp4:
   `node lib/review.js <mp4> <record.log> --out ~/review-<name> --zoom <t>`, with `<t>` 1 s before a Euro-Office editor appears (find it on the sheet; no zoom for woo-portal and op-connect). Exit 1 means the log failed: HELD.
2. Read every image it lists (the Read tool shows PNGs). The take passes only if ALL hold:
   - no blank white page, loading skeleton, spinner or 'Loading' text between screens for more than one 2 fps frame;
   - Euro-Office shows its ribbon (tabs and buttons), and the zoom shows no 'Document wordt geladen' notice and no 'Nieuw/New' tip;
   - the review JSON's `fails` is empty; the captions and the closing are in the take's language;
   - KVK only: Fenna's last page reads 'Afgerond' with 'Behandeld door'.
3. Passed: publish in both places.
   a. workspace-demo: branch from main, replace the matching file in `docs/movies/` (keep its existing name), PR, `gh api -X PUT repos/ConductionNL/workspace-demo/pulls/<n>/merge -f merge_method=squash`.
   b. design-system: branch from main, copy the mp4 to `preview/movies/media/demo-<name>.<lang>.mp4`, update that language's `<dt>` line in the card in `preview/movies/index.html` (length m:ss, take time, run id, workspace-demo sha8), PR, `gh pr merge --squash --admin` WITHOUT `[skip ci]` in the subject: the push to main runs identity-worker.yml, which publishes identity.conduction.nl.
   c. The served check runs in the deploy itself (the sandbox proxy blocks identity.conduction.nl): find the identity-worker run your merge started (`gh run list -R ConductionNL/design-system -w identity-worker.yml -L 1`), wait for it in the foreground (9-minute blocks), and read its step 'Check every movie is served as deployed' (`gh run view <id> --log | grep -E 'ok   demo-|DIFF demo-'`). Your file must read `ok` with its size. On DIFF or a red run, dispatch identity-worker.yml once and read it again; still wrong: log it and HOLD nothing further. Log `served=ok (run <id>)`.
4. Write `PUBLISHED <movie> <lang> run <id> ws#<n> ds#<n> served=ok` or `HELD ...` to log/MOV.md. The coordinator reads the log.

