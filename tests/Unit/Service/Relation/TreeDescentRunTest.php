<?php

/**
 * The state of one walk down an object tree.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Relation
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

use Error;
use OCA\OpenRegister\Service\Relation\TreeDescentRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Relation\TreeDescentRun::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class TreeDescentRunTest extends TestCase {

	public function testAFreshRunHasSeenAndQueuedOnlyTheRoot(): void {
		$run = new TreeDescentRun(walk: ['table' => 'objects', 'column' => 'parent', 'cap' => 3], rootUuid: 'root-1');

		$this->assertSame(expected: ['root-1' => true], actual: $run->seen);
		$this->assertSame(expected: ['root-1'], actual: $run->frontier);
	}//end testAFreshRunHasSeenAndQueuedOnlyTheRoot()

	public function testAFreshRunStartsAtLevelZeroWithNoNodes(): void {
		$run = new TreeDescentRun(walk: [], rootUuid: 'root-1');

		$this->assertSame(expected: 0, actual: $run->level);
		$this->assertSame(expected: [], actual: $run->nodes);
	}//end testAFreshRunStartsAtLevelZeroWithNoNodes()

	public function testItKeepsTheWalkItWasGiven(): void {
		$walk = ['table' => 'objects', 'column' => 'parent', 'cap' => 3];
		$run  = new TreeDescentRun(walk: $walk, rootUuid: 'root-1');

		$this->assertSame(expected: $walk, actual: $run->walk);
	}//end testItKeepsTheWalkItWasGiven()

	public function testTheWalkCannotBeReplacedWhileTheStateAdvances(): void {
		$run = new TreeDescentRun(walk: ['table' => 'objects', 'column' => 'parent', 'cap' => 3], rootUuid: 'root-1');

		$run->level++;
		$run->seen['child-1'] = true;

		$this->assertSame(expected: 1, actual: $run->level);
		$this->expectException(exception: Error::class);

		$run->walk = [];
	}//end testTheWalkCannotBeReplacedWhileTheStateAdvances()
}//end class
