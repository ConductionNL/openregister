# pipelinq pixel pass, live-pipelinq-5, 2026-12-07

Stack: NC 34 + PostgreSQL 16, php -S, OpenRegister main 9b45fde8, pipelinq development, ci-seed.sh + Zuiddrecht example set, menu simple, measured as daan.verbeek (KCC) in Dutch, 1440px; admin boards as admin. Boards from design-system main c057b15, rebuilt with build.py --only, compared with compdiff and screenshots. Claims in log.txt 07:59:55Z and 08:33Z.

## Fixed and merged
- pipelinq#4791 PqAdminConnections: providers and templates intros, xWiki card (xWiki-koppeling, Standaard xWiki-ruimte, Cacheduur) in Dutch as the board. (CTI wording landed in live-pipelinq-K's #4790 at the same time; K keeps PqAdminConnections/Marketing/PointOfSale.)
- pipelinq#4793 PqAdmin Verzoekkanalen: words (Telefoon, E-mail, Website, Balie, Brief), were the stored codes phone/email/counter/post/website.
- openregister#13831 (OPEN, MERGE PLEASE queued, base main): notification-preferences list was empty for a reader whose active organisation does not own the app's schemas, so PqPersonal's Meldingen said "Deze app stuurt geen meldingen" for the KCC agent; findAll with multitenancy off, RBAC on. Live 0 -> 21 entries.
- nextcloud-vue#3205 + pipelinq#4798 (dev.65): settings dialog navigation follows the pane; Meldingen first (lazy notifications pane registered last).
- pipelinq#4796 PqPersonal/PqSynchronisation: Contacten and E-mail en agenda facts as compact start-aligned rows (server.css dt/dd padding 12px, dt 130px right-aligned leaked in).
- pipelinq#4794 PqNewRequest: Prioriteit "Normaal" (was "normal"; NcSelect 9 ignores getOptionLabel on bare strings; value/label options + reduce).
- pipelinq#4795 PqEditTicket: labels Type, Behandelaar, Ontvangen, Termijn, Zaak, Geldend contract (were Soort ticket, Toegewezen aan, Gebeurd op, SLA-deadline, Zaakverwijzing, Beheersend contract).
- pipelinq#4797 PqTicketReply: "De vraag, 3 december telefonisch" (was "De vraag"); keys in 6 locales.
- pipelinq#4800 PqTicketLogContact: "Hoort bij ticket PQ-..., titel" (flex gap stood before the comma); Wanneer date/time no longer run under Duur (time width lost on specificity).
- pipelinq#4802 PqNewCustomer: list create button "Nieuwe klant" (was "Klant toevoegen").
- pipelinq#4805 PqCustomersSelection: Risico Laag/Gemiddeld/Hoog (was low/medium/high); a scan of eight list pages finds no other stored code in a cell.
- nextcloud-vue#3212 + pipelinq#4812 (dev.66): refLabel names an _extend'ed reference; Contacten's Klant column read "…" on every row (PqImportContacts).
- pipelinq#4807 PqTicketsSelection: one Acties menu in the head (Vernieuwen, Importeren, Exporteren, Documentatie); the toolbar's second Acties is gone (simple layout).
- pipelinq#4808 PqArrangeMyWork: priority badge "Hoog prioriteit" (nl values said "Hoog priority").
- pipelinq#4811 PqDashboardWidgets: Mijn leads "Gekwalificeerd · 21 jan" (was "normal · ..."), Dealsoverzicht "€ 6.500" (was "EUR 6.500"; new formatMoney).
- pipelinq#4813 PqPointOfSaleReturn: "Oorspronkelijke transactie" (was "Originele"), Notities label above its field (was floating in the border).
- pipelinq#4814 PqNewsletterWizard: step 3 "Inhoud" (was "Content").

