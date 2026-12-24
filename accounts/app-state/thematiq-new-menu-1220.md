
## 2026-12-20T13:03:27Z, dd-5 (live check, local NC35, dev releases thematiq 1.3.0-dev.20261220121720, pipelinq 0.6.0-dev.20261220101639, dossiq 0.5.0-dev.20261220114527, OR 2.2.0-dev.20261220104629, conduction-new set, + calendar + whiteboard)
- PASS header Nieuw: Nieuw document, Nieuw whiteboard, Nieuw tekstbestand, Nieuwe afspraak, Nieuwe lead, Nieuw klantticket, then Meer fold-out (Nieuwe zaak). Meer opens on Enter (aria-expanded true), Escape closes it and focus returns to Meer.
- PASS app menu: exactly one "Nieuw maken" section (Nieuw document, Nieuw whiteboard, Meer).
- PASS Nieuwe zaak -> /apps/dossiq/cases with the "Zaak aanmaken" dialog.
- FAIL Nieuwe lead / Nieuw klantticket -> pipelinq list, no create dialog, an "action: create" filter chip. Cause in nextcloud-vue: CnAppRoot closes the registry modal on every $route change, and CnIndexPage drops ?action=create via router.replace right after opening it; resolveQueryFilters passed action=create as a filter. Fixed in nextcloud-vue#3628 (non-draft, base development, test fails without fix; full jest 26274 green).
- Leads use createModal LeadCreateDialog via CnIndexPage, so #3628 covers them too.
- Next: after #3628 merges and nextcloud-vue releases, pipelinq bumps @conduction/nextcloud-vue (currently 2.312.0-dev.147) and the check is repeated. Leads page is type custom (LeadListView): re-check that it also opens its dialog after the bump; if it does not, LeadListView needs the createModal/showFormDialog path.
- 2026-12-20T13:18:31Z dd-5: proved #3628 end to end: the $route change patched into the installed pipelinq bundle makes Nieuwe lead and Nieuw klantticket open their dialogs from the header Nieuw menu.

## 2026-12-20T15:39:03Z, cx-1
- pipelinq#5431 (non-draft): @conduction/nextcloud-vue dev.147 -> dev.158 (first dev release after nextcloud-vue#3628, dependency list identical so the lock diff is only that package).
- Live check, local NC35.0.4 sqlite, thematiq 1.3.0-beta.13 (app store, has header-create) conduction-new set, OR 2.2.0-beta.4, pipelinq = this branch: New lead -> /apps/pipelinq/leads with New Lead dialog PASS; New customer ticket -> /apps/pipelinq/tickets with New request dialog PASS (the lead page, type custom, also opens: no LeadListView change needed).
- Setup traps: pipelinq setup wizard covers the page until app config currency is set (occ config:app:set pipelinq currency --value=EUR); firstrunwizard must be disabled.
- Left: pipelinq#5431 merges, then the laptop's core-apps check (MEASURE PLEASE in queue). Lane DONE after that.
