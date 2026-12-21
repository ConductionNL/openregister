<?php

/**
 * ObjectTreeService reads no children below a level without parents.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Relation;

use OCA\OpenRegister\Service\Relation\ObjectTreeService;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Relation\ObjectTreeService
 * @uses   \OCA\OpenRegister\Service\Relation\ObjectTreeNodes
 */
final class ObjectTreeServiceChildRowsTest extends TestCase {

	/**
	 * An empty level has no children, and nothing is read.
	 *
	 * @return void
	 */
	public function testNoParentsMeansNoChildren(): void {
		$service = (new \ReflectionClass(ObjectTreeService::class))->newInstanceWithoutConstructor();

		$rows = (new \ReflectionMethod(ObjectTreeService::class, 'childRows'))
			->invoke($service, ['parents' => [], 'walk' => ['table' => 'oc_openregister_table_1_2', 'column' => 'parent']], 50);

		$this->assertSame([], $rows);
	}//end testNoParentsMeansNoChildren()
}//end class
