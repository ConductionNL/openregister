# portaliq app lane log
- 2026-12-05T11:54:10Z PHASE 1 BUILD (scope: every open change of portaliq development fd7253ea: cosign-waits-on-the-case, instance-loopback-self-calls, submit-creates-the-case-directly; 4 open tasks)
- 2026-12-05T11:54:10Z BUILD nothing startable: submit-creates-the-case-directly 4.3/5.5 wait for the drain to report zero on the demo hosts (instances outside the sandbox; a fresh instance always reports zero, 2 Dec pq-live); cosign-waits-on-the-case T05 waits on 4.3; instance-loopback-self-calls T5 is the :8090 Apache Listen removal on the workspace-demo host (portaliq side verified 2 Dec). All four left open with their reason in tasks.md.
- 2026-12-05T11:54:10Z PHASE 2 BOARD COMPARISON: no screen touched by an open task; nothing to compare.
