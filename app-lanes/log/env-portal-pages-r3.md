
## ag-7 2026-12-15T08:20:17Z (no code)
- #4604 (commonground PtEnvironment data line) needs a record context: recordHeads only draw when ContributionPage.recordPage.heading === 'record' and a record is open. The generic way is stackiq declaring a record page for clientEnvironments like pipelinq's PortalQuotes::recordPage() (['id' => 'environment', 'menu' => false, 'record' => ['collection' => 'clientEnvironments', 'titleFields' => ['host'], 'heading' => 'record'], 'blocks' => [['type' => 'detail', 'collection' => 'clientEnvironments']]]). Check first that /mijn/stackiq/clientEnvironments (linked by #4600/#4605) still resolves once stackiq declares pages: needs a render, so not done unrendered.
- Others still need data/decisions: PtTeam Organisatie + SSO (pipelinq organisation data), app switches (a stackiq client action), PtOrder 'Wie mag dit?' (no approval rule), cg PtUsers (workplace user data).

## cb-7 2026-12-15T10:36:41Z
- stackiq#2761 (feature/client-environment-record-page, ef34e7d9): the record page ag-7 asked for. Checked statically instead of by render: portaliq PortalPageResolver::normalisePages synthesises default pages only when none are declared, so stackiq now declares all six client list pages itself (ids and labels as synthesised) plus 'environment'. Rows of clientEnvironments open there via recordPageForRow. Next: once #2761 is merged, portaliq#4604 (draft, cg PtEnvironment data line) can be finished against that record page.
- Still waiting on data/decisions: PtTeam Organisatie + SSO (pipelinq organisation data), app switches (stackiq client action), PtOrder 'Wie mag dit?' (no approval rule), cg PtUsers (workplace user data).

## cb-7 2026-12-15T18:44:00Z
- portaliq#4604 finished: stackiq#2761 merged, record page 'environment' and the four fields verified on stackiq main; origin/main merged in (4ff4adc4); check:specs green, PHPUnit identical to main baseline; marked ready, MERGE PLEASE written.
- Remaining board items still need data/decisions (unchanged): PtTeam Organisatie + SSO, app switches (stackiq client action), PtOrder 'Wie mag dit?', cg PtUsers.
