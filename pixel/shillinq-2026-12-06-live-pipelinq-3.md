# shillinq pixel pass, live-pipelinq-3, 2026-12-06 (first shillinq pass)

compdiff (design-system main efa639b; all 35 Sh boards were stale in main and were rebuilt locally with `build.py --only <Key>`) against shillinq development dde215e + #3649 #3650 (#3651 re-measured on ShAdministrations only) and OpenRegister main 1ce8459b on NC 34.0.6 + PostgreSQL 16, php -S, zuiddrecht example set, user `pieter` (nl, nl_NL), 1440px, Dutch. 22 of the 35 Sh boards have a page route; run 2 measured all 22 without error.

## Recipe
1. `occ openregister:example-set:install zuiddrecht --password-from-env` (needs shillinq >= #3650 for the user to read anything).
2. Measure as `pieter`. The boards' header says "Fleur Bakker, Financieel adviseur", who is not in the cast.
3. compdiff with `--skip-first-run shillinq`. Detail boards take lookups: `/apps/shillinq/inkoop/purchase-orders/{object:shillinq/PurchaseOrder:poNumber=IO-2026-0087}`, `/apps/shillinq/bookkeeping/payment-runs/{object:shillinq/PaymentRun:runNumber=2026-41}`, `/apps/shillinq/fixed-assets/{object:shillinq/FixedAsset:assetNumber=VA-2024-0007}`, `/apps/shillinq/vat-returns/{object:shillinq/BtwAangifte:returnNumber=BTW-2026-Q3}`.

## Fixed in this run (merged on development)
- shillinq#3649: the set declares Pieter's AdministrationMembership in ADM-001 (role controller). Before, every user of the set (admin included) got 403 "No accessible administration" from /api/dashboard/financial-summary and financial-series; the dashboard showed the raw "Request failed with status code 403" in three widgets.
- shillinq#3650: the set puts Pieter in shillinq_bookkeeper + shillinq_controller. Before, he read 0 of the set's FixedAsset, BtwAangifte, AnnualBudget, PaymentRun and PurchaseOrder, so the five detail boards the set exists for opened nothing (compdiff lookups found 0 records).
- shillinq#3651: the Administrations index shows its title and count line (showTitle, countSubtitle), as board ShAdministrations draws them.
- shillinq#3652: ShPaymentRun is titled "Betaalrun 2026-41" with a trail to Betaalruns; the payment lines span the Details card instead of breaking one character per line in a quarter column.
- shillinq#3653: ShPurchaseOrder "Inkooporder IO-2026-0087" and ShAsset "Vrachtwagen 62-BKZ-4" titled by their record, with trails to Inkooporders / Vaste activa.

## Found, not fixed (needs a library change)
- Money in integer cents (ADR-022: PurchaseOrder totalExclVat/totalVat/totalInclVat, and other cents fields) shows raw on detail data cards: "4.860.000" for EUR 48.600,00, 100x too high. nextcloud-vue CnObjectDataWidget has no cents/money override format, and shillinq registers no formatters. Proposed: an override `format: "money-cents"` (currency from the record or EUR) in CnObjectDataWidget, then shillinq sets it on its cents fields. Same widget: the inline array table always takes the first five item keys (payee uuid shows, amounts unformatted, item titles untranslated); a per-field column list would fix ShPaymentRun's lines.
- Enum codes without labels read as codes on detail cards (PurchaseOrder status `partial_received`, PaymentRun `concept`).

## Fleet-wide (not shillinq's to fix in its own code), same as pipelinq
- House style not installed (thematiq not on this stack): Fira Sans -> system-ui, primary rgb(54,105,165) -> rgb(0,103,158), page background #F5F6F8 -> white.
- Nextcloud header vs the board header (title y 96 -> 77, x 292 -> 300, content 1120 -> 1104 wide); buildiq square absent (not installed).
- Card radius 12 -> 8 (nextcloud-vue cn-widget-wrapper); quick-filter tabs without border.
- Raw axios text "Request failed with status code 403" is shown to the user in chart widgets when an endpoint refuses (nextcloud-vue chart widget error state): a readable message would help every app.

## Board-sized gaps (build work, for the shillinq builder; not pixel fixes)
- ShTaxes, ShBudget, ShAppointments, ShFinancialReporting, ShAdministrations pair 0 components: live is a different page shape (Taxes is a tile landing page; the board draws deadlines/returns cards; Appointments a day planner with rooms; Budget a budget editor; Administrations a card view + consolidation + elimination + wizard state).
- ShDashboard: board's Kerncijfers period switch, "Vandaag eerst" card, quick "Factuur maken" draft panel, Kaspositie bars, Eigen overzichten pivot and assistant are missing; live has 6 stat tiles + 4 charts.
- Detail boards (ShPurchaseOrder, ShPaymentRun, ShAsset, ShVatReturn) pair 1-2 of 8-14 components: the boards draw lines tables, approval trails and side cards the detail pages do not have.
- Index boards (Orders, Suppliers, ExpenseClaims, Stock, SalesInvoices, PurchaseInvoices): quick-filter chips with counts, header buttons (Downloaden / Acties / layers), bulk-selection bar and side cards are missing.

## Per board (run 2, after #3649 #3650)
| board | route | paired | missing on live: components | missing on live: elements (first 6) |
|---|---|---|---|---|
| ShAccountant | `/apps/shillinq/accountant-portal` | 1 | 7: Correctievoorstellen van de accountant; Ontbrekende bonnen; Toegang; Open vragen 5; Accountantsportaal | button "buildiq"; button "Auditfile downloaden"; button "Alle voorstellen doorvoeren"; button "Voorstel"; button "Filteren op Voorstel"; pill "Voorgesteld" |
| ShAdministrations | `/apps/shillinq/administratie/administraties` | 0 | 5: Kantoorsjabloon; RGS-standaard; Kopie van bestaande; Importeren uit ander pakket; Nieuwe administratie | row "Gegevens"; row "Sjabloon"; pill "2"; pill "4"; toggle "RGS-standaard"; field "Wetgeving" |
| ShAppointments | `/apps/shillinq/verkoop/afspraken` | 0 | 15: ?; 09:00 tot 09:45; 14:00 tot 14:45; 09:30 tot 10:15; 09:00 tot 09:45 | button "Downloaden"; button "buildiq"; button "Nieuwe afspraak"; button "Vorige"; pill "Spreekkamer 1"; pill "Spreekkamer 2" |
| ShAsset | `/apps/shillinq/fixed-assets/1ac2e3a7-b0ca-4947-9584-b5d7ee548587` | 1 | 7: Afschrijvingsschema; Herinvesteringsreserve; Investeringsaftrek; Gegevens; Historie | button "Afschrijving herzien"; button "buildiq"; pill "In gebruik"; pill "Herzien"; button "Reserve toepassen"; row "Methode gewijzigd naar degressief 1 jul " |
| ShBank | `/apps/shillinq/bank` | 7 | 4: tabs; table; pager; toolbar | button "Downloaden"; button "buildiq"; pill "PSD2"; pill "PSD2"; pill "In de app"; button "Acties voor deze rij" |
| ShBudget | `/apps/shillinq/begroting/annual-budgets` | 0 | 12: Lasten per programma; Begrotingswijzigingen 2026; Scenario's naast elkaar; Begroting versus werkelijk 2026; Begroting invoeren per grootboekgroep | button "Downloaden"; button "buildiq"; button "Opslaan"; badge "Scenario"; button "Basis"; field "Bedrag" |
| ShDashboard | `/apps/shillinq/` | 6 | 7: Vandaag eerst; Kaspositie; Eigen overzichten; Assistent; Factuur maken | button "buildiq"; badge "Periode"; button "Maand"; row "Te betalen: 6 facturen, samen EUR 38.214"; row "Bankkoppeling mislukt: BNG Bank haalt si"; button "Betaalbatch klaarzetten" |
| ShExpenseClaims | `/apps/shillinq/inkoop/expense-claims` | 2 | 7: ?; Categorieën en grootboekrekeningen; ?; ?; table | button "buildiq"; pill "Mijn declaraties"; button "Filter"; toggle "Alles selecteren"; button "Declaratie"; button "Filteren op Declaratie" |
| ShFinancialReporting | `/apps/shillinq/settings/accounting-standards` | 0 | 14: ?; Verschillen IFRS en RJ; Pensioenen (IAS 19); Voorzieningen (IAS 37 en RJ 252); Voorziening: grondslag, beste schatting en mu | button "Downloaden"; button "buildiq"; button "Nieuwe lease"; button "Acties"; pill "IFRS 16"; pill "Vrijgesteld: korte looptijd" |
| ShGeneralLedger | `/apps/shillinq/chart-of-accounts` | 5 | 4: ?; Openstaande posten vereffenen; table; table | button "buildiq"; pill "Met open posten"; button "Filter"; field "Zoek op rekening of RGS-code"; pill "Periode: oktober 2026"; toggle "Alles selecteren" |
| ShLiquidity | `/apps/shillinq/cashflow/dashboard` | 9 | 2: table; table | button "Downloaden"; button "buildiq"; button "Kwartaalrapportage Q3 indienen"; button "Norm"; button "Filteren op Norm"; pill "Binnen norm" |
| ShOrders | `/apps/shillinq/orders` | 2 | 11: Offerte6; Offerte OF-2026-081; Offerte OF-2026-079; Offerte OF-2026-074; Order WS-10482 | button "buildiq"; pill "Alles"; pill "Weergave opslaan"; button "Filter"; field "Zoek op order, offerte of klant"; pill "Periode: dit kwartaal" |
| ShPaymentRun | `/apps/shillinq/bookkeeping/payment-runs/86a4f343-5df8-4457-a6c9-864e5c` | 1 | 8: Betalingen; Wat nu? Stap 2: goedkeuren; Vier ogen; Uit te betalen: aangevraagd door andere apps; ? | button "Exporteren naar bank"; button "buildiq"; pill "Wacht op tweede goedkeuring"; row "Voorgesteld"; row "Goedgekeurd"; pill "2" |
| ShPurchaseInvoices | `/apps/shillinq/inkoop/supplier-invoices` | 2 | 3: table; pager; toolbar | button "buildiq"; pill "Alles"; button "Filter"; pill "Periode: oktober 2026"; pill "Filter verwijderen: Periode: oktober 202"; toggle "Alles selecteren" |
| ShPurchaseOrder | `/apps/shillinq/inkoop/purchase-orders/92ea6cee-65d4-4351-b060-58a73c8b` | 1 | 11: Drieweg-match; Goedkeuring op bedrag; Verplichting; Wat nu? Stap 5: gefactureerd; Aanvraag | button "Versturen"; button "buildiq"; pill "Deels ontvangen"; row "Aanvraag"; row "Ontvangen"; pill "4" |
| ShReceivables | `/apps/shillinq/bookkeeping/ar-aging` | 10 | 3: Uitbetaling Mollie 7 okt; ?; toolbar | button "Downloaden"; button "buildiq"; pill "Alles"; pill "Volgende stap deze week"; pill "Weergave opslaan"; button "Filter" |
| ShReports | `/apps/shillinq/reports` | 1 | 0:  | pill "Sluiten"; field "Peildatum"; toggle "PDF"; toggle "Dit rapport inplannen"; button "Annuleren"; button "Genereren" |
| ShSalesInvoices | `/apps/shillinq/bookkeeping/accounts-receivable` | 3 | 4: ?; ?; table; pager | button "Aanbetalingsfactuur maken Op een order; "; button "buildiq"; pill "Alles"; pill "Verstuurd"; pill "Weergave opslaan"; button "Filter" |
| ShStock | `/apps/shillinq/inventory/stock-levels` | 1 | 11: ?; ?; Waardering en kostprijs verkopen; Cyclustelling oktober; Scanner | button "Downloaden"; button "buildiq"; button "Nieuw artikel"; pill "Boven bestelpunt"; button "Acties voor deze rij"; pill "Onder bestelpunt: bestelvoorstel" |
| ShSuppliers | `/apps/shillinq/bookkeeping/payees` | 3 | 6: Contracten die binnen 90 dagen aflopen; ?; tabs; table; table | button "Acties"; button "buildiq"; pill "Verlopen"; pill "Binnen 90 dagen"; pill "Met raamovereenkomst"; button "Filter" |
| ShTaxes | `/apps/shillinq/taxes/overview` | 0 | 9: ?; ?; ICP-opgaaf Q3 2026; Jaarrekening deponeren bij de KvK (SBR); ? | button "Downloaden"; button "buildiq"; button "Nieuwe aangifte"; button "Acties"; pill "Klaar om in te dienen"; pill "Ingediend" |
| ShVatReturn | `/apps/shillinq/vat-returns/92264d2d-04eb-448d-9e98-f62165fb1308` | 2 | 5: Rubrieken uit de boekhouding; Controles voor indienen; Gedeeltelijk aftrekbaar; tabs; table | button "Indienen bij Belastingdienst"; button "buildiq"; pill "Klaar om in te dienen"; button "Acties"; row "Rubriek 1a sluit aan op omzetrekeningen"; pill "Geslaagd" |
