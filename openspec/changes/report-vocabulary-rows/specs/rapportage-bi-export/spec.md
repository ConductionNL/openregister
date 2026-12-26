## ADDED Requirements

### Requirement: A grouped section lists every value of its vocabulary

A `grouped` report section MAY name a vocabulary with `vocabulary`: `true` for the concept scheme its `groupBy` property is declared with, or the uri of a concept scheme. Every value the vocabulary offers MUST then be a row of the section, in the vocabulary's order, with 0 where no object matched, and each row MUST carry the value's label. A value that objects carry and the vocabulary does not offer MUST follow after the vocabulary's rows under its own key. The writers MUST show a row's label when it has one. A vocabulary that cannot be read MUST be refused with a message naming the section. A section without `vocabulary` MUST give the same rows as before.

#### Scenario: Every vocabulary value is a row
- GIVEN a vocabulary of 17 categories and objects in only 5 of them
- WHEN a grouped section groups by the category with the vocabulary attached
- THEN 17 rows appear with their labels, 12 of them with zero
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportVocabularyRowsTest::testEveryVocabularyValueIsARowWithItsLabelAndZeroWhereNothingMatched

#### Scenario: A value outside the vocabulary is kept
- GIVEN objects carrying a value the vocabulary does not offer
- WHEN the section groups by that property with the vocabulary attached
- THEN that value follows after the vocabulary's rows with its own count
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportVocabularyRowsTest::testASchemeUriNamesTheVocabularyAndAValueOutsideItFollowsUnderItsOwnKey

#### Scenario: An unreadable vocabulary is refused
- GIVEN a section whose `vocabulary` names nothing that can be read
- WHEN the report renders
- THEN it fails with a message naming the section
- @e2e exclude behaviour with no screen of its own; asserted by phpunit:Search\Service\Reporting\ReportVocabularyRowsTest::testAVocabularyThatCannotBeReadIsRefusedNamingTheSection
