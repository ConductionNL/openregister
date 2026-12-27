<?php

/**
 * BulkJobRunRecords stores another area's run as a bulk job.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\BulkJob;
use OCA\OpenRegister\Db\BulkJobMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCA\OpenRegister\Service\BulkJob\BulkJobRunRecords;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * The records behind the import's and the instance set's progress.
 */
final class BulkJobRunRecordsTest extends TestCase {

	public function testARecordIsOpenedUpdatedAndRead(): void {
		$stored = null;
		$mapper = $this->createMock(BulkJobMapperInterface::class);
		$mapper->method('createFromArray')->willReturnCallback(
			static function (array $data) use (&$stored): BulkJob {
				$stored = new BulkJob();
				$stored->hydrate($data);
				$stored->setId(5);
				return $stored;
			}
		);
		$mapper->method('find')->willReturnCallback(
			static function (int $id) use (&$stored): BulkJob {
				if ($id !== 5) {
					throw new DoesNotExistException('none');
				}

				return $stored;
			}
		);
		$mapper->method('save')->willReturnArgument(0);
		$mapper->method('readState')->willReturnCallback(static function () use (&$stored): ?string {
			return $stored?->getState();
		});
		$records = new BulkJobRunRecords($mapper);

		$opened = $records->open(
			['action' => 'import.preview', 'selectionType' => RunRecordsInterface::SELECTION_FILE_ROWS, 'state' => RunRecordsInterface::STATE_RUNNING, 'startedBy' => 'beheer']
		);
		$saved = $records->save(5, ['processed' => 40, 'report' => ['rows' => []], 'state' => RunRecordsInterface::STATE_COMPLETED]);

		$this->assertSame(5, $opened['id']);
		$this->assertSame(
			['id', 'uuid', 'action', 'parameters', 'selectionType', 'selection', 'registerId', 'schemaId', 'state', 'total', 'processed', 'applied', 'skipped', 'refused', 'failed', 'report', 'startedBy'],
			array_keys($opened)
		);
		$this->assertSame('import.preview', $opened['action']);
		$this->assertSame(40, $saved['processed']);
		$this->assertSame(['rows' => []], $records->find(5)['report']);
		$this->assertSame(RunRecordsInterface::STATE_COMPLETED, $records->readState(5));
		$this->assertNull($records->find(6));
	}

	public function testTheBulkJobKnowsTheSelectionsItNeverWalks(): void {
		$this->assertSame(RunRecordsInterface::SELECTION_FILE_ROWS, BulkJob::SELECTION_FILE_ROWS);
		$this->assertSame(RunRecordsInterface::SELECTION_INSTANCE_SET, BulkJob::SELECTION_INSTANCE_SET);
	}
}
