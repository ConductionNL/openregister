<?php

/**
 * Unit tests for the ExampleSetRunSlot value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetRunSlot;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The run, node and task an example-set user task occupies. Every constructor argument is carried unchanged.
 */
#[CoversClass(ExampleSetRunSlot::class)]
final class ExampleSetRunSlotValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$runUuid = 'run-1';
		$nodeId = 'node-2';
		$taskUuid = 'task-3';

		$value = new ExampleSetRunSlot(runUuid: $runUuid, nodeId: $nodeId, taskUuid: $taskUuid);

		$this->assertSame($runUuid, $value->runUuid);
		$this->assertSame($nodeId, $value->nodeId);
		$this->assertSame($taskUuid, $value->taskUuid);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
