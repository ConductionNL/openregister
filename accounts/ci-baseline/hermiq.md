# hermiq main-green (lane main-green-hermiq)

## 2026-12-14T19:10:51Z cc-8 (main push run 49313294259, c18b0286)
- PHPUnit legs (all 8 red): a fatal at about 29%: OpenRegister's searchObjectsPaginated() now takes SearchOptions instead of deleted/ids/uses/views. It's also a production bug: ContextRetrievalHandler::searchKeywordOnly passed views: (Unknown named parameter). Fixed in hermiq#2391 (lib call, test stubs + SearchOptions/ObjectSelection stubs, vector test mock, golden test unpacks SearchOptions so the fixture is unchanged). MERGE PLEASE.
- Still failing after #2391 (stub-mode unit suite, all pre-existing): SessionMessagesGoldenTest (case 5), AnalyticsComputeGoldenTest (case 0), ReasoningOllamaChatTest x2 (think flag null). Next worker: start there.
- Other red jobs not touched this run: psalm, phpmd, phpstan, Security (composer), eslint/stylelint (#2386), check:specs (#2387), format (#2390), Hydra, Newman, Playwright.
