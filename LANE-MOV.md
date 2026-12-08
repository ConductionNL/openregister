# Lane MOV: the demo movies (cloud, hourly)

Owner: the workspace-demo movie session. This routine keeps the movies moving while the laptop is offline.
It records and prepares. identity.conduction.nl is published by design-system's identity-worker workflow (every push to main, or dispatched); the Daily watch below may dispatch it on a mismatch.

## Each run

1. `git config --global user.name "Ruben van der Linde"; git config --global user.email ruben@conduction.nl`
2. Read `log/MOV.md` (this lane's log): the last handled line per source lane, and any open run.
3. If a run is open (an Image run you dispatched): `gh run view <id> -R ConductionNL/workspace-demo --json status,conclusion`.
   - Still running: write one line and stop.
   - Done, success: find its movie PR (`gh pr list -R ConductionNL/workspace-demo --search "recorded in run <id>"`). Check the log for jumps:
     `gh run view <id> --log | grep -E "opened by url|not listed|no visible way|did not take"`. Write the PR number,
     the length (`ffprobe`), and the jump lines to `log/MOV.md` as `READY-FOR-REVIEW <movie> PR <n> run <id>`. Do NOT merge it.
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
- op-connect (Nextcloud x OpenProject film, built by lane CB): dispatch only on the coordinator's relayed line ('coordinator: FOR workspace-demo: op-connect <lang> ...' with the SHAs checked), on the branch and demo that line names, `-f movie=op-connect`. English first, then Dutch. Report READY-FOR-REVIEW as usual; never merge or publish.
- woo-portal is recorded by the local WOO lane; leave it alone.

- Merge `chore/feedback-pins` into `feat/frankendesk-movie` before a Frankendesk dispatch; keep the Frankendesk pins.
- Never rebase a pushed branch. Never force-push.
- Use `timeout` on every git/gh network call.
- If nothing is new and nothing is open: write one line and stop within the first minute.

- State 2026-12-08: every film is published in NL and EN; op-connect has NO music (Ruben). Nothing is pending. Dispatch only on a new coordinator 'FOR workspace-demo:' line dated after 2026-12-08T00:00Z.
- Only one MOV routine runs at a time: if log/MOV.md shows another MOV run in the last 50 minutes, write one line and end.

## Daily watch (from 2026-12-08; runs once a day at 03:37 UTC, acct3)
1. New work: a coordinator line 'FOR workspace-demo: <movie> ...' dated after the last line in log/MOV.md -> dispatch as in 'Each run' above (record only; never merge, never publish identity).
2. Otherwise verify what is published: for each of demo-{kvk,zuiddrecht,baarn,ministry,frankendesk,woo-portal,op-connect}.{nl,en}.mp4, compare the Content-Length of https://identity.conduction.nl/movies/media/<file> with the size of preview/movies/media/<file> on ConductionNL/design-system main (`gh api repos/ConductionNL/design-system/contents/preview/movies/media/<file> --jq .size`). Also check that https://identity.conduction.nl/movies/ shows 7 'download>Nederlands' and 7 'download>English'.
3. On a mismatch, redeploy identity from the cloud: `gh workflow run identity-worker.yml -R ConductionNL/design-system --ref main` (Ruben approved, 8 Dec: the workflow stages design-system main and deploys the Worker; it also runs on every push to main). Check once, ~5 minutes later, with `gh run list -R ConductionNL/design-system -w identity-worker.yml -L 1`, then repeat step 2. Write one line to log/MOV.md: 'WATCH ok 14/14', or 'WATCH MISMATCH <files> -> redeploy run <id> -> ok/still <files>'.
4. Push and end. Use timeout on every network call.
