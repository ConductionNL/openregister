# lp-done pixel (cloud-lptq lane 22, run 6) 2026-12-08 ~13:40-14:30Z

Rig: NC 34.0.6 built from github.com/nextcloud/server tag v34.0.6 + 3rdparty submodule (download.nextcloud.com is refused by this
sandbox's proxy; github.com is not), PostgreSQL 16 + Redis, php -S :8080 with bin/php-s-router.php. No firstrunwizard/notifications in
a source checkout. OpenRegister main, thematiq development (`thematiq:theme:set zuiddrecht --sync-core`), launchpad development 321c09b
(#3881 + #3900 in). `launchpad:demo:load --seed zuiddrecht-boards --retire-showcases --password=...`, every account en.
compdiff from design-system main (fresh clone), rows LpIntranet and LpManagement from tests/compdiff/zuiddrecht.tsv.

| row | run 5 (lane 23) | run 6 (this) |
|---|---|---|
| LpIntranet | 8 flagged / 18 paired | 8 / 18 |
| LpManagement | 6 / 12 (Filter 4 flags) | 6 / 12 (Filter 3 flags: header.actions gone, the chip shows) |

## Live check of #3881 and #3900

- #3881: the bar click sets 'Case type: Environmental permit' in the Filter card. Works.
- #3900: the Woo card on demo-intranet shows the inline foot row ('I have read this', the X, 'Confirm before December 12') for
  communicatie; hanneke's header shows '1 item to acknowledge'. Works.

## What is left (all decisions, none a plain launchpad fix)

- LpIntranet Woo card (2 flags: title 20 vs 17 px, title inset 50 vs 17): the board draws an announcement card (Announcement /
  Required pills, author and time, 20 px title, confirmed count, Open announcement, Manage). The seed places a text widget; the
  announcement itself (uuid ...0a11, requiresConfirmation) exists but no widget shows one announcement as that card.
- LpIntranet tiles (4) = T5; New colleagues (3) = square-radius / seed window; table@1300 cell colour (1).
- LpManagement Filter (3 flags): LpManagement and LpDemoDrilldown draw the same active-filters widget differently.
  Drilldown: 'Actieve filters' (strong 700), 'Filters wissen', hierarchy breadcrumb. Management: 'Filter' (600), 'Alles wissen', a
  source line 'Gekozen in ... · 4 widgets volgen het filter, Power BI en Beveiliging niet', the shareable address line, no breadcrumb.
  Live follows Drilldown. Board conflict.
- LpManagement page header (buttons 4 vs 1): the period switch (REQ-DPD-002) only shows when a widget's register source names a
  periodField; every management chart in the seed is manual, so adding one would make a widget claim a period it ignores.
- LpManagement Compliance / Security and access (gap flags): the board draws status lists (row, sub-line, coloured pill). The seed
  places `status-report` (a dated report on a body of work), which shows 'Choose the register and schema...'. The spec for these
  cards, launchpad-enterprise-security-access (`launchpad_security_access`), is marked never built.
- LpManagement Permits this month (font 18 vs 16): the container widget; change add-widgets-into-a-container is open.
- LpManagement map gap (1): not looked at.
