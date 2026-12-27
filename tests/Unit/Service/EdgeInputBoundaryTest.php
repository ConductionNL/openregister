<?php

/**
 * Empty-input and loop-boundary cases for a collection-parsing service.
 *
 * `AcceptLanguageHeader::ranked()` takes an optional header and loops over its comma-separated
 * ranges, so it shows both scenarios: empty and neutral inputs fall back to an empty list, and
 * the loop gives the right answer for zero, one and several items.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Service\AcceptLanguageHeader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EdgeInputBoundaryTest extends TestCase {

	/**
	 * Empty, blank and wildcard-only headers have no language to rank.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function emptyHeaders(): array {
		return [
			'empty string'      => [''],
			'only spaces'       => ['   '],
			'wildcard'          => ['*'],
			'only separators'   => [',,'],
			'wildcard in a list' => ['*, ,'],
		];
	}//end emptyHeaders()

	/**
	 * Null-like and empty input falls back to an empty list.
	 *
	 * @param string $header The header value to rank.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-null-and-empty-input-edge-cases-are-covered
	 */
	#[DataProvider('emptyHeaders')]
	public function testEmptyInputFallsBackToEmptyList(string $header): void {
		$this->assertSame([], AcceptLanguageHeader::ranked(headerValue: $header));
	}//end testEmptyInputFallsBackToEmptyList()

	/**
	 * A zero quality value is kept and sorted last, not dropped as "empty".
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-null-and-empty-input-edge-cases-are-covered
	 */
	public function testZeroQualityIsKeptAndRanksLast(): void {
		$this->assertSame(['nl', 'en'], AcceptLanguageHeader::ranked(headerValue: 'en;q=0, nl'));
	}//end testZeroQualityIsKeptAndRanksLast()

	/**
	 * The loop over ranges handles none, one and several items.
	 *
	 * @return array<string, array{0: string, 1: array<int, string>}>
	 */
	public static function collectionSizes(): array {
		return [
			'no items'      => ['', []],
			'a single item' => ['fr', ['fr']],
			'several items' => ['de;q=0.5, nl, en;q=0.8', ['nl', 'en', 'de']],
			'ties keep order' => ['nl, en, de', ['nl', 'en', 'de']],
		];
	}//end collectionSizes()

	/**
	 * Zero, one and many items each produce the expected ranking.
	 *
	 * @param string             $header   The header value to rank.
	 * @param array<int, string> $expected The languages in ranked order.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md#scenario-loop-boundary-conditions-are-tested
	 */
	#[DataProvider('collectionSizes')]
	public function testLoopHandlesZeroOneAndManyItems(string $header, array $expected): void {
		$this->assertSame($expected, AcceptLanguageHeader::ranked(headerValue: $header));
	}//end testLoopHandlesZeroOneAndManyItems()
}//end class
