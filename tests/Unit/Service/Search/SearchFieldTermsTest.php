<?php

/**
 * SearchFieldTerms tests: a field name typed in a search resolves through the
 * property's technical name and its name in the active language.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Exception\SearchTermSyntaxException;
use OCA\OpenRegister\Service\Search\SearchFieldSchema;
use OCA\OpenRegister\Service\Search\SearchFieldTerms;
use PHPUnit\Framework\TestCase;

/**
 * REQ-SQF-005: field names in the active language, an ambiguous name refused.
 */
final class SearchFieldTermsTest extends TestCase {

	/**
	 * A schema with `assignee` named `behandelaar` in Dutch and `status` named `Status` everywhere.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function properties(): array {
		return [
			'assignee' => ['type' => 'string', 'title' => 'Assignee', 'titles' => ['nl' => 'behandelaar', 'en' => 'Assignee']],
			'status' => ['type' => 'string', 'title' => 'Status'],
			'title' => ['type' => 'string'],
		];
	}//end properties()

	/**
	 * A Dutch field name finds the property.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-query-resolves-field-names-through-the-propertys-own-label-req-sqf-005
	 */
	public function testADutchFieldNameFindsTheProperty(): void {
		$result = (new SearchFieldTerms())->split(search: 'behandelaar:me', schema: new SearchFieldSchema(properties: $this->properties(), language: 'nl'));

		$this->assertSame(['assignee' => 'me'], $result->filters);
		$this->assertSame('', $result->remaining);
	}//end testADutchFieldNameFindsTheProperty()

	/**
	 * The base language answers for a regional tag, and case does not matter.
	 *
	 * @return void
	 */
	public function testARegionalTagFallsBackToItsBaseLanguage(): void {
		$result = (new SearchFieldTerms())->split(search: 'Behandelaar:jan dakkapel', schema: new SearchFieldSchema(properties: $this->properties(), language: 'nl-BE'));

		$this->assertSame(['assignee' => 'jan'], $result->filters);
		$this->assertSame('dakkapel', $result->remaining);
	}//end testARegionalTagFallsBackToItsBaseLanguage()

	/**
	 * The technical name always resolves; a label in another language does not.
	 *
	 * @return void
	 */
	public function testWithoutALabelInTheLanguageOnlyTheTechnicalNameResolves(): void {
		$terms = new SearchFieldTerms();

		$this->assertSame(['assignee' => 'me'], $terms->split(search: 'assignee:me', schema: new SearchFieldSchema(properties: $this->properties(), language: 'de'))->filters);
		$this->assertSame([], $terms->split(search: 'behandelaar:me', schema: new SearchFieldSchema(properties: $this->properties(), language: 'de'))->filters);
		$this->assertSame('behandelaar:me', $terms->split(search: 'behandelaar:me', schema: new SearchFieldSchema(properties: $this->properties(), language: null))->remaining);
	}//end testWithoutALabelInTheLanguageOnlyTheTechnicalNameResolves()

	/**
	 * A word with a colon that names no property stays a word.
	 *
	 * @return void
	 * @spec openspec/specs/zoeken-filteren/spec.md#scenario-a-word-with-a-colon-that-names-no-property-stays-a-word
	 */
	public function testAColonWordThatNamesNoPropertyStaysAWord(): void {
		$result = (new SearchFieldTerms())->split(search: 'https://example.org 12:30', schema: new SearchFieldSchema(properties: $this->properties(), language: 'nl'));

		$this->assertSame([], $result->filters);
		$this->assertSame('https://example.org 12:30', $result->remaining);
	}//end testAColonWordThatNamesNoPropertyStaysAWord()

