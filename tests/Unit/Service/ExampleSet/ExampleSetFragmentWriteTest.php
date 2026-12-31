<?php

/**
 * Direct tests for ExampleSetFragmentWrite::withTasksOf().
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentWrite;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentWrite::class)]
final class ExampleSetFragmentWriteTest extends TestCase {

	/**
	 * The copy puts the record's tasks under `tasks`, keeps the other context keys and leaves the original alone.
	 *
	 * @return void
	 */
	public function testWithTasksOfAddsTheRecordsTasksToACopy(): void {
		$fragment = ['tasks' => [['key' => 'intake']]];
		$record   = ['uuid' => 'set-1'];
		$values   = $this->createMock(ExampleSetValues::class);
		$values->expects($this->once())
			->method('tasksOf')
			->with($fragment, $record)
			->willReturn(['intake' => ['uuid' => 't-1']]);
		$write = new ExampleSetFragmentWrite($fragment, ['objects' => ['a' => 1], 'tasks' => ['stale' => []]], $values);

		$copy = $write->withTasksOf($record);

		$this->assertNotSame($write, $copy);
		$this->assertSame($fragment, $copy->fragment);
		$this->assertSame($values, $copy->values);
		$this->assertSame(['objects' => ['a' => 1], 'tasks' => ['intake' => ['uuid' => 't-1']]], $copy->context);
		$this->assertSame(['objects' => ['a' => 1], 'tasks' => ['stale' => []]], $write->context);
	}
}