## Open (build work or larger)
- PqAdmin Algemeen: board draws Relatietypen, Eigen klantvelden, Taak-/Verzoek-/Notitiesjablonen, Schattingsschalen, SLA-beleid, Feestdagenkalender, Offertes, Waarschuwingsdrempels and Scorecriteria in Leadbeheer; none is built. Live has Pipelines and Prognoseconfiguratie here, the board does not.
- PqAdminConnections: webhook log drawn inside the CTI card (live: separate card at the foot).
- PqPersonal: notification groups in schema order (board: Lead, Klant, Taak, Ticket, ...); "Als pushbericht" column from the platform; "Weergaven in mijn menu" cut in the nav; Timer section extra.
- PqNewRequest: Sjabloon select (needs request templates); deadline note generic instead of "binnen 2 werkdagen, dus uiterlijk 9 oktober ... bij dit verzoek".
- PqEditTicket: Kanaal a select in words since pipelinq#4829 (helper-pipelinq-2); Categorie, Fase, Benodigde vaardigheid still free text (board: selects in words). Channel values mix vocabularies (phone/telefoon, counter/balie, post/brief), so normalise before making Kanaal a select. "(niet verplicht)" and info toggles on every field; Pijplijn field missing.
- PqTicketReply: delivery line "Komt in Mijn Zuiddrecht en in de mailbox van de klant"; team saved-replies table (sandbox has none).
- PqTicketLogContact: Doorverbonden (Ja/Nee), Toelichting, Resultaat, running timer not on the live dialog.
- PqNewCustomer: KVK lookup, Accounteigenaar, paste a signature; no Type preselected.
- Other <dl>s without the server.css reset (not measured): IncomingCallCard, ResidentViewSection, ClientOtherDetails, ProductSupplyWidget, BookingDetailSection, ClientSatisfactionSection, BrpContactPanel, WebFormPublishModal, LetterFromTemplateModal, BlastMonitor, portal booking pages.
- PqCustomersSelection: bulk bar actions differ (board: Veld wijzigen, Tag toevoegen, Samenvoegen, Selectie exporteren, Eerdere bulkwijzigingen); board "Midden" vs nl "Gemiddeld".
- PqTicketsSelection: bulk bar "3 van 80 geselecteerd" + Toewijzen aan first (library bar says "Met de geselecteerde items"); "Verzoek"/"Nieuw" badges without a pill ground.
- PqArrangeMyWork: Indeling panel (drag/show/hide sections) and the Nieuw/Ticket/Contact header group not built.
- PqDashboardWidgets: Mijn verzoeken, Open taken, CRM-cijfers widgets not built.
- PqImportContacts: the import dialog itself not measured (Nextcloud Contacts address books not seeded here).
- PqEnrichOrganisations, PqTour: not measured (KvK lookup absent in the sandbox; tour suppressed for measuring).
- PqPointOfSale: header shift meta and Kassa select need an open shift and registers (sandbox has none); payment card differs from the board's Betaalwijze/Bedrag table.
- PqNewsletterWizard: board-look CnStepper truncates the six labels ("B…", "Doelg…") at the wizard width; the board wraps "A/B-test". Library: connectors should shrink first and labels may take two lines (CnStepper comment says the row never wraps and labels truncate; a design call).

## Not measured here
- PqCompany: KvK set and stack (KvK lanes). PqProject: needs planninq. PqPortalQuestion: Zuiddrecht citizens' portal, out of PORTAL SCOPE. PqConvertTicket: needs dossiq.

## Noted for live-pipelinq-K
- pipelinq development vitest was red after #4792 (queue NOTE 09:06Z); green again by 10:00Z (5932/5932).

## Regression after the run
- pipelinq development 2358e510 (all of the above + nc-vue dev.66), full menu, admin in English, 1 worker, retries 0: request-management, my-work, my-work-quick-actions, client-management, client-retention, contacts, contactmomenten, both client/contact cascades, visual-coverage-spa-pages: 51 passed, 1 skipped; admin-tab-components + admin-tab-in-fragment: 3 passed; admin-settings, marketing (5 files), mail-block-editor, visual-coverage-spa-pages: 61 passed. vitest 5936/5936.

## Still open from this lane
- openregister#13831 (notification preferences across organisations): MERGE PLEASE queued for the integrator (base main); until it lands the KCC agent's Meldingen pane is empty on example-set stacks.
