<?php

/**
 * Unit tests for SnippetSearch and the property path of SnippetBuilder that uses it.
 *
 * A search parses into lower-cased, unique terms of at least two characters,
 * longest first, and keeps the text as typed for the stemmer. The builder asks
 * the caller's read check only about string-valued properties, in schema
 * order, and stops at the first match.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Search\SnippetBuilder;
use OCA\OpenRegister\Service\Search\SnippetSearch;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SnippetSearch::class)]
#[CoversClass(SnippetBuilder::class)]
final class SnippetSearchTest extends TestCase {

	public function testTermsAreLowerCasedUniqueAndLongestFirst(): void {
		$query = SnippetSearch::parse(search: '  Bouw  OMGEVINGSVERGUNNING bouw  ');

		$this->assertSame(['omgevingsvergunning', 'bouw'], $query->terms);
		$this->assertSame('  Bouw  OMGEVINGSVERGUNNING bouw  ', $query->text);
	}

	public function testQuotesWildcardsAndOneCharacterWordsAreDropped(): void {
		$query = SnippetSearch::parse(search: '"zaak" a* %vergunning% x');

		$this->assertSame(['vergunning', 'zaak'], $query->terms);
	}

	public function testANumericTermStaysAString(): void {
		$query = SnippetSearch::parse(search: '2026 12');

		$this->assertSame(['2026', '12'], $query->terms);
	}

	public function testAnEmptySearchHasNoTerms(): void {
		$this->assertSame([], SnippetSearch::parse(search: '   ')->terms);
		$this->assertNull((new SnippetBuilder())->forProperty(search: 'a', object: ['titel' => 'a'], properties: ['titel' => []]));
	}

	public function testTheReadCheckIsAskedOnlyForStringValuesUntilTheFirstMatch(): void {
		$asked = [];
		$mayRead = static function (string $name) use (&$asked): bool {
			$asked[] = $name;
			return true;
		};
		$object = ['nummer' => 7, 'titel' => 'Een vergunning', 'omschrijving' => 'Nog een vergunning'];
		$properties = ['nummer' => [], 'titel' => [], 'omschrijving' => []];

		$snippet = (new SnippetBuilder())->forProperty(search: 'vergunning', object: $object, properties: $properties, mayRead: $mayRead);

		$this->assertSame('titel', $snippet['property']);
		$this->assertSame('Een <mark>vergunning</mark>', $snippet['text']);
		$this->assertSame(['titel'], $asked);
	}

	public function testAnUnreadablePropertyIsSkippedForTheNextOne(): void {
		$object = ['titel' => 'Een vergunning', 'omschrijving' => 'Nog een vergunning'];
		$properties = ['titel' => [], 'omschrijving' => []];

		$snippet = (new SnippetBuilder())->forProperty(
			search: 'vergunning',
			object: $object,
			properties: $properties,
			mayRead: static fn (string $name): bool => $name !== 'titel'
		);

		$this->assertSame('omschrijving', $snippet['property']);
	}
}//end class
