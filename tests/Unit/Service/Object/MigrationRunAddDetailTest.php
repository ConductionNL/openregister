<?php

/**
 * Direct test for MigrationRun::addDetail(): details are appended in the order added, next to the ones
 * notFound() writes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Object\MigrationRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Object\MigrationRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\MigrationSide::class)]
final class MigrationRunAddDetailTest extends TestCase {

	/**
	 * Details are kept in the order added, without touching the counters.
	 *
	 * @return void
	 */
	public function testDetailsAreAppendedInOrder(): void {
		$run = new MigrationRun(['r1', 's1'], ['r2', 's2']);
		$run->addDetail(['objectId' => 'a', 'success' => true]);
		$run->notFound('b');
		$run->addDetail(['objectId' => 'c', 'success' => true]);

		$report = $run->report();
		$this->assertSame(['a', 'b', 'c'], array_column($report['details'], 'objectId'));
		$this->assertSame(['objectId' => 'c', 'success' => true], $report['details'][2]);
		$this->assertSame(0, $report['statistics']['objectsMigrated']);
		$this->assertSame(1, $report['statistics']['objectsFailed']);
	}
}//end class
