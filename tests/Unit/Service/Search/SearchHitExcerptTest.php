<?php

/**
 * SearchHitExcerpt: a window around the term in the object's own string values, else summary or description.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Service\Search\SearchHitExcerpt;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Search\SearchHitExcerpt::class)]
final class SearchHitExcerptTest extends TestCase {

	/**
	 * A term excerpt reads only the object's own string values.
	 *
	 * @return void
	 */
	public function testATermExcerptReadsOnlyOwnStringValues(): void {
		$excerpt = new SearchHitExcerpt();

		$this->assertSame('', $excerpt->of(['_text' => 'jansen', '@self' => 'jansen', 'n' => 7], 'jansen'));
		$this->assertSame('Piet Jansen', $excerpt->of(['_text' => 'jansen', 'name' => 'Piet Jansen'], 'jansen'));
	}//end testATermExcerptReadsOnlyOwnStringValues()

	/**
	 * A long value is cut to 60 characters on each side of the match, with an ellipsis where it goes on.
	 *
	 * @return void
	 */
	public function testALongValueIsCutAroundTheTerm(): void {
		$value = str_repeat('a', 100) . 'Jansen' . str_repeat('b', 100);

		$this->assertSame('…' . str_repeat('a', 60) . 'Jansen' . str_repeat('b', 60) . '…', (new SearchHitExcerpt())->of(['name' => $value], 'jansen'));
	}//end testALongValueIsCutAroundTheTerm()

	/**
	 * Without a term match, a short description is the excerpt as it is; a long one is cut at 100 characters.
	 *
	 * @return void
	 */
	public function testTheDescriptionFallbackExcerpt(): void {
		$excerpt = new SearchHitExcerpt();

		$this->assertSame('Kort.', $excerpt->of(['description' => 'Kort.'], ''));
		$this->assertSame(str_repeat('a', 100) . '…', $excerpt->of(['description' => str_repeat('a', 150)], 'zzz'));
	}//end testTheDescriptionFallbackExcerpt()

	/**
	 * The summary wins over the description; with neither, or only empty ones, the excerpt is empty.
	 *
	 * @return void
	 */
	public function testTheSummaryWinsAndEmptyValuesGiveNoExcerpt(): void {
		$excerpt = new SearchHitExcerpt();

		$this->assertSame('Sum', $excerpt->of(['summary' => 'Sum', 'description' => 'Desc'], ''));
		$this->assertSame('Desc', $excerpt->of(['summary' => '', 'description' => 'Desc'], ''));
		$this->assertSame('', $excerpt->of(['summary' => 3, 'description' => ''], ''));
		$this->assertSame(str_repeat('a', 100), $excerpt->of(['description' => str_repeat('a', 100)], ''));
	}//end testTheSummaryWinsAndEmptyValuesGiveNoExcerpt()

	/**
	 * Only keys that are not `@self` and not `_`-prefixed are the object's own.
	 *
	 * @return void
	 */
	public function testOnlyNonMetadataKeysAreOwnKeys(): void {
		$excerpt = new SearchHitExcerpt();

		$this->assertTrue($excerpt->isOwnKey('name'));
		$this->assertFalse($excerpt->isOwnKey('@self'));
		$this->assertFalse($excerpt->isOwnKey('_chunk'));
	}//end testOnlyNonMetadataKeysAreOwnKeys()
}//end class
