<?php

/**
 * Project: the plan node that keeps only the named columns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Plan
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper\Plan;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use Error;
use OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef;
use OCA\OpenRegister\Db\MagicMapper\Plan\Project;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(Project::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\Plan\ColumnRef::class)]
final class ProjectTest extends TestCase {

	public function testItKeepsTheNamedColumnsInOrder(): void {
		$columns = [new ColumnRef(alias: 'pand', column: 'heeftAdres'), new ColumnRef(alias: 'pand', column: '_uuid')];
		$project = new Project(input: new Project(input: $this->leaf(), columns: []), columns: $columns);

		$this->assertSame(expected: $columns, actual: $project->columns);
	}//end testItKeepsTheNamedColumnsInOrder()

	public function testItsOnlyChildIsTheInputPlan(): void {
		$input   = new Project(input: $this->leaf(), columns: []);
		$project = new Project(input: $input, columns: []);

		$this->assertCount(expectedCount: 1, haystack: $project->children());
		$this->assertSame(expected: $input, actual: $project->children()[0]);
	}//end testItsOnlyChildIsTheInputPlan()

	public function testTheColumnsCannotBeChangedAfterwards(): void {
		$project = new Project(input: $this->leaf(), columns: []);

		$this->expectException(exception: Error::class);
		$project->columns = [new ColumnRef(alias: 'a', column: 'b')];
	}//end testTheColumnsCannotBeChangedAfterwards()

	private function leaf(): \OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode {
		return new class implements \OCA\OpenRegister\Db\MagicMapper\Plan\PlanNode {
			public function children(): array {
				return [];
			}
		};
	}//end leaf()
}//end class
