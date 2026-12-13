> **HALT (Ruben, 13 Dec 2026).** All lanes stop for the move to one coordinator account plus a worker pool (ConductionNL/openregister branch sig-pipeline/state, accounts/ROSTER.md). Unless your routine prompt says `WORKER=` (a pool worker, accounts/WORKER.md on sig-pipeline/state, which then works this lane): push any unpushed work to its own branch, release your leases, log one HALTED line, and end.

# Lane FRK: publish the re-recorded La Frankendesk film (NL + EN), and the ministry loose ends

Ruben (12-13 Dec 2026): continue through the night, decide everything yourself. The laptop's WSL keeps crashing, so this runs in the cloud.

## State
- Hand-backs (sig-pipeline/state COORDINATOR-QUEUE.md lines 12354-12709) asked for frankendesk on portaliq 3f813ab2, dossiq 0f0d044f, openregister 7240c526.
- workspace-demo PR #298 (branch `chore/frankendesk-film-pins`, c3bd4b35) moves `demos/frankendesk/apps.env` to those pins. It is OPEN.
- Takes recorded on that branch, both `completed success`: Image run 49027538178 (dispatched first, probably en) and 49027541398 (probably nl). Confirm the language from each run's inputs.
- Ministry is already published on newer pins (workspace-demo #294, design-system #1502). Two loose ends: its card's Remake-it link still points at a4d23241 (it must be b9418059), and workspace-demo has no `docs/movies/ministry-movie.en.mp4` (copy design-system `preview/movies/media/demo-ministry.en.mp4`, sha256 46477f4c...).

## Do (the recipe is workspace-demo `docs/MOVIES.md`: Review a take, Publish a movie)
1. Download the `movies-frankendesk` artifact of each run (`gh run download <id> -R ConductionNL/workspace-demo`).
2. Review each take with `node movies/lib/review.js <mp4> <record.log> --out <dir> --zoom <s>` (in a workspace-demo clone, `cd movies && npm ci` first; zoom 1 s before Euro-Office opens). Check every review item in MOVIES.md, and that each caption matches what is on screen (read the contact sheet).
3. If a take fails because a screen changed: fix `movies/frankendesk/movie.js` on #298's branch and record again (Image workflow, `-f movie=frankendesk -f movie_lang=<lang>`, push=false, review_branch=true). If OpenRegister is the cause, try cfee18fc (what ministry runs on).
4. When BOTH takes pass: merge #298; a workspace-demo publish PR (docs/movies frankendesk copies + ministry-movie.en.mp4); a design-system PR (`preview/movies/media/demo-frankendesk.{en,nl}.mp4` each under 25 MiB, poster, the card's dt lines and Remake-it pin moved to the recorded commit, and the ministry Remake-it link to b9418059). Merge both, then `gh workflow run identity-worker.yml -R ConductionNL/design-system --ref main` (never a plain wrangler deploy). Check the served files on identity.conduction.nl/movies/media/ are byte-identical (sha256) to design-system main.
5. If a take can't pass: publish nothing (the old film stays online), and write why.
6. Append to `COORDINATOR-QUEUE.md` on openregister `sig-pipeline/state` one line: the hand-backs handled (published, with SHAs) or blocked (reason). `[skip ci]`.
7. Write DONE as the LAST line of log/FRK.md when finished.

## Rules
Merges: `gh pr merge <n> -R ConductionNL/<repo> --admin --squash --subject "<title> (#<n>) [skip ci]" --body "<one line>"`. No Co-Authored-By, no Signed-off-by. Never touch ConductionNL/.github. Kill by PID only. Keep gh calls few. Brand material is mock-up only.