	/**
	 * A quoted value is one value, and a field term inside a phrase is part of the phrase.
	 *
	 * @return void
	 */
	public function testQuotedValuesAndPhrases(): void {
		$terms = new SearchFieldTerms();

		$this->assertSame(['status' => 'in behandeling'], $terms->split(search: 'status:"in behandeling"', schema: new SearchFieldSchema(properties: $this->properties(), language: 'nl'))->filters);
		$this->assertSame([], $terms->split(search: '"status:open is een woord"', schema: new SearchFieldSchema(properties: $this->properties(), language: 'nl'))->filters);
	}//end testQuotedValuesAndPhrases()

	/**
	 * An AND that joined a field term to the words does not dangle once the term is a filter.
	 *
	 * @return void
	 */
	public function testAnAndJoiningAFieldTermIsDropped(): void {
		$terms = new SearchFieldTerms();

		$this->assertSame('dakkapel', $terms->split(search: 'behandelaar:me AND dakkapel', schema: new SearchFieldSchema(properties: $this->properties(), language: 'nl'))->remaining);
		$this->assertSame('dakkapel AND schuur', $terms->split(search: 'dakkapel AND status:open AND schuur', schema: new SearchFieldSchema(properties: $this->properties(), language: 'nl'))->remaining);
	}//end testAnAndJoiningAFieldTermIsDropped()

	/**
	 * Two properties sharing one name in the active language: refused, naming both.
	 *
	 * @return void
	 */
	public function testAnAmbiguousNameIsRefusedNamingBothProperties(): void {
		$properties = $this->properties();
		$properties['handler'] = ['type' => 'string', 'titles' => ['nl' => 'Behandelaar']];

		try {
			(new SearchFieldTerms())->split(search: 'dakkapel behandelaar:me', schema: new SearchFieldSchema(properties: $properties, language: 'nl'));
			$this->fail('An ambiguous field name was not refused.');
		} catch (SearchTermSyntaxException $exception) {
			$this->assertStringContainsString('assignee', $exception->getReason());
			$this->assertStringContainsString('handler', $exception->getReason());
			$this->assertSame(10, $exception->getPosition());
		}
	}//end testAnAmbiguousNameIsRefusedNamingBothProperties()

	/**
	 * A technical name of one property that is another property's label is ambiguous too.
	 *
	 * @return void
	 */
	public function testATechnicalNameThatIsAnotherPropertysLabelIsAmbiguous(): void {
		$properties = $this->properties();
		$properties['behandelaar'] = ['type' => 'string'];

		$this->expectException(SearchTermSyntaxException::class);
		$this->expectExceptionMessageMatches('/assignee, behandelaar/');
		(new SearchFieldTerms())->split(search: 'behandelaar:me', schema: new SearchFieldSchema(properties: $properties, language: 'nl'));
	}//end testATechnicalNameThatIsAnotherPropertysLabelIsAmbiguous()

	/**
	 * A field term is a filter: next to OR, NOT or a bracket it is refused, not guessed.
	 *
	 * @return void
	 */
	public function testAFieldTermOutsideAConjunctionIsRefused(): void {
		foreach (['behandelaar:me OR dakkapel', 'NOT behandelaar:me', '(dakkapel schuur) behandelaar:me'] as $search) {
			try {
				(new SearchFieldTerms())->split(search: $search, schema: new SearchFieldSchema(properties: $this->properties(), language: 'nl'));
				$this->fail("'$search' was not refused.");
			} catch (SearchTermSyntaxException $exception) {
				$this->assertStringContainsString('by AND only', $exception->getReason());
			}
		}
	}//end testAFieldTermOutsideAConjunctionIsRefused()

	/**
	 * The same property named twice is refused rather than one value silently winning.
	 *
	 * @return void
	 */
	public function testThePropertyNamedTwiceIsRefused(): void {
		$this->expectException(SearchTermSyntaxException::class);
		$this->expectExceptionMessageMatches('/named twice/');
		(new SearchFieldTerms())->split(search: 'behandelaar:me assignee:jan', schema: new SearchFieldSchema(properties: $this->properties(), language: 'nl'));
	}//end testThePropertyNamedTwiceIsRefused()
}//end class
