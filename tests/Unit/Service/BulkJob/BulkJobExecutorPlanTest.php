<?php

/**
 * BulkJobExecutor: a reversal plan without a prior state, a job nobody started, and an unversioned object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

use OCA\OpenRegister\BulkAction\ReversibleBulkActionInterface;
use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\BulkJob\BulkJobExecutor;
use OCA\OpenRegister\Service\BulkJob\BulkJobPass;
use OCA\OpenRegister\Service\BulkJob\BulkJobVersions;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The executor is built without its collaborators: the units under test read
 * only the job, the action and the object.
 *
 * @covers \OCA\OpenRegister\Service\BulkJob\BulkJobExecutor
 * @covers \OCA\OpenRegister\Service\BulkJob\BulkJobVersions
 * @covers \OCA\OpenRegister\Service\BulkJob\BulkJobMemberAudit
 * @uses   \OCA\OpenRegister\Service\BulkJob\BulkJobPass
 * @uses   \OCA\OpenRegister\Db\BulkJob
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses \OCA\OpenRegister\AppInfo\ClassAliasMap
 */
class BulkJobExecutorPlanTest extends TestCase {

	/**
	 * Call a private unit.
	 *
	 * @param string            $method    The unit.
	 * @param array<int, mixed> $arguments Its arguments.
	 *
	 * @return mixed The result.
	 */
	private static function call(string $method, array $arguments): mixed {
		$executor = (new ReflectionClass(BulkJobExecutor::class))->newInstanceWithoutConstructor();

		return (new ReflectionMethod(BulkJobExecutor::class, $method))->invokeArgs($executor, $arguments);
	}//end call()

	/**
	 * A plan that names no prior state is no reversal plan.
	 *
	 * @return void
	 */
	public function testAPlanWithoutPriorStateIsNoPlan(): void {
		$object = new ObjectEntity();
		$job    = new BulkJob();
		$job->setParameters(['status' => 'closed']);
		$action = $this->createMock(ReversibleBulkActionInterface::class);
		$action->expects($this->once())->method('reversalPlanFor')->with($object, ['status' => 'closed'])->willReturn(['applied' => ['status' => 'closed']]);

		$this->assertNull(self::call('reversalPlanOf', [new BulkJobPass($job, $action, null, []), $object]));
	}//end testAPlanWithoutPriorStateIsNoPlan()

	/**
	 * A job nobody started has no actor.
	 *
	 * @return void
	 */
	public function testAJobNobodyStartedHasNoActor(): void {
		$this->assertNull(self::call('actorOf', [new BulkJob()]));
	}//end testAJobNobodyStartedHasNoActor()

	/**
	 * An object without a schema version has none; a versioned one gives its version.
	 *
	 * @return void
	 */
	public function testAnUnversionedObjectHasNoVersion(): void {
		$versions = new BulkJobVersions();
		$this->assertNull($versions->of(object: new ObjectEntity()));

		$versioned = new ObjectEntity();
		$versioned->setSchemaVersion('1.2.0');
		$this->assertSame('1.2.0', $versions->of(object: $versioned));
	}//end testAnUnversionedObjectHasNoVersion()
}//end class
