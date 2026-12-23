# contract-flow-1223 notes

## 2026-12-23T06:56:59Z cb-8 (opus): what already exists (pipelinq main), no code yet
- Quote side is mostly there: salesQuote (status draft/sent/accepted/rejected/expired/ordered, paymentTerm, lines, vatBreakdown, request), salesQuoteLine.kind enum is only catalogue|own (no recurring/one-off/hours yet), acceptance fields openedAt/acceptedAt/acceptedName/acceptedStatements (register.d 99-z...-quote-opened-and-accepted.json), filinq signing fields signingRequestId/signingStatus/signedAt/signedBy/signedDocument (99-z...-quote-signing.json) with lib/Service/Quote/QuoteSigningRequester.php + lib/Listener/QuoteSigningConcludedListener.php.
- Portal: lib/Portal/PortalQuotes.php gives collection myQuotes (scopeField client, scopeClaim clientId, filter status sent..ordered), myQuoteLines, page + recordPage and action acceptQuote (three statements + name). It is wired ONLY into customerContribution() (audience customer, zuidwaard). lib/Controller/PortalQuoteController.php already accepts AUDIENCES ['customer','client'], and the client audience scopes on the same clientId claim.
- Nothing turns an accepted/signed quote into a salesContract yet (grep salesContract in lib/Service/Quote, lib/Listener: none). salesContract has billingInterval/valuePerInterval/lineItems/invoicedAt/invoiceHistory; SLA: slaPolicy (55-sla-engine.json) has customerScope/appliesTo but no link from a quote or environment.

## Plan, step 1 (pipelinq, one PR)
1. clientContribution(): add PortalQuotes::collection() + linesCollection() to clientCollections(), acceptAction() to clientActions(), page()+recordPage() to pages. DECIDED here: give the client page 'menu' => false (a DigiD resident on a municipal client portal signs in as client without clientId and must not get an empty Offertes tab); mijn-conduction names it explicitly (Documenten group item pipelinq:myQuotes, and the PtContracts 'te tekenen' list). Regenerate tests/Unit/Portal/PortalContributionGolden.json (client audience) and assert the client manifest carries myQuotes/acceptQuote.
2. salesQuoteLine.kind: add recurringMonthly, oneOff, hoursBundle (keep catalogue/own); salesQuote: quoteKind hosting|build|stripCard, slaPolicyRef, environmentRef; bump schema + register above main at READY.
3. On accepted (listener on the quote's status -> accepted, or the signing conclusion): create the salesContract from the quote (sourceQuoteRef, lines, signedAt, signer), status active; hosting quote: activate its slaPolicy for the environment.
Then shillinq billing rules (step 2 of the lane prompt), portaliq PtContracts/PtContractSign (step 3), seed (step 4).

## 2026-12-23T07:03:20Z cb-8 (opus)
- Step 1.1 done: pipelinq#5536 (feature/client-quotes-in-portal, non-draft, READY head aee4e9f). Golden re-recorded; testEveryStatusColumnNamesEveryStatusInDutch now skips non-ticket collections. No schema change. composer route: cached deps installed in ~1 min.
- portaliq follow-up once released: mijn-conduction names pipelinq:quotes (Documenten > Contracten 'te tekenen', Overzicht card).
- Next: 1.2 (quote kinds + quoteKind/slaPolicyRef/environmentRef, bump schema+register above main at READY), then 1.3 (accepted quote -> salesContract).

## 2026-12-23T07:30:12Z jc-8 (opus)
- Steps 1.2 + 1.3 done: pipelinq#5537 (feature/quote-kinds-to-contract, non-draft, READY head ab1c49ed). salesQuote.quoteKind/slaPolicy/environment/contract; salesQuoteLine.kind + recurringMonthly/oneOff/hoursBundle; salesContract + sourceQuoteRef/quoteKind/slaPolicyRef/environment/signedAt/signedBy/oneOffValue/hoursBought. QuoteAcceptedContractListener -> QuoteContract::make (idempotent via quote.contract). Register 1.17.0.
- Left in pipelinq: activating the slaPolicy on the environment itself (slaPolicy.customerScope/appliesTo) - the contract only carries slaPolicyRef + environment for now.
- Next: step 2 shillinq billing rules (starting now in the same run).
- 2026-12-23T07:34:24Z jc-8: step 2a READY shillinq#4163 (feature/contract-billing-rules, head 894c8bca): lib/Service/Billing/ContractBillingPlan.php (atSigning, isRunDay, year, billingDay from app config contractBillingDate default 12-01). Interpretation: a December signing gets December (1 month) plus next year.
- Next (step 2b, shillinq): a listener/job that reads a new pipelinq salesContract (sourceQuoteRef set, quoteKind) and creates the ARInvoices from ContractBillingPlan::atSigning through the invoicing surfaces; yearly run on isRunDay via RecurringInvoiceProfile. Then step 3 portaliq, step 4 seed.
- 2026-12-23T07:36:06Z jc-8: step 4 READY workspace-demo#373 (feature/zuiddrecht-quotes-to-sign, head e1416b42): cd-env-zuiddrecht-cloud + cd-quote-hosting/build/stripcard with lines. Next: step 3 portaliq.
