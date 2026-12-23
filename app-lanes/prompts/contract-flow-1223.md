# Lane contract-flow-1223: quotation -> signed in the portal -> contract (+SLA) -> billing

Repos: ConductionNL/pipelinq (quotes: lib/Settings/register.d/97-quotes.json, quote templates, SLA engine 55-sla-engine.json, salesContract), shillinq (invoicing: RecurringInvoiceProfile, PaymentTerm, InvoiceBatchService), portaliq (Mijn Conduction: signing flow docs/operations/signing-a-document.md, boards conduction/PtContracts + PtContractSign merged in design-system#1594), workspace-demo (seed). Base `main` each.

## Ruben's decisions (23 Dec 2026)
- A **quotation** is made for a client; the client **signs it in Mijn Conduction**; the **signed quotation is the contract** (no separate contract document). A hosting quotation carries an **SLA**; signing it activates that SLA for the environment.
- **Billing**:
  - contracts are billed **yearly on 1 December for the next year**; the date is **configuration** (not hardcoded);
  - a contract **signed during December** is billed **immediately for the next year**;
  - **on signing**: bill the **implementation** (one-off lines of the quotation) AND **hosting for the rest of the signing year**: monthly price x months **from the signing month to December inclusive** (signed 15 March = 10 months);
  - payment term default 14 days (shillinq#4152, merged).
- Three quotation kinds, each with a test:
  1. **hosting + SLA** (recurring monthly price, setup fee): first case = the environment **https://cloud.zuiddrecht.nl** at **EUR 0 per month and no setup fee**, with an SLA;
  2. **build**: a single amount, once (no recurring part);
  3. **strip card (strippenkaart)**: hours bought, **billed once at signing, valid 12 months** from signing; the portal shows hours bought / used / left and the expiry (strip-card collection: lane mijn-conduction-data-1222 item 5; boards PtStripCards).
- Procedures are configuration: quote kinds, the billing date and the pro-rata rule live in config/templates; code is generic and named by what it does.

## Build
1. pipelinq: quote kinds (template + lines: recurring monthly, one-off, hours bundle), SLA reference on a hosting quote, a `sign` / `decline` / `viewDocument` action set on quotes for the portal (portaliq signing contract), and on signing: the quote becomes the contract (state + signedAt + signer, evidence kept), SLA activated for the environment.
2. shillinq: on a signed quote, the invoices: implementation one-off; pro-rata hosting (signing month..December); December-signing = next year now; the yearly run on the configured date for the next year (RecurringInvoiceProfile); strip card one-off with validity 12 months.
3. portaliq: Mijn Conduction lists quotes waiting for signature (Overzicht + Documenten > Contracten), the sign dialog per board PtContractSign; signed quotes show as contracts.
4. workspace-demo seed: a local demo client "Gemeente Zuiddrecht" with a demo contact who signs in on the portal, an environment record for cloud.zuiddrecht.nl owned by it, and the three quotations above ready to sign.

## Verify
Unit tests for the billing rules (signing in March, in December, on 30 November; strip-card expiry), a node/spec test for the portal sign flow, `composer check:strict` once per repo before push (COMPOSER_PROCESS_TIMEOUT=0). The laptop coordinator runs the end-to-end flow on local :8080 (mirrors cloud) before anything goes to cloud. One PR per repo-step; READY with head sha in `accounts/lastrun/contract-flow-1223`.

## Rules
Any register/schema change bumps the register and schema version ABOVE main's at the moment you write READY; never set the app version in appinfo/info.xml (the release step does); after READY push nothing more to that branch. No AI trailers. Never rebase a pushed branch. Kill processes by PID only. Never deploy to cloud.
