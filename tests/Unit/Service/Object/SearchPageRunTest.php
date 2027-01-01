<?php

/**
 * The state one paginated search carries between its steps.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use ArrayObject;
use Error;
use OCA\OpenRegister\Service\Object\SearchPageRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-view-based-search-composition
 */
#[CoversClass(SearchPageRun::class)]
class SearchPageRunTest extends TestCase {

	/**
	 * A new run starts with no scope, no count query, no chunk groups and no term groups.
	 *
	 * @return void
	 */
	public function testANewRunStartsEmpty(): void {
		$run = new SearchPageRun(query: ['_search' => 'zaak'], metrics: new ArrayObject());

		self::assertSame(expected: ['_search' => 'zaak'], actual: $run->query);
		self::assertSame(expected: [], actual: $run->scope);
		self::assertSame(expected: [], actual: $run->countQuery);
		self::assertSame(expected: [], actual: $run->chunkArmGroups);
		self::assertSame(expected: [], actual: $run->termGroups);
	}//end testANewRunStartsEmpty()

	/**
	 * The metrics object is shared, so a timing a step records is visible to the caller.
	 *
	 * @return void
	 */
	public function testTheMetricsAreSharedWithTheCaller(): void {
		$metrics = new ArrayObject();
		$run     = new SearchPageRun(query: [], metrics: $metrics);

		$run->metrics['facets'] = 12.5;

		self::assertSame(expected: 12.5, actual: $metrics['facets']);
	}//end testTheMetricsAreSharedWithTheCaller()

	/**
	 * The query of a run cannot be replaced once the run exists.
	 *
	 * @return void
	 */
	public function testTheQueryCannotBeReplaced(): void {
		$run = new SearchPageRun(query: ['a' => 1], metrics: new ArrayObject());

		$this->expectException(exception: Error::class);
		$run->query = ['a' => 2];
	}//end testTheQueryCannotBeReplaced()

	/**
	 * Two runs keep their own steps' state apart.
	 *
	 * @return void
	 */
	public function testTwoRunsDoNotShareState(): void {
		$first  = new SearchPageRun(query: [], metrics: new ArrayObject());
		$second = new SearchPageRun(query: [], metrics: new ArrayObject());

		$first->termGroups = [['huis', 'woning']];

		self::assertSame(expected: [['huis', 'woning']], actual: $first->termGroups);
		self::assertSame(expected: [], actual: $second->termGroups);
	}//end testTwoRunsDoNotShareState()
}//end class
