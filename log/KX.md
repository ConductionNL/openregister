# KX log
RUNNING 2026-12-01T06:55:18Z
2026-12-01T06:59:31Z plan: PR openregister (groenwerkbv adres), PR dossiq (zaken aan bv + agenda), PR kvk-demo (zaaktypen, pickers, nieuws, bestanden, KVK-account); docker draait lokaal
2026-12-01T07:15:07Z PR openregister#11540 (groenwerkbv Veenbloemweg 5 Amersfoort) en dossiq#7682 (bv als aanvrager van 0378/0379, 6 afspraken vandaag) open; mergen geweigerd door de permissieclassifier van deze sessie, wachten op merge. Nu: kvk-demo seed.
2026-12-01T07:18:05Z kvk-demo#4 open (zaaktypen alleen KvK-pakketten via purge, nieuws, Werkinstructies-skeleton, enumeratie per groep, OIDC 'KVK-account', Mail + thematiq 20261201071538); Image-job draait. cast.md: groenwerkbv naar Veenbloemweg 5 Amersfoort. Merges van #11540/#7682 geweigerd door permissieclassifier: Ruben moet mergen. Volgende run: CI van kvk-demo#4 lezen, na merges OPENREGISTER_REF/DOSSIQ_REF bumpen.
2026-12-01T07:18:42Z dossiq#7682: conflict met development (alleen $comment) opgelost en gepusht 673d3d28. Wacht op CI en merge door Ruben.
RUNNING 2026-12-01T07:23:47Z
2026-12-01T07:24:25Z openregister#11540 gemerged (c33b0ee615b903328abbcb95c90d0b546c02a8e9); kvk-demo#4 pint OPENREGISTER_REF daarop.
2026-12-01T07:24:47Z kvk-demo#4: conflict met main (#2 compdiff verplaatste de thematiq-ARG) opgelost; thematiq-bump nu in de build-stage.
2026-12-01T07:28:58Z kvk-demo#4: eerste seedrun koos 23 KvK-zaaktypen en 31 te verwijderen, maar Dossiq weigert een gepubliceerd zaaktype te verwijderen; seed zet ze nu eerst op concept (PATCH isDraft) na de zaken.
2026-12-01T07:30:35Z dossiq#7682 gemerged (c84f7e402aeb53b0358f005a8d40a4bfa5a45776); kvk-demo#4 pint DOSSIQ_REF daarop. Openstaand: kvk-demo#4 (Image-job, daarna merge door Ruben).
2026-12-01T07:30:39Z dossiq#7682 gemerged (c84f7e402aeb53b0358f005a8d40a4bfa5a45776; nieuwe test lokaal groen). Parallelle run werkt aan kvk-demo#4: die bumpt DOSSIQ_REF naar c84f7e40 en merget na Image+smoke+PX. Deze run stopt om botsingen te vermijden.
2026-12-01T07:48:45Z kvk-demo#4 Image: example-set proof weigerde initiatorDisplayName op 0378/0379 (requester-projectie). Fix dossiq#7687 (open); kvk-demo#4 pint tijdelijk die branchcommit 14828a8 om het te bewijzen.
2026-12-01T07:50:12Z kvk-demo#4: purge werkt (31 zaaktypen weg, 23 KvK over). Nieuws gaf 400: Launchpad eist expiresAt; nu +1 jaar. Volgende run test nieuws, skeleton, smoke.
RUNNING 2026-12-01T07:59:46Z
2026-12-01T08:06:05Z kvk-demo#4 Image-job (run 46601658170) staat in Snapshot; dossiq#7687 JSON en test-lint lokaal groen (composer kan hier niet authenticeren). Wacht op Image.
2026-12-01T08:07:52Z kvk-demo#4 run op b83f128: example-set compleet met dossiq#7687 ('Every declared account, group and object is on this instance'), purge ok; faalde alleen op nieuws (al gefixt in 94291fa, run loopt).
2026-12-01T08:09:20Z kvk-demo#4 Image: Snapshot (seed incl. purge, nieuws) geslaagd; smoke-images gebouwd, smoke draait.
2026-12-01T08:09:53Z dossiq#7687 gemerged (910784217b293b7f0a44486dafe87567ae180b35); kvk-demo#4 pint DOSSIQ_REF daarop. Openstaand: alleen kvk-demo#4.
2026-12-01T08:09:59Z dossiq#7687 gemerged (910784217b293b7f0a44486dafe87567ae180b35). Parallelle run pinde kvk-demo#4 al op die commit (b73a828) en drijft #4; deze run stopt om botsingen te vermijden. Openstaand: kvk-demo#4 (Image+smoke+PX, dan merge).
2026-12-01T08:12:59Z kvk-demo#4 Image GROEN op 94291fa: 23 zaaktypen = pakketten, 17 zaken, nieuws 3, Werkinstructies, geen service-accounts in sharees, KVK-account, Mail 5.13.4. Run op head b73a828 (merge-pins) loopt. Wacht op merge door Ruben.
RUNNING 2026-12-01T08:24:11Z
2026-12-01T08:24:27Z kvk-demo#4 head b73a828: Image-run 46604463991 loopt (sinds 08:10); wacht erop, dan smoke/PX, dan merge.
2026-12-01T08:33:18Z kvk-demo#4 gemerged (3a5673e64354f2d4584ef58650dd129bcedab883) na groene Image-run 46604463991 op b73a828 (seed, smoke, KVK-account, zaaktypen, nieuws, compdiff). Alle KX-PR's gemerged: openregister#11540, dossiq#7682, dossiq#7687, kvk-demo#4. DONE
2026-12-01T08:33:27Z kvk-demo#4 gemerged (3a5673e6) na groene Image op b73a828. Alle PR's van lane KX gemerged: openregister#11540, dossiq#7682, dossiq#7687, kvk-demo#4.
DONE
