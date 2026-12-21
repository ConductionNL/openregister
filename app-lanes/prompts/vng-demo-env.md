# Lane vng-demo-env: a demo environment that runs from one script (for the early-2027 demonstration)

Early 2027 Ruben demonstrates iteration 1 of the VNG assignment "Nextcloud archiefwaardige opslag" live, on his laptop, from a script. The script exists but has never run end to end and predates the D2 and D5 work. Make it complete and prove it in CI.

## Where
- Private repo https://github.com/ConductionNL/vng-archief-werk (read `STATE.md` first): `env/ceph-env.sh` (`up`, `seed`, `down`, `destroy`, `status`, `aws`, `occ`, `fileid`), `env/secrets.env.example`, `demo/reset.sh`, `demo/aws.sh`. If you cannot access this private repo, stop and say so in COORDINATOR-QUEUE.md; do not recreate it elsewhere.
- The public app and its CI setups: https://github.com/ConductionNL/archiefmeta (`.github/workflows/d2-acceptance.yml`, `d5-acceptance.yml`, `demo-video.yml`, `tests/Integration/`, `tests/Demo/record.mjs`, `resolver/`, `docs/project/installatie.mdx`). Reuse what they do; the demo must show the same things as the video (`docs/project/demo.mdx`).

## Do
1. Fill the aws-cli digest (`AWS_DIGEST_PLACEHOLDER`) and check every pinned image still pulls.
2. Extend the environment so it can show everything from the video: archiefmeta from `development` with the storage lock on, a separate destruction account on Ceph RGW that may bypass GOVERNANCE (and a COMPLIANCE-locked object for the refusal), the resolver from `resolver/` running next to Nextcloud and fed by archiefmeta, an S3 external mount and a local mount for the storage moves, Erik's XENA demo served at `/xena/` as before, and seed data like the video (fictitious municipality Zuiddrecht). Keep the script idempotent, names prefixed as now, `destroy` removing only what it created.
3. Add `.github/workflows/demo-env.yml` (workflow_dispatch and push) that runs `destroy`, `up`, `seed`, then a smoke test per demo step (the Archive tab data via OCS/WebDAV, a refused delete returning 403, a destruction removing all versions, the record id unchanged after a storage move, the resolver redirect), with secrets generated in the job (never committed). Run it until green.
4. Write `demo/RUNBOOK.md` in the repo: the demo steps in Dutch, in the order of the video, with the commands, without any password (refer to `env/secrets.env`).

## Deliver
Branch `demo-env-2027` in vng-archief-werk, PR to `main`, opened as a DRAFT and kept a draft (the coordinator merges). When the workflow is green: `- <UTC> vng-demo-env (pool <worker>) READY vng-archief-werk#<n>` in COORDINATOR-QUEUE.md, `accounts/done/vng-demo-env`, and say finished.

## Rules
No AI trailers in commits or PRs. Never name MetaVox, DoCoNEXT or RegVox. No credentials in any commit. No em-dashes in prose. Kill processes by PID only. Do not touch any nextcloud/* repository.
