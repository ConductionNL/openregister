<?php

/**
 * BaseImportRollback removes what a whole-base import created, within seven days.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCA\OpenRegister\Service\Import\BaseImportRollback;
use OCA\OpenRegister\Service\Import\BaseImportRollbackStamp;
use OCA\OpenRegister\Service\Import\BaseImportRun;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Rolling a base import back (REQ-WBB-001, task 4.2).
 */
final class BaseImportRollbackTest extends TestCase {

	/** @var InMemoryRunRecords */
	private InMemoryRunRecords $records;

	/** @var list<list<string>> */
	private array $deleted = [];

	protected function setUp(): void {
		$this->records = new InMemoryRunRecords();
	}

	private function rollback(): BaseImportRollback {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('deleteObjects')->willReturnCallback(
			function (array $uuids): array {
				$this->deleted[] = $uuids;
				return ['deleted_uuids' => array_slice($uuids, 1), 'skipped_uuids' => [$uuids[0]], 'skipped_reasons' => [], 'cascade_count' => 0];
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);

		return new BaseImportRollback($this->records, $container);
	}

	private function job(array $overrides=[]): int {
		$job = $this->records->open(
			$overrides + [
				'action'    => BaseImportRun::ACTION,
				'state'     => RunRecordsInterface::STATE_COMPLETED,
				'startedBy' => 'beheer',
				'report'    => [
					'finishedAt' => '2026-12-01T10:00:00+00:00',
					'tables'     => [
						['table' => 'Wijken', 'pass' => 'rows', 'createdUuids' => ['w-1', 'w-2']],
						['table' => 'Meldingen', 'pass' => 'rows', 'createdUuids' => ['m-1']],
						['table' => 'Meldingen', 'pass' => 'links'],
					],
				],
			]
		);

		return (int) $job['id'];
	}

	public function testTheCreatedObjectsAreDeletedAndTheRollbackIsRecorded(): void {
		$id = $this->job();

		$done = $this->rollback()->rollBackAs($id, new BaseImportRollbackStamp('beheer', new DateTimeImmutable('2026-12-05T10:00:00+00:00')));

		$this->assertSame([['w-1', 'w-2', 'm-1']], $this->deleted);
		$this->assertSame(['at' => '2026-12-05T10:00:00+00:00', 'by' => 'beheer', 'deleted' => 2, 'skipped' => 1], $done['report']['rolledBack']);
		$this->assertSame('Wijken', $done['report']['tables'][0]['table']);
	}

	public function testItCanBeRolledBackOnlyOnce(): void {
		$id = $this->job();
		$rollback = $this->rollback();
		$rollback->rollBackAs($id, new BaseImportRollbackStamp('beheer', new DateTimeImmutable('2026-12-05T10:00:00+00:00')));

		$this->expectException(InvalidArgumentException::class);
		$rollback->rollBackAs($id, new BaseImportRollbackStamp('beheer', new DateTimeImmutable('2026-12-05T11:00:00+00:00')));
	}

	public function testAfterSevenDaysItIsRefusedAndNothingIsDeleted(): void {
		$id = $this->job();

		try {
			$this->rollback()->rollBackAs($id, new BaseImportRollbackStamp('beheer', new DateTimeImmutable('2026-12-08T10:00:01+00:00')));
			$this->fail('A rollback after seven days was accepted.');
		} catch (InvalidArgumentException $exception) {
			$this->assertStringContainsString('more than 7 days ago', $exception->getMessage());
		}

		$this->assertSame([], $this->deleted);
	}

	public function testOnlyACompletedBaseImportCanBeRolledBack(): void {
		$rollback = $this->rollback();
		$finished = ['finishedAt' => '2026-12-01T10:00:00+00:00'];
		$base     = BaseImportRun::ACTION;
		$done     = RunRecordsInterface::STATE_COMPLETED;
		$this->assertNull($rollback->until(['action' => $base, 'state' => RunRecordsInterface::STATE_FAILED, 'report' => $finished]));
		$this->assertNull($rollback->until(['action' => 'delete', 'state' => $done, 'report' => $finished]));
		$this->assertNull($rollback->until(['action' => $base, 'state' => $done, 'report' => []]));
		$this->assertNull($rollback->until(['action' => $base, 'state' => $done, 'report' => ['finishedAt' => 'not a moment']]), 'an unreadable end is no window');
		$until = $rollback->until(['action' => $base, 'state' => $done, 'report' => $finished]);
		$this->assertSame('2026-12-08T10:00:00+00:00', $until->format(DATE_ATOM));

		$this->expectException(InvalidArgumentException::class);
		$rollback->rollBack(404, 'beheer');
	}

	public function testAnImportThatCreatedNothingDeletesNothingAndRecordsZero(): void {
		$id = $this->job(['report' => ['finishedAt' => '2026-12-01T10:00:00+00:00', 'tables' => [['table' => 'Wijken', 'pass' => 'rows']]]]);

		$done = $this->rollback()->rollBackAs($id, new BaseImportRollbackStamp('beheer', new DateTimeImmutable('2026-12-02T10:00:00+00:00')));

		$this->assertSame([], $this->deleted);
		$this->assertSame(['at' => '2026-12-02T10:00:00+00:00', 'by' => 'beheer', 'deleted' => 0, 'skipped' => 0], $done['report']['rolledBack']);
	}

	public function testAUuidCreatedInTwoTablesIsDeletedOnce(): void {
		$tables = [['table' => 'A', 'createdUuids' => ['x-1', 'x-2']], ['table' => 'B', 'createdUuids' => ['x-2', 'x-3']]];
		$id     = $this->job(['report' => ['finishedAt' => '2026-12-01T10:00:00+00:00', 'tables' => $tables]]);

		$this->rollback()->rollBackAs($id, new BaseImportRollbackStamp('beheer', new DateTimeImmutable('2026-12-08T10:00:00+00:00')));

		$this->assertSame([['x-1', 'x-2', 'x-3']], $this->deleted, 'the last moment of the window still rolls back');
	}

	public function testRollingBackNowUsesTheCurrentMoment(): void {
		$finished = (new DateTimeImmutable())->modify('-1 hour')->format(DATE_ATOM);
		$id       = $this->job(['report' => ['finishedAt' => $finished, 'tables' => [['table' => 'Wijken', 'createdUuids' => ['w-1', 'w-2']]]]]);
		$before   = new DateTimeImmutable('-1 second');

		$done = $this->rollback()->rollBack($id, 'beheer');

		$this->assertSame([['w-1', 'w-2']], $this->deleted);
		$this->assertSame('beheer', $done['report']['rolledBack']['by']);
		$this->assertGreaterThanOrEqual($before, new DateTimeImmutable($done['report']['rolledBack']['at']));
	}

	public function testARolledBackJobHasNoWindow(): void {
		$report = ['finishedAt' => '2026-12-01T10:00:00+00:00', 'rolledBack' => ['by' => 'beheer']];

		$this->assertNull($this->rollback()->until(['action' => BaseImportRun::ACTION, 'state' => RunRecordsInterface::STATE_COMPLETED, 'report' => $report]));
	}
}
