# Tasks: property-code-list-from-concept-scheme

## 1. Schema and validation

- [x] 1.1 `x-openregister-concepts` in the schema validator; refuse beside `enum`.
  - **ALREADY BUILT, AND FOUND BY LOOKING RATHER THAN BY THE BRANCH CHECK.**
    `gh pr list` and `git ls-remote` for this slug found nothing, and the code
    was there anyway: `lib/Service/Vocabulary/` ships
    `CodedPropertyDeclaration`, its factory, `CodedValueGuard`,
    `CodedOptionsBuilder`, `CodedFilterExpander` and
    `CodedValueValidationListener`, with unit tests, shipped by
    `code-list-lifecycle-and-hierarchy` (#3725). Checking for a PR is not
    checking for the feature.
  - WHAT THIS PASS ADDED is the half that arrived after it: openregister#3883
    published `conceptScheme` as a vocabulary modifier, because that is what an
    extending form can forward and what a case-type editor writes. Two
    spellings of one binding, from two directions, neither knowing about the
    other. The factory now reads BOTH into one declaration, so the validator,
    the option builder and the filter expander cannot disagree about which
    property is coded, and `competingSpellings()` reports a property carrying
    both rather than resolving it by a precedence nobody knows.
  - DONE 2026-09-18 in a second pass: `CodedChoiceDeclaration::assert()`, called
    from `PropertyValidatorHandler::validateProperty()` beside the generated
    identifier guard and throwing in the same exception family, so every
    schema-save path answers it as a 422 naming the property without learning
    about the annotation. It refuses a scheme beside a literal `enum`, and a
    property declaring BOTH spellings of the binding, which also gives
    `competingSpellings()` the production caller #3887 left it without.
  - `@spec openspec/changes/property-code-list-from-concept-scheme/specs/skos-concept-registers/spec.md`
- [x] 1.2 Value-in-scheme check in `ValidationHandler` through the concept resolution API, cached per (scheme, version) per request.
  - Built by `code-list-lifecycle-and-hierarchy`: `CodedValueGuard` behind
    `CodedValueValidationListener`. This pass only widened what counts as a
    coded property, so a field declaring the simple spelling is now checked by
    the guard that was already there rather than saving any value at all.

## 2. Read side

- [x] 2.1 Bounded options on the schema read with negotiated labels; `@self.labels` on `_extend`; facet labels.
  - Built by `code-list-lifecycle-and-hierarchy`: `CodedOptionsBuilder` behind
    `VocabularyController::propertyOptions()`. A property declaring the simple
    spelling reaches it through the same factory, so its options are offered
    without any change here.

## 3. Tests

- [x] 3.1 `tests/e2e/ci/concept-code-list.spec.ts`: declare a property on a scheme, pick a value in the form, save.
  - Written and tagged, NOT RUN: there is no Playwright runner on the build
    host, so the nightly owns it. It follows `code-list-lifecycle.spec.ts`,
    including the per-run uri prefix and the teardown that re-resolves by it.
  - IT WRITES BOTH SPELLINGS, on two properties of one schema. A spec writing
    only one would pass while the other silently stopped being read, which is
    the failure the one-reader factory exists to prevent.
  - The control runs first and asks the VOCABULARY endpoint for the key. Every
    other assertion is about a key that endpoint has to name; without it the
    suite measures a key only this spec believes in.
  - The options route is `/api/vocabulary/options`, read out of
    `appinfo/routes.php` rather than guessed from the controller: the method is
    `propertyOptions` and the URL is not.
- [x] 3.2 Unit tests for the validator, the check, deprecation, options paging and labels.
  - DONE 2026-11-13 in a third pass, and it found that 1.2 was not done. `CodedValueGuard` SKIPPED a value its scheme does not hold, with a comment saying this change refuses it, while 1.2 above was ticked as built by the guard. So a value outside the scheme was saved. The guard now refuses it, naming the property and the scheme (`CodedValueRefusals::notInScheme()`); an unreadable or unseeded scheme still refuses nothing. A deprecated concept was not refused on write either (only left out of the options); `deprecatedViolation()` refuses it unless the declaration sets `allowDeprecated`.
  - `tests/Unit/Service/Vocabulary/PropertyCodeListScenariosTest.php` drives the spec scenarios through the real guard and option builder: a value outside the scheme is a 422 naming both; a concept added later is accepted with no schema save; a deprecated concept is refused unless allowed; an unreadable scheme refuses nothing; twelve concepts come back as twelve options labelled in the asked language. Validator, window, leaf, group and label cases were already covered (`CodedChoiceDeclarationTest`, `CodedValueGuardTest`, `CodedOptionsBuilderGoldenTest`).
  - `CodedValueGuardGoldenTest` pinned the old skip ("skipped values") and now pins the refusal.
  - NOT DONE: options PAGING. `CodedOptionsBuilder::options()` returns the whole option list; there is no first page, count or search hint (design D-3), so there is nothing to page in a test. That is a build item, not a test item.
  - DONE 2026-11-14 in a fourth pass: the flat options answer of `GET /api/vocabulary/options` is bounded (design D-3) by `CodedOptionPage`: one page of at most 200 options, searched by `q` over label, notation and value, with `total` (every matching option), `limit`, `offset`, `page`, `pages` and `searchHint` (more options than one page holds). The parameters follow the concept list on the same controller (`q`, `_limit`, `_offset`). A scheme within one page comes back whole, as before, with the paging keys added. The tree answer is unchanged. Verified by `VocabularyControllerA24GoldenTest::testTheOptionsAreOnePageWithACountAndASearchHint`; the envelope pinned by `testAnOptionsReadByLeftOrRightOnlyIsRefusedOrResolved` gains the paging keys.

## 4. Discovery wave 1 (CT-4)

- [x] 4.1 Refuse a choice property with an empty `enum` and no concept scheme, naming the property.
  - **ALREADY REFUSED, AND A SECOND REFUSAL WAS WRITTEN AND REMOVED.**
    `PropertyValidatorHandler` throws "'enum' at '<path>' must be a non-empty
    array", with `testValidatePropertyRejectsEmptyEnum` on the sentence. A
    refusal added in `CodedChoiceDeclaration` shadowed it with different words
    for one defect, which is how an app ends up with two error messages for one
    mistake. Found by running the suite, not by reading the file: the new
    refusal threw first and the existing test failed on the wrong sentence.
- [x] 4.2 Hand the editor half to the dossiq lane for `code-lists-from-concepts`: the Properties tab has no input for `enumValues`, study row A4.
  - Handed over 5 Dec 2026 (lane or-08) through COORDINATOR-QUEUE.md, HANDOFF dossiq for `code-lists-from-concepts`.
- [x] 4.3 Record that the B3 half, options narrowed by another property's value, is carried by `code-list-lifecycle-and-hierarchy` REQ-CLH-002.
  - Recorded: `openspec/specs/skos-concept-registers/spec.md` REQ-CLH-002 ("A property uses the hierarchy, the context and the weights") narrows the option subset to the value of another property or a declared context; nothing for B3 is left in this change.
- [x] 4.4 Resolve the `conceptScheme` spelling by slug as its published description says. Added 28 Sep 2026 by the owner moves pass, from nextcloud-vue's merged change `form-options-from-concept-scheme` (Cross-project dependencies): "its published `conceptScheme` modifier says the value is the scheme 'by slug' (`lib/Service/Schemas/PropertyValidatorHandler.php:523-527`), while the options path looks the scheme up by its `uri` only (`lib/Service/Vocabulary/ConceptRepository.php:211-216`). A binding by slug returns no options unless the slug is also the scheme's uri." At 555af7212, `CodedPropertyDeclarationFactory::rawAnnotation()` passes the slug on as `scheme` (`:117-133`). Resolve a `scheme` value by uri, then by slug, then by uuid, in one place used by the validator, the options and the filter expander. Verify: a unit test binds a property with `conceptScheme: "gemeenten"` to a scheme whose uri is `https://example.org/gemeenten`, and reads its options, a value-in-scheme check and a filter expansion.
  - DONE: `ConceptRepository::scheme()` resolves a reference by uri, then by slug (`@self.slug`), then by uuid (only for a uuid-shaped reference, the column being typed). It is the one method all three readers reach through `conceptsOf()`: `CodedValueGuard`, `CodedOptionsBuilder` and `CodedFilterExpander`. The uri is still asked first, so a slug equal to another scheme's uri cannot take its place.
  - Verified by `tests/Unit/Service/Vocabulary/ConceptSchemeBySlugTest.php`: `conceptScheme: "gemeenten"` against a scheme whose uri is `https://example.org/gemeenten` yields its options, a value-in-scheme answer (and a refusal for a value outside it) and a branch filter expansion; red without the change. Three existing tests that pinned the exact query list now also pin the slug fallback query.
