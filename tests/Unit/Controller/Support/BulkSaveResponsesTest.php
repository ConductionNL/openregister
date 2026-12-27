<?php

/**
 * BulkSaveResponses: the bulk save endpoint's refusals, summaries and batch parsing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the bulk save responses (plumbing).
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use OCA\OpenRegister\Controller\Support\BulkSaveResponses;
use OCA\OpenRegister\Service\Object\BatchOperationStatusInterface;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Tests for BulkSaveResponses.
 */
class BulkSaveResponsesTest extends TestCase {

	/**
	 * Up to the limit is allowed; one row more is a 413 saying how to fix it.
	 *
	 * @return void
	 */
	public function testAtomicBatchLimitRefusal(): void {
		$this->assertNull(BulkSaveResponses::atomicBatchLimitRefusal(BulkSaveResponses::ATOMIC_BATCH_LIMIT));
		$refusal = BulkSaveResponses::atomicBatchLimitRefusal(1001);
		$this->assertNotNull($refusal);
		$this->assertSame(Http::STATUS_REQUEST_ENTITY_TOO_LARGE, $refusal->getStatus());
		$this->assertSame(
			[
				'error' => 'An atomic batch may carry at most 1000 rows; this one has 1001. Split it, or send it without atomic.',
				'limit' => 1000,
				'requested_count' => 1001,
			],
			$refusal->getData()
		);
	}

	/**
	 * A rolled-back atomic batch is a 422 naming the first refused row.
	 *
	 * @return void
	 */
	public function testAtomicRollbackResponse(): void {
		$failures = [['index' => 4, 'error' => 'title is required'], ['index' => 9, 'error' => 'x']];
		$response = BulkSaveResponses::atomicRollbackResponse(['failures' => $failures], 12);
		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame(
			[
				'success' => false,
				'atomic' => true,
				'message' => 'Atomic batch rolled back: row 4 was refused (title is required). No row was written.',
				'saved_count' => 0,
				'failed_count' => 2,
				'requested_count' => 12,
				'failures' => $failures,
				'partial' => false,
			],
			$response->getData()
		);
	}

	/**
	 * Without failures the rollback still explains itself, and an explicit failed_count wins.
	 *
	 * @return void
	 */
	public function testAtomicRollbackWithoutDetails(): void {
		$data = BulkSaveResponses::atomicRollbackResponse(['failed_count' => 3], 5)->getData();
		$this->assertSame('Atomic batch rolled back: a row was refused (no reason recorded). No row was written.', $data['message']);
		$this->assertSame(3, $data['failed_count']);
		$this->assertSame([], $data['failures']);
	}

	/**
	 * A streamed run counts created + updated as saved, plus unchanged as accounted.
	 *
	 * @return void
	 */
	public function testStreamedSummary(): void {
		$status = $this->createMock(BatchOperationStatusInterface::class);
		$status->method('getCreatedCount')->willReturn(3);
		$status->method('getUpdatedCount')->willReturn(2);
		$status->method('getUnchangedCount')->willReturn(4);
		$status->method('toArray')->willReturn(['created' => 3]);
		$summary = BulkSaveResponses::streamedSummary($status, 10);
		$this->assertSame('Bulk save operation completed (streaming)', $summary->successMessage);
		$this->assertSame([10, 5, 9], [$summary->requestedCount, $summary->savedCount, $summary->accountedCount]);
		$this->assertSame(['saved_objects' => ['created' => 3]], $summary->extra);
	}

	/**
	 * A checked run reads its statistics the same way; missing statistics count zero.
	 *
	 * @return void
	 */
	public function testCheckedSummary(): void {
		$saved   = ['statistics' => ['saved' => 2, 'updated' => '1', 'unchanged' => 5]];
		$summary = BulkSaveResponses::checkedSummary($saved, 9);
		$this->assertSame('Bulk save operation completed successfully', $summary->successMessage);
		$this->assertSame([9, 3, 8], [$summary->requestedCount, $summary->savedCount, $summary->accountedCount]);
		$this->assertSame(['saved_objects' => $saved], $summary->extra);
		$empty = BulkSaveResponses::checkedSummary([], 1);
		$this->assertSame([0, 0], [$empty->savedCount, $empty->accountedCount]);
	}

	/**
	 * A unique-key clash is a 422 with a stable error code and the driver's detail.
	 *
	 * @return void
	 */
	public function testUuidConflict(): void {
		$exception = (new ReflectionClass(UniqueConstraintViolationException::class))->newInstanceWithoutConstructor();
		$message   = new \ReflectionProperty(\Exception::class, 'message');
		$message->setValue($exception, 'duplicate key');
		$response = BulkSaveResponses::uuidConflict($exception);
		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
		$this->assertSame('uuid_conflict', $response->getData()['error_code']);
		$this->assertSame('duplicate key', $response->getData()['detail']);
	}

	/**
	 * Flags read loosely as booleans; absent is off.
	 *
	 * @return void
	 */
	public function testFlagOn(): void {
		foreach ([true, 'true', '1', 'yes', 'on', 1] as $on) {
			$this->assertTrue(BulkSaveResponses::flagOn(['f' => $on], 'f'), json_encode($on));
		}
		foreach ([false, 'false', '0', 'no', '', 'maybe', 0] as $off) {
			$this->assertFalse(BulkSaveResponses::flagOn(['f' => $off], 'f'), json_encode($off));
		}
		$this->assertFalse(BulkSaveResponses::flagOn([], 'f'));
	}

	/**
	 * The batch carries objects, register and schema (0 meaning none); partial only without atomic.
	 *
	 * @return void
	 */
	public function testRequestedBatch(): void {
		$batch = BulkSaveResponses::requestedBatch(['objects' => [['a' => 1]], 'partial' => 'true'], ['register' => 2, 'schema' => 7]);
		$this->assertSame([['a' => 1]], $batch->objects);
		$this->assertSame(2, $batch->register);
		$this->assertSame(7, $batch->schema);
		$this->assertTrue($batch->partial);
		$this->assertNull(BulkSaveResponses::requestedBatch(['objects' => []], ['register' => 2, 'schema' => 0])->schema);
		$this->assertFalse(BulkSaveResponses::requestedBatch(['objects' => [], 'partial' => true, 'atomic' => true], ['register' => 2, 'schema' => 1])->partial);
		$this->assertFalse(BulkSaveResponses::requestedBatch(['objects' => []], ['register' => 2, 'schema' => 1])->partial);
	}
}
