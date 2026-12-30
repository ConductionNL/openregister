<?php

/**
 * BulkSaveOutcomes summarises a bulk result and a streamed batch into the same shape.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Dto
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Dto;

use OCA\OpenRegister\Dto\BulkRowCount;
use OCA\OpenRegister\Dto\BulkSaveOutcome;
use OCA\OpenRegister\Dto\BulkSaveOutcomes;
use OCA\OpenRegister\Dto\StreamedRowCount;
use OCA\OpenRegister\Service\Object\BatchOperationStatusInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The two entry points, checked on their results rather than against each other.
 */
#[CoversClass(BulkSaveOutcomes::class)]
#[UsesClass(BulkSaveOutcome::class)]
#[UsesClass(BulkRowCount::class)]
#[UsesClass(StreamedRowCount::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class BulkSaveOutcomesTest extends TestCase {
	/**
	 * Every requested row written: complete, no failures.
	 *
	 * @return void
	 */
	public function testABulkResultThatWroteEveryRowIsComplete(): void {
		$outcome = BulkSaveOutcomes::fromBulkResult(
			bulkResult: ['saved' => [['id' => 'a'], ['id' => 'b']], 'invalid' => []],
			rows: new BulkRowCount(requested: 2, accounted: 2),
		);

		self::assertTrue(condition: $outcome->isComplete());
		self::assertSame(expected: 0, actual: $outcome->failedCount());
		self::assertSame(expected: [], actual: $outcome->failures());
	}//end testABulkResultThatWroteEveryRowIsComplete()

	/**
	 * A rejected row becomes one failure carrying its index, uuid, reason and type.
	 *
	 * @return void
	 */
	public function testARejectedRowBecomesOneFailure(): void {
		$outcome = BulkSaveOutcomes::fromBulkResult(
			bulkResult: [
				'saved'   => [['id' => 'a']],
				'invalid' => [
					[
						'index'  => 1,
						'object' => ['id' => 'row-uuid-1'],
						'error'  => 'title is required',
						'type'   => 'ValidationException',
					],
				],
			],
			rows: new BulkRowCount(requested: 2, accounted: 2),
		);

		self::assertFalse(condition: $outcome->isComplete());
		self::assertSame(expected: 1, actual: $outcome->failedCount());
		self::assertCount(expectedCount: 1, haystack: $outcome->failures());
		$failure = $outcome->failures()[0];
		self::assertSame(expected: 1, actual: $failure['index']);
		self::assertSame(expected: 'row-uuid-1', actual: $failure['uuid']);
		self::assertSame(expected: 'title is required', actual: $failure['error']);
		self::assertSame(expected: 'ValidationException', actual: $failure['type']);
	}//end testARejectedRowBecomesOneFailure()

	/**
	 * Rows neither written nor rejected are reported as one unaccounted failure.
	 *
	 * @return void
	 */
	public function testRowsTheBulkResultDoesNotAccountForAreAFailure(): void {
		$outcome = BulkSaveOutcomes::fromBulkResult(
			bulkResult: ['saved' => [['id' => 'a']], 'invalid' => []],
			rows: new BulkRowCount(requested: 3, accounted: 1),
		);

		self::assertSame(expected: 2, actual: $outcome->failedCount());
		self::assertCount(expectedCount: 1, haystack: $outcome->failures());
		self::assertSame(expected: 'UnaccountedObject', actual: $outcome->failures()[0]['type']);
		self::assertStringStartsWith(prefix: '2 object(s) were not written', string: $outcome->failures()[0]['error']);
	}//end testRowsTheBulkResultDoesNotAccountForAreAFailure()

	/**
	 * A streamed batch's failed row keeps its uuid, message and exception class.
	 *
	 * @return void
	 */
	public function testAStreamedFailureKeepsItsRow(): void {
		$status = $this->createStub(originalClassName: BatchOperationStatusInterface::class);
		$status->method('getFailed')->willReturn(
			[['uuid' => 'u-2', 'message' => 'conflict', 'exceptionClass' => 'LockedException', 'index' => 4]]
		);
		$status->method('getFailedCount')->willReturn(1);

		$outcome = BulkSaveOutcomes::fromBatchStatus(status: $status, rows: new StreamedRowCount(requested: 2, accounted: 1));

		self::assertSame(expected: 1, actual: $outcome->failedCount());
		self::assertSame(
			expected: [['index' => 4, 'uuid' => 'u-2', 'error' => 'conflict', 'type' => 'LockedException']],
			actual: $outcome->failures(),
		);
	}//end testAStreamedFailureKeepsItsRow()

	/**
	 * A streamed batch that lost rows without a reason counts them as failed.
	 *
	 * @return void
	 */
	public function testAStreamedBatchCountsRowsItLost(): void {
		$status = $this->createStub(originalClassName: BatchOperationStatusInterface::class);
		$status->method('getFailed')->willReturn([]);
		$status->method('getFailedCount')->willReturn(0);

		$outcome = BulkSaveOutcomes::fromBatchStatus(status: $status, rows: new StreamedRowCount(requested: 5, accounted: 3));

		self::assertFalse(condition: $outcome->isComplete());
		self::assertSame(expected: 2, actual: $outcome->failedCount());
		self::assertSame(expected: 'UnaccountedObject', actual: $outcome->failures()[0]['type']);
	}//end testAStreamedBatchCountsRowsItLost()
}//end class
