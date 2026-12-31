<?php

/**
 * SizeTallyTest: the tally counts saved and failed items apart.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service;

use OCA\OpenRegister\Search\Service\SizeTally;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\SizeTally::class)]
class SizeTallyTest extends TestCase {

	/**
	 * A new tally reports nothing processed and nothing failed.
	 *
	 * @return void
	 */
	public function testANewTallyIsEmpty(): void {
		$this->assertSame(['processed' => 0, 'failed' => 0], (new SizeTally())->toArray());
	}//end testANewTallyIsEmpty()

	/**
	 * Saved items and failures are counted in their own counters.
	 *
	 * @return void
	 */
	public function testSavedItemsAndFailuresAreCountedApart(): void {
		$tally = new SizeTally();
		$tally->addProcessed();
		$tally->addProcessed();
		$tally->addProcessed();
		$tally->addFailed();

		$this->assertSame(['processed' => 3, 'failed' => 1], $tally->toArray());
	}//end testSavedItemsAndFailuresAreCountedApart()

	/**
	 * Reading the counts does not reset them.
	 *
	 * @return void
	 */
	public function testReadingTheCountsKeepsThem(): void {
		$tally = new SizeTally();
		$tally->addFailed();
		$tally->toArray();
		$tally->addFailed();

		$this->assertSame(['processed' => 0, 'failed' => 2], $tally->toArray());
	}//end testReadingTheCountsKeepsThem()
}//end class
