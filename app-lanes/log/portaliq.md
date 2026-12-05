# portaliq app lane log
- 2026-12-05T11:54:10Z PHASE 1 BUILD (scope: every open change of portaliq development fd7253ea: cosign-waits-on-the-case, instance-loopback-self-calls, submit-creates-the-case-directly; 4 open tasks)
- 2026-12-05T11:54:10Z BUILD nothing startable: submit-creates-the-case-directly 4.3/5.5 wait for the drain to report zero on the demo hosts (instances outside the sandbox; a fresh instance always reports zero, 2 Dec pq-live); cosign-waits-on-the-case T05 waits on 4.3; instance-loopback-self-calls T5 is the :8090 Apache Listen removal on the workspace-demo host (portaliq side verified 2 Dec). All four left open with their reason in tasks.md.
- 2026-12-05T11:54:10Z PHASE 2 BOARD COMPARISON: no screen touched by an open task; nothing to compare.
- 2026-12-05T12:10:28Z PHASE 3 TESTING: check:strict + npm run lint on development fd7253ea were red (psalm/phpstan 1, phpcs 13 errors in 8 files, phpunit 1 warning, eslint 8 errors); fixed and merged portaliq#3612 (37e4e7cc, [skip ci]): PHPUnit 7296 OK no warnings, psalm/phpstan clean, phpcs 0 errors on touched files, eslint 0 errors. phpmd structural debt (class size/complexity) left as is. No e2e or live task of the open changes runnable in the sandbox (all wait on demo hosts / :8090).
- 2026-12-05T12:10:28Z PHASE 4 ARCHIVE: no change has all tasks ticked (cosign-waits-on-the-case T05, instance-loopback-self-calls T5, submit-creates-the-case-directly 4.3/5.5 open, external). Nothing archived.
DONE
- 2026-12-05T12:10:50Z OVERFLOW run start
- 2026-12-05T12:12:55Z START OVERFLOW dossiq/attention-reasons-in-the-readers-language branch app-lane/portaliq/attention-reasons-in-the-readers-language (all tasks ticked; archive + source-catalogue fix)
- 2026-12-05T12:13:26Z PR dossiq#8244 OVERFLOW attention-reasons-in-the-readers-language archived + source catalogue fix; merge refused, MERGE PLEASE queued
