# Lane stale-pr-triage-<part> (Ruben, 18 Dec 2026): land or close the old ready PRs

Read accounts/WORKER.md first. 210 non-draft PRs into main in the fleet repos do not merge, 127 of them opened before 10 Dec. Each is finished work that has not landed. Your part: the repos in REPOS.
For every open non-draft PR into main created before 2026-12-10 in those repos (`gh api "repos/ConductionNL/<repo>/pulls?state=open&base=main&per_page=100"`):
1. If main already has the change or a newer equivalent (search main's log and files for its key change), comment why and write `WITHDRAWN <repo>#<n> superseded by <sha or PR>` in COORDINATOR-QUEUE.md. The coordinator closes it.
2. If it is still wanted, merge origin/main into its branch (never rebase or force-push), fix its own red checks (bin/no-new-red.sh <repo> <n> names them), push. One push per PR.
3. If it cannot be saved in about 20 minutes (large conflicts, design no longer matches the boards), write `WITHDRAWN <repo>#<n> stale: <one-line reason>` and move on.
Log one line per PR in accounts/lastrun/$LANE. Write the run's tally (landed-ready, withdrawn, left) as a NOTE in COORDINATOR-QUEUE.md. Never touch .github PRs, zaakafhandelapp, Softwarecatalogus, or openregister #9880 #10464 #10466 #10280 #10281 #11622.
