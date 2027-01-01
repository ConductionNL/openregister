<?php

/**
 * ConsistencyRepairService: an unknown repair kind is refused, and nothing to vectorise changes nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

use OCA\OpenRegister\Service\Operations\ConsistencyRepairService;
use OCA\OpenRegister\Exception\RepairRefusedException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Operations\ConsistencyRepairService::class)]
#[UsesClass(\OCA\OpenRegister\Exception\RepairRefusedException::class)]
final class ConsistencyRepairServiceRowsTest extends TestCase {

	/**
	 * Invoke a private method on a service built without collaborators.
	 *
	 * @param string $method The method
	 * @param array  $args   The arguments
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args): mixed {
		$service = (new \ReflectionClass(ConsistencyRepairService::class))->newInstanceWithoutConstructor();
		return (new \ReflectionMethod(ConsistencyRepairService::class, $method))->invokeArgs($service, $args);
	}//end call()

	/**
	 * A plan whose repair kind this instance does not know is refused before anything changes.
	 *
	 * @return void
	 */
	public function testAnUnknownRepairIsRefused(): void {
		try {
			$this->call('repairRows', [['kind' => 'teleport', 'slug' => 'orphans', 'objects' => []], 'admin']);
			$this->fail('An unknown repair was attempted.');
		} catch (RepairRefusedException $e) {
			$this->assertSame('The "orphans" check names a repair this instance cannot make.', $e->getMessage());
			$this->assertSame('unknown-repair', $e->getReason());
		}
	}//end testAnUnknownRepairIsRefused()

	/**
	 * No rows to mark for vectorisation changes nothing.
	 *
	 * @return void
	 */
	public function testNothingToVectoriseChangesNothing(): void {
		$this->assertSame(0, $this->call('markForVectorisation', [[]]));
	}//end testNothingToVectoriseChangesNothing()
}//end class
