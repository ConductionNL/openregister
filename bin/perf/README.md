# bin/perf: measuring OR pages on the sandbox reference stack (perf-K2, 1 Dec 2026)

1. `sudo bash bin/refstack.sh <nextcloud-34 tarball>`: nginx + php-fpm 8.4 + MariaDB + APCu + Redis, Nextcloud at http://localhost:8081 (admin/admin).
2. Build OR checkouts side by side (e.g. /srv/or-main, /srv/or-dev, one node_modules symlinked), copy one into /srv/nc/apps/openregister (rsync without node_modules/.git), `occ app:enable openregister`.
3. `swap.sh <checkout>`: copy its js/ in place, restart php-fpm, flush Redis (never swap by symlink: php realpath cache).
4. `survey.js <runs> <path>...`: nc-vue measureLoad warm totals per page; `WAVES=1` prints each request's start offset + duration (request waves).
5. `tasks.js <path>`: navigation timing + long tasks; `profile.js <path> <from> <to>`: CPU self time by script/function in a window; `stacks.js <path> <url-part>`: which caller drives a script's samples; `apexcount.js <path>`: ApexCharts render/update/destroy calls per load.
6. Server side: `excimer-prepend.php` as php-fpm auto_prepend_file, send `X-Profile: 1`; collapsed stacks land in /tmp/exc. Excimer inflates sub-ms boot items: confirm with hrtime.
Interleave rounds (main, branch, main, branch...), 5 loads each, report per-round medians and the pooled median, floor = core Dashboard in the same rounds.
7. (perf-K2 2 Dec) `incl.js <path> <from> <to>`: inclusive CPU per source module, needs an unminified build with `optimization.minimize=false, moduleIds='named'` (JSDIR); `trace.js`: main-thread self time per trace event; `metrics.js`: CDP TaskDuration/Script/Recalc per warm load; `csscov.js`: rule usage of css/nextcloud-vue.css; `ab.sh`/`cssab.sh`: interleaved js / css A/B; `scripts.js`: OR scripts per page with sizes.
8. (perf-K2 10 Dec) `hidden.js <path>...`: census of elements built but hidden (closed menu groups, closed sidebars, unshown tabs were 140-200 elements each on OR pages, ~10-25 ms of main thread per load); `tl.js <path>`: main-thread task timeline of a warm load.
