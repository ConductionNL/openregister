<?php

/**
 * Unit tests for ObjectExtractionQueue.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Listener\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener\Support;

use OCA\OpenRegister\BackgroundJob\ProcessesJobHandlesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectExtractionDeferralInterface;
use OCA\OpenRegister\Listener\ObjectExtractionRun;
use OCA\OpenRegister\Listener\Support\ObjectExtractionQueue;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\TestCase;

/**
 * The queue defers into the chunk buffer, or under the kill switch adds one job.
 *
 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-object-text-extraction-in-background-mode-is-deferred-in-chunks
 */
final class ObjectExtractionQueueTest extends TestCase {
	/**
	 * A run for object 42.
	 *
	 * @return ObjectExtractionRun
	 */
	private function run42(): ObjectExtractionRun {
		$reflection = new \ReflectionClass(ObjectExtractionRun::class);
		$run        = $reflection->newInstanceWithoutConstructor();
		$reflection->getProperty('objectId')->setValue($run, 42);
		$reflection->getProperty('objectUuid')->setValue($run, 'uuid-42');

		return $run;
	}

	public function testWithDeferralOnTheObjectGoesIntoTheBufferAndNoJobIsAdded(): void {
		$jobList  = $this->createMock(IJobList::class);
		$deferral = $this->createMock(ObjectExtractionDeferralInterface::class);
		$deferral->method('isDeferralEnabled')->willReturn(true);
		$deferral->expects($this->once())->method('deferObjectExtraction')->with(42, 'uuid-42');
		$jobList->expects($this->never())->method('add');

		(new ObjectExtractionQueue($jobList, $deferral))->enqueue(run: $this->run42());
	}

	public function testUnderTheKillSwitchOneExtractionJobIsAdded(): void {
		$jobList  = $this->createMock(IJobList::class);
		$deferral = $this->createMock(ObjectExtractionDeferralInterface::class);
		$deferral->method('isDeferralEnabled')->willReturn(false);
		$deferral->expects($this->never())->method('deferObjectExtraction');
		$jobList->expects($this->once())->method('add')
			->with(ProcessesJobHandlesInterface::OBJECT_TEXT_EXTRACTION, ['object_id' => 42]);

		(new ObjectExtractionQueue($jobList, $deferral))->enqueue(run: $this->run42());
	}
}
