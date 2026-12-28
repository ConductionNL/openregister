<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\ObjectSlugChangeSet;
use PHPUnit\Framework\TestCase;

/**
 * ObjectSlugChangeSet holds the slug changes of one schema; its with-methods return a new set.
 */
final class ObjectSlugChangeSetTest extends TestCase {

	private function set(): ObjectSlugChangeSet {
		return new ObjectSlugChangeSet(
			register: new Register(),
			schema: new Schema(),
			changes: [['uuid' => 'a', 'slug' => 'one']],
			summary: ['scanned' => 3, 'changed' => 1]
		);
	}//end set()

	public function testWithChangesReplacesTheChangesAndKeepsTheRest(): void {
		$set  = $this->set();
		$next = $set->withChanges(changes: []);

		$this->assertNotSame($set, $next);
		$this->assertSame([], $next->changes);
		$this->assertSame(['scanned' => 3, 'changed' => 1], $next->summary);
		$this->assertSame($set->register, $next->register);
		$this->assertSame($set->schema, $next->schema);
		$this->assertSame([['uuid' => 'a', 'slug' => 'one']], $set->changes);
	}//end testWithChangesReplacesTheChangesAndKeepsTheRest()

	public function testWithCountersMergesIntoTheSummaryLaterCountsWinning(): void {
		$set  = $this->set();
		$next = $set->withCounters(counters: ['changed' => 2, 'skipped' => 1]);

		$this->assertSame(['scanned' => 3, 'changed' => 2, 'skipped' => 1], $next->summary);
		$this->assertSame($set->changes, $next->changes);
		$this->assertSame(['scanned' => 3, 'changed' => 1], $set->summary);
	}//end testWithCountersMergesIntoTheSummaryLaterCountsWinning()
}//end class
