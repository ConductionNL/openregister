# cov-pw-2 (AXIS=playwright)
- 2026-12-07T08:39:21Z LEASE cov-playwright-dossiq (first in the playwright order, nobody held it)
- 2026-12-07T09:00:25Z START dossiq case-follows-anchors branch app-lane/cov-pw-2/case-follows-anchors (stack NC34.0.6 tarball from github nextcloud-releases + embedded PG16 :5433, php -S :8095; OSM tiles stubbed locally)
- 2026-12-07T09:01:11Z MERGED dossiq#8839 case-follows-anchors (8/8 live green; gate-19 covered 628 -> 636 of 6586)
- 2026-12-07T09:08:46Z MERGED dossiq#8842 receipt-met-from-the-case (6/6 live green; +1 scenario). GAP found: burger-notifications a-handler-can-see-that-receipt-was-confirmed wants the recipient on screen, outboundMessages formatter omits it; acknowledgementDuty is not drawn by the Receipt confirmation card (an-acknowledgement-that-never-went-out-is-findable). Left unanchored.
