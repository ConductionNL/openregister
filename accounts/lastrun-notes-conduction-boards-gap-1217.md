# conduction-boards-gap-1217 notes (rc-1, 2026-12-18)

Stack recipe that works in the cloud sandbox (no code changed this run, so nothing to push yet):
1. `dockerd > /tmp/dockerd.log 2>&1 &` (as root), wait for `docker info`.
2. Docker Hub answers 429 for redis: `docker pull mirror.gcr.io/library/redis:7.4.9-alpine && docker tag mirror.gcr.io/library/redis:7.4.9-alpine redis:7.4.9-alpine`.
3. The `local` image tag does not exist on ghcr: run `TAG=latest ./demo up conduction --wait` (about 3 minutes), then `TAG=latest ./demo measure conduction <design-system clone>` (about 5 minutes; design-system cloned with --depth 1 from main).
4. workspace-demo main already has the Shell spec on /apps/dossiq/cases and a measurable PtTicket.

Measured 18 Dec 14:35Z (high / medium): Shell 46/11, LpToday 16/5, PqCustomer 15/6, PtTicket 10/7 (now measured), PtHome 12/3, PtTickets 12/6, commonground-PtTickets 14/13, commonground-PtStart 13/3, commonground-PtOrder 13/1, SignIn 10/6, PtMessages 10/8; the rest in the 5-12 range.

Attribution in the report: the Shell nav item rows (h 40 vs 34, radius 6 vs 0, font 15 vs 14) and the pageHeader x/gap findings are attributed to nextcloud-vue (cn-app-root__nav), card border colours on LpToday/PtHome to nextcloud-vue cn-widget-wrapper (live rgb(182,194,221) vs board 229,231,235 / 220,227,240), portal page headers (live 32px, board 36/48px, colour) to the portal/thematiq CSS.
Next run: start with nextcloud-vue (cn-app-root__nav item sizing, cn-widget-wrapper border token) since it moves Shell and LpToday most, then the portal page header size/colour in portaliq/thematiq CSS, then items 2 and 3 of the prompt. Work in a clone of each repo, one PR per repo, rerun measure to prove.
