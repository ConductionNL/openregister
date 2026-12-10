# pipelinq pixel pass, live-pipelinq-1, 2026-11-30

Component diff (design-system `scripts/screens/compdiff`, design-system main 244d3c8, boards rebuilt locally with `build.py --only Pq*` because 116 of 120 flattened Pq boards in main were stale) of the 42 pipelinq PAGE boards that have a route without a record id, against pipelinq development ab72744c (incl. #4471) + OpenRegister main 33a58eda on NC 34.0.6 / MariaDB / nginx + php-fpm. Viewport 1440, Dutch.

## How to get a comparable live page (each step mattered)
1. `occ config:app:set pipelinq menu_structure --value=simple`. The boards draw the SIMPLE menu (Dashboard, Mijn werk, Wachtrij, Klantcontact, Relaties, Verkoop ...). ci-seed.sh sets `full`, so a CI-seeded instance never matches a board.
2. `OC_PASS=... occ openregister:example-set:install zuiddrecht --password-from-env`, then run cron until `occ config:app:get pipelinq crm_group_applied` says `zuiddrecht-kcc`. Until RegisterAccessSync has run, the KCC group reads NOTHING (pipelinq schemas grant the literal group `sales`), so every list is empty.
3. Measure as `daan.verbeek` (the set's KCC agent, in `zuiddrecht-kcc`). The boards' header says "Pieter Jansen, Klantcontactmedewerker", but the set's `pieter` is a seller in no CRM group and reads 0 objects.
4. For the measuring user: `occ user:setting <u> core lang nl`; `occ user:setting <u> pipelinq pref_support-dialog-seen 1` (else "Steun Pipelinq" covers every page); PUT `/apps/pipelinq/api/preferences/walkthrough_seen_version` `{"value":"999.0.0"}` (the simple structure has its own 8-step tour, and localStorage alone does not stop it); and a storage state with localStorage `cn-walkthrough-seen:pipelinq=999.0.0`, passed to compdiff via `--storage`.

## Fleet-wide (not pipelinq's to fix in its own code)
- House style not installed in this sandbox (thematiq is local-only): Fira Sans -> system-ui on all 42, primary rgb(54,105,165) -> rgb(0,103,158), pill/border greys. Re-measure with thematiq + the Zuiddrecht house style before reading colour or font flags.
- Nextcloud header vs DqHeader: page title y 96 -> 77 and x 292 -> 300 on all 42; content 16 px narrower (1120 -> 1104) on every card, table, toolbar and pager. The live header also shows Nextcloud's logo AND the app's "Nextcloud / Pipelinq" brand block, with the app name cut off behind the search field ("Pipelin"); the board draws "Gemeente Zuiddrecht / Pipelinq" + the apps grid only (thematiq/header lane).
- The buildiq square is missing in every page header: buildiq is not installed here (sandbox, not a red).
- Table select-all: live aria-label "Alle rijen selecteren", boards draw "Alles selecteren" (nextcloud-vue string; ~20 boards).
- Card radius 12 -> 8 on 44 untitled + 47 titled cards (nextcloud-vue cn-widget-wrapper).

## Per board (app-level differences)
15 of 42 boards have no missing component on live; the rest name what the board draws and live lacks. Fix the app to the board, or settle a board artefact with the design lane.

| board | route | paired | missing on live: components | missing on live: elements (buildiq square and the select-all label left out) |
|---|---|---|---|---|
| PqAdvancedHub | `/apps/pipelinq/advanced` | 14 | 0 | pill "1 koppeling heeft een fout"; pill "Afgelopen nacht is 1 taak mislukt" |
| PqAppointments | `/apps/pipelinq/bookings` | 4 | 0 | pill "Niet verschenen" |
| PqBiExport | `/apps/pipelinq/export/jobs` | 6 | 7: Alle gegevens downloaden; Archief wordt voorbereid; Geplande rapporten per mail; Gesprekken naar een extern archief | button "Acties"; toggle "Ingeschakeld: Leads en waarde in de pijplijn"; button "Weer inschakelen"; button "Alle gegevens downloaden"; row "Weekoverzicht KCC Elke maandag 07:00 · per ma"; pill "Bezorgd" |
| PqCampaigns | `/apps/pipelinq/campaigns` | 5 | 0 | pill "Geannuleerd"; button "Acties voor Zomerschool jongeren" |
| PqConnectionCheck | `/apps/pipelinq/marketing/connection-audit` | 7 | 3: Zonder opgeslagen gebruikersnamen; toolbar | badge "Bekijken"; pill "Netwerk: Mastodon of Bluesky"; button "Reden"; badge "1"; badge "2"; button "Volgende" |
| PqContactMoments | `/apps/pipelinq/tickets?ticketType=interaction` | 2 | 8: Bulkregistratie; table; table; toolbar | button "Bulkregistratie"; pill "Mijn Zuiddrecht"; button "Klant"; button "Acties voor Telefoongesprek over de afvalpas "; field "Kanaal"; field "Medewerker" |
| PqContacts | `/apps/pipelinq/contacts` | 4 | 2: toolbar | button "Eerste klant aanmaken"; button "Importeren"; pill "Relatie: werknemer van Buurtvereniging Oost"; pill "Filter Relatie: werknemer van Buurtvereniging"; field "Werknemer van"; toggle "Zonder relaties" |
| PqContracts | `/apps/pipelinq/contracts` | 8 | 0 | pill "Eigenaar: Pieter Jansen"; pill "Filter Eigenaar: Pieter Jansen verwijderen"; button "Klant"; pill "Concept"; pill "Opgezegd" |
| PqDashboard | `/apps/pipelinq/` | 17 | 5: Mijn status; Mijn cijfers vandaag; Terugkerende omzet | button "Beschikbaar"; field "Naam, telefoon, e-mail, postcode of klantnumm"; pill "MG"; pill "Antwoord"; pill "Melding"; pill "Verzoek" |
| PqFlows | `/apps/pipelinq/flows` | 2 | 2: pager | button "Acties"; pill "Alle"; pill "Concept"; field "8 van 9 flows die op objecten van Pipelinq dr"; pill "Eigenaar: klantcontact"; pill "Filter Eigenaar: klantcontact weghalen" |
| PqForecast | `/apps/pipelinq/forecast` | 8 | 13: Bewegingen van deals, week op week; Nauwkeurigheid van de prognose; Overschrijving door de manager; Momentopnamen vergelijken | badge "Niveau"; button "Eigenaar"; button "Filteren op Eigenaar"; button "Overschrijven"; pill "Overschreven"; pill "Naar toezegging verplaatst" |
| PqJourneys | `/apps/pipelinq/journeys` | 5 | 0 | button "Flowstatus"; button "Filteren op Flowstatus"; pill "Niet samengesteld"; pill "Engine ontbreekt" |
| PqLeads | `/apps/pipelinq/leads` | 2 | 9: Rotatie; Na een CSV-import; Twee leads samenvoegen; 2 van 15 geselecteerd | button "Importeren (CSV)"; pill "Eerst bellen"; button "Bord"; pill "Filter Pijplijn: Verkoop verwijderen"; button "Winkans"; button "Verwachte afsluiting" |
| PqLoyalty | `/apps/pipelinq/loyalty/reporting` | 12 | 4: Programma activeren geweigerd; Berichten aan de klant; toolbar | button "Zuiddrecht Spaarpas"; pill "Uitleg: Programmakosten" |
| PqModules | `/apps/pipelinq/modules` | 9 | 0 | button "Open" |
| PqMyWork | `/apps/pipelinq/my-work` | 7 | 6: Vandaag beantwoorden; Ticket PQ-2026-0431 aan jou toegewezen; Filters; toolbar | button "Meldingen, 2 ongelezen"; button "Alle 9"; pill "MD"; pill "Melding"; pill "Opvolging"; button "Gesprek afronden" |
| PqNewsletterPerformance | `/apps/pipelinq/blasts/performance` | 4 | 4: Websiteverkeer naast de pijplijn; table | pill "Ingepland"; badge "Laatste 4 weken" |
| PqNewsletters | `/apps/pipelinq/blasts` | 8 | 0 | button "Geopend"; button "Filteren op Toelichting"; button "Acties voor Straatfeestseizoen: wat regel je"; pill "Geen afmeldlink" |
| PqOperations | `/apps/pipelinq/operational` | 22 | 5: Antwoord van Navi; Langste wachttijd boven het doel van 3 minute; Prospects ontdekken; table | pill "Nieuw"; pill "Te laat"; pill "Deze week"; button "Indeling bewerken"; button "Standaard herstellen"; pill "Welke categorie groeide het meest?" |
| PqOrganisations | `/apps/pipelinq/clients?type=organization&place=Zuiddrecht` | 5 | 0 | button "Open zaken"; button "Filteren op Open zaken"; pill "2" |
| PqPipeline | `/apps/pipelinq/pipeline` | 7 | 16: Nieuw4 van 6; Energiecoöperatie Zuid; Zorggroep Merwede; Woningcorporatie Drechtwonen | button "Activiteit"; button "Kaarten"; pill "Status: open"; pill "10% kans"; pill "Hoog"; pill "Score 58, midden" |
| PqPipelines | `/apps/pipelinq/pipelines` | 6 | 13: Pijplijn verwijderen:; Fase bewerken, pijplijn Verkoop; Fase verwijderen; Standaardpijplijn | field "Naam"; field "Soort"; button "Fase toevoegen"; button "Annuleren"; button "Pijplijn maken"; pill "Kleur #3669a5" |
| PqPointOfSaleAudit | `/apps/pipelinq/cash-register-audit` | 3 | 7: Auditregel 7 okt, 11:43; ✓; ⚠; ? | button "Exporteren voor de Belastingdienst"; button "Tijdstip"; button "Filteren op Tijdstip"; button "Acties voor 7 okt, 12:05"; pill "Handtekening ongeldig"; button "Gekoppelde transactie" |
| PqProducts | `/apps/pipelinq/products` | 5 | 5: Importeren en exporteren; Import klaar:; Status Inactief; Top producten op pijplijnwaarde | button "Exporteren"; button "Op deals"; button "Filteren op Op deals"; button "Rapport downloaden"; pill "Status: Inactief ×"; pill "Inactief" |
| PqProspects | `/apps/pipelinq/prospects` | 3 | 19: Zonder ideaal klantprofiel; 2 geselecteerd; Prospectlijsten; Verrijking: Conduction B.V. | button "Profiel instellen"; pill "Standaard"; pill "Bewerken"; button "Annuleren"; field "Bedrijfsnaam"; pill "Geen contact" |
| PqQueue | `/apps/pipelinq/queue` | 5 | 2: Zonder niet-toegewezen tickets | pill "Alle 14"; pill "Terugkerende beller"; pill "Verzoek"; pill "In behandeling nemen"; pill "LM"; row "Afzenderdomein kadaster.nl : Registratie, hoo" |
| PqReceipts | `/apps/pipelinq/pos` | 5 | 0 | pill "Afgerekend"; pill "Geparkeerd"; pill "Terugbetaald"; pill "Bevestigd" |
| PqReports | `/apps/pipelinq/reports` | 12 | 20: KCC-rapport voor publicatie (Woo, open data); Contactcentrum vandaag; Trend per maand; Gewonnen en verloren | pill "Trending, +62% deze week"; pill "3 producten zonder weergaven"; pill "Zoekopdrachten zonder resultaat"; field "Medewerker"; pill "In gesprek"; pill "Beschikbaar" |
| PqRequests | `/apps/pipelinq/website-submissions` | 5 | 0 | pill "website-contact" |
| PqRoadmap | `/apps/pipelinq/features-roadmap` | 39 | 2: Zo lees je de vergelijking met andere helpdes; Contactmomenten: contact via elk kanaal vastl | row "Alleen open source die we zelf konden install"; pill "In behandeling"; pill "In behandeling"; pill "Gepland" |
| PqSalesOverview | `/apps/pipelinq/sales-overview` | 16 | 6: Conversieanalyse zonder genoeg gegevens; Pijplijnen vergeleken; table; toolbar | pill "Past 86"; pill "Past 71"; field "Pijplijn" |
| PqSearchInsights | `/apps/pipelinq/marketing/search-queries` | 14 | 7: Keywords: hiaatcontrole niet gedraaid; Wat er veranderde op acme.example/prijzen | button "Afgelopen 28 dagen"; button "Achter met"; button "Filteren op Achter met"; button "Toevoegen als doel"; pill "Al een doel"; pill "Sla deze zoekopdracht op als zoekwoord om aan" |
| PqServices | `/apps/pipelinq/services` | 6 | 0 | none |
| PqSocial | `/apps/pipelinq/social-posts` | 6 | 4: table; table | pill "Ingepland"; button "1"; button "2"; button "Netwerk"; button "Filteren op Netwerk"; pill "Ontwikkelaarsaanvraag nodig" |
| PqStore | `/apps/pipelinq/store` | 13 | 0 | button "Publiceren"; pill "Bijwerken Routering voor de servicedesk" |
| PqTasks | `/apps/pipelinq/tasks` | 8 | 5: 2 geselecteerd; table; toolbar | field "Afdeling"; pill "meeste verlopen"; field "Zoek op naam van de inwoner"; field "Filter op onderwerp of klant"; field "Hertoewijzen aan"; field "Reden (niet verplicht)" |
| PqTemplates | `/apps/pipelinq/templates` | 4 | 4: Sjabloon verwijderen; toolbar | pill "Beginnen met een sjabloon"; field "Stap 1 van de nieuwsbriefwizard biedt het aan"; field "Tekst"; button "Opslaan"; button "Annuleren" |
| PqTickets | `/apps/pipelinq/tickets` | 3 | 4: Filters; table | button "Importeren"; pill "Soort: Verzoek"; pill "Filter Soort: Verzoek verwijderen"; button "Klant"; button "Filteren op Prioriteit (actief)"; button "Actions for Subsidie voor een straatfeest: we" |
| PqTillShifts | `/apps/pipelinq/pos/shifts` | 5 | 2: Dienst openen | field "Kassa"; field "Beginbedrag"; field "Beginbedrag, leeg gelaten"; button "Openen"; button "Annuleren" |
| PqWalkIn | `/apps/pipelinq/walk-in` | 6 | 0 | badge "12"; badge "14"; pill "Opgehangen" |
| PqWeekOverview | `/apps/pipelinq/reports/weekly-review` | 6 | 0 | none |
| PqZReports | `/apps/pipelinq/pos/z-reports` | 5 | 0 | none |

Notes for the builders:
- PqTickets: the board draws Downloaden, Importeren (its own button, opens the import dialog), Acties (menu), buildiq, Nieuw verzoek. The simple layout puts Import INSIDE Acties (`actions-menu` items `["import"]`), and its `_headerActionsNote` keeps Log contact out of that menu, so moving Import to a button leaves Acties with nothing drawn to hold. The board draws no menu content: the design lane says what Acties holds, then it is a manifest change (`headerButtons` in src/menu-layout.simple.json).
- Many "missing elements" are seed states the set lacks today (e.g. "Niet verschenen", "Geannuleerd", "Bezorgd"), not app gaps; check the board's data before building.
- Reproduce: specs = board<TAB>route (the 42 routes above), `COMPDIFF_USER=daan.verbeek node scripts/screens/compdiff/compdiff.mjs --board <B> --url <route> --base http://localhost:8080 --storage <dir>/st`, `summarize.mjs <outdir>`.

## Fixed in this run (boards are canon)
- pipelinq#4476: PqContactMoments opens on Vandaag (no undrawn 30-day lens); Tickets 8 rows a page (PqTickets, PqContactMoments). compdiff flags 32 -> 17 and 64 -> 14.
- pipelinq#4480: Contracts 8 and Connection audit 5 rows a page (PqContracts, PqConnectionCheck).
- pipelinq#4482: Social posts 4 rows a page (PqSocial); its e2e finds the seeded posts through the list search.

## Still open, needs a decision or a build
- PqTickets: Importeren as its own header button (see the note above: what Acties holds is not drawn).
- PqTickets: the board's order reads "langst wachtend eerst" but its rows and active filters (Soort: Verzoek, Status: open, yet meldingen and resolved rows) do not agree; settle the board before changing the sort.
- PqContactMoments: Bulkregistratie button + panel = omnichannel-registratie REQ "Bulk Registration", not built.
- Header buttons: the buildiq square on every page needs buildiq installed to be measured; the house style (fonts, primary colour) needs thematiq + the Zuiddrecht style on the measuring stack.
