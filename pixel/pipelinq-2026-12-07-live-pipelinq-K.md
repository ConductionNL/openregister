# pipelinq pixel pass, live-pipelinq-K, 2026-12-07

Stack: NC 34.0.6 + PostgreSQL 16, php -S, OpenRegister main, pipelinq development, ci-seed.sh + Zuiddrecht example set, admin in Dutch, menu simple, 1440px. Boards from design-system main (screens-src/zuiddrecht), compared by screenshot and DOM text. Took detail boards no lane had compared (claimed in log.txt 02:58Z and 03:36Z).

## Fixed and merged
- pipelinq#4753 PqTask: Taak card status/priority pills, group display name (KCC, was zuiddrecht-kcc), labels Termijn / Terugbelnummer / Voorkeurstijd / Terugbelpogingen.
- pipelinq#4754 PqQuote: lines "Stukprijs", totals "Totaal excl. btw" / "Totaal incl. btw", Notes card "Intern. Notities komen niet op de pdf.".
- pipelinq#4755 PqContract: Voorwaarden holds the terms only (number/title/status/owner were duplicated, internal noticeReminderSent marker shown), billing "Jaarlijks" (x-enum-labels on billingInterval), value per period as money, owner card by display name.
- pipelinq#4756 PqContactPerson: Deals value "€ 64.000" (was 64000), contact card hideEmpty.
- pipelinq#4758 PqZReport: card in board order (the data widget follows `order`, not `include` order), status/bookkeeping pills, bookkeepingStatus "Doorgegeven aan shillinq" (was "raised"), payment methods Contant/Pin.
- pipelinq#4759 PqJourney: Doelgroep segment name (was uuid), Wachten "3 dagen" (was P3D), pills, Flowfout "Geen".
- nextcloud-vue#3177: CnObjectDataWidget passes an override's formatterOptions to its formatter; PqTask Termijn reads "vandaag, 12:00" (needs pipelinq's next @dev bump, no manifest change).
- pipelinq#4760 PqCampaign: "In deze campagne" links were all 404 (/apps/pipelinq/index.php/apps/pipelinq/blasts: an /index.php url plus the router base); now router paths. The article line is no longer a link (pipelinq has no articles page).

- pipelinq#4762 side History cards (Task, Product, Z report, Programme): "Aangemaakt door ...", "Bijgewerkt", Z report "Doorgegeven aan shillinq" (were raw "create System").
- pipelinq#4763 PqMailingList: subscriber pills one lowercase vocabulary (bevestigd / wacht / afgemeld / onbestelbaar; live mixed "Bevestigd" with "wacht"), "Naam afzender".
- pipelinq#4764 PqSocialPost: Berichtgegevens drew the whole _extend'ed campaign object and the article uuid; now campaign name (new `objectName` formatter), article title, board order, dates "28 nov 2026, 09:00", status pill. Outcome chips translated (were always English).
- pipelinq#4765 PqContactPerson: Correspondentietaal "Nederlands" (was "nl"), new `languageName` formatter.

- e2e: full run 571 passed / 30 failed on development ed4e39a with the Zuiddrecht set (e2e-red/pipelinq-2026-12-07-live-pipelinq-K.txt); spec reds fixed: pipelinq#4767 (client-retention toast, strict mode), pipelinq#4768 (keyboard walk finds its ticket via list search), pipelinq#4769 (three specs find their own rows on an example-set stack). Left: sandbox-caused (integriq, Mail, TimeManager, planninq, php -S perf, visual) and four that assert an empty/unconfigured instance (incoming-call-card, Weekly review x2, search-intelligence audit).

## Checked, no app change needed
- PqTillShift, PqResource: match the board (data differs only).
- PqContactMoment: is the ticket detail in simple mode, passed by live-pipelinq-1 (#4740, #4742).

## Open (library or larger)
- PqCampaign "In deze campagne": the menu widget's items read as plain nav rows, the board draws underlined links. Header budget "€ 2.500,00" vs board "€ 2.500": `{budgetEur|wholeCurrency}` would do it, but nextcloud-vue 2.312.0-dev.55 does not hand app formatters to header lines yet (tried live: "2500"), so left as is.
- PqQuote: per-rate VAT table and Korting % / Regeltotaal columns cut at 1440px (known head-control width issue); "Voorbeeld pdf" hidden without a document template (sandbox).
- PqContactPerson: Klant and e-mail not links.
- PqMailingList: the board's "Openbare pagina's van deze lijst" side card is not built.
- PqSocialPost: the board's per-network variant cards (character counts, too-long warning) and the owner-share block differ from the live variants widget ("Dit bericht noemt nog geen accounts" on a published post).
- PqJourney: header meta "flow samengesteld · 4 contacten bereikt" missing; `compiled` reads "Gecompileerd", board "Samengesteld".
- e2e on a Zuiddrecht-seeded stack, still seed-caused: incoming-call-card (the set enables CTI), marketing-journeys Weekly review x2, marketing-search-intelligence audit empty state; they assert an empty or unconfigured instance.
