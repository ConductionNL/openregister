<?php

/**
 * SearchFieldTerms: refusals carry the raw term, and labels need a property definition with titles.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Exception\SearchTermSyntaxException;
use OCA\OpenRegister\Service\Schemas\PropertyTitles;
use OCA\OpenRegister\Service\Search\SearchFieldSchema;
use OCA\OpenRegister\Service\Search\SearchFieldTerms;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Search\SearchFieldTerms::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchFieldTermsResult::class)]
#[UsesClass(\OCA\OpenRegister\Exception\SearchTermSyntaxException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Search\SearchFieldSchema::class)]
final class SearchFieldTermsRefusalTest extends TestCase {

	/**
	 * Every refusal names the raw term it refused.
	 *
	 * @return void
	 */
	public function testEveryRefusalCarriesTheRawTerm(): void {
		$properties = ['status' => ['type' => 'string'], 'Status' => ['type' => 'string'], 'title' => ['type' => 'string']];
		$terms      = ['status:open', 'title:a title:b', 'title:"" fiets', 'title:a OR fiets'];
		foreach ($terms as $term) {
			try {
				(new SearchFieldTerms())->split($term, new SearchFieldSchema(properties: $properties, language: null));
				$this->fail('Refusal expected for '.$term);
			} catch (SearchTermSyntaxException $e) {
				$this->assertSame($term, $e->getTerm(), $term);
			}
		}
	}//end testEveryRefusalCarriesTheRawTerm()

	/**
	 * A property definition that is no array, or has no titles, resolves by technical name only.
	 *
	 * @return void
	 */
	public function testAPropertyWithoutTitlesResolvesByItsTechnicalNameOnly(): void {
		$properties = ['status' => 'string', 'title' => ['type' => 'string', PropertyTitles::KEY => 'Titel']];

		$byName = (new SearchFieldTerms())->split('status:open title:x', new SearchFieldSchema(properties: $properties, language: 'nl'));
		$this->assertSame(['status' => 'open', 'title' => 'x'], $byName->filters);

		$byLabel = (new SearchFieldTerms())->split('titel:x', new SearchFieldSchema(properties: $properties, language: 'nl'));
		$this->assertSame([], $byLabel->filters);
		$this->assertSame('titel:x', $byLabel->remaining);
	}//end testAPropertyWithoutTitlesResolvesByItsTechnicalNameOnly()

	/**
	 * An empty label in the regional tag falls back to the base language, matched case-insensitively.
	 *
	 * @return void
	 */
	public function testAnEmptyRegionalLabelFallsBackToTheBaseLanguage(): void {
		$properties = ['status' => ['type' => 'string', PropertyTitles::KEY => ['NL-be' => '', 'nl' => 'Toestand']]];

		$result = (new SearchFieldTerms())->split('TOESTAND:open AND AND fiets AND', new SearchFieldSchema(properties: $properties, language: 'nl-BE'));

		$this->assertSame(['status' => 'open'], $result->filters);
		$this->assertSame('fiets', $result->remaining);
	}//end testAnEmptyRegionalLabelFallsBackToTheBaseLanguage()
}//end class
