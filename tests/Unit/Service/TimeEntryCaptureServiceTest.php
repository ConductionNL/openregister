<?php

/**
 * Captured time lands on the object's task, or on a task created and linked for it.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use OCA\OpenRegister\Db\TimeTrackerLink;
use OCA\OpenRegister\Db\TimeTrackerLinkMapperInterface;
use OCA\OpenRegister\Service\CapturedTime;
use OCA\OpenRegister\Service\CapturedTimeSpan;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Service\TimeEntryCaptureService;
use OCA\OpenRegister\Service\TimeManagerNewRow;
use OCA\OpenRegister\Service\TimeManagerOwnedRow;
use OCA\OpenRegister\Service\TimeManagerRows;
use OCA\OpenRegister\Service\TimeTrackerLinkServiceInterface;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\TimeEntryCaptureService::class)]
#[UsesClass(\OCA\OpenRegister\Service\CapturedTime::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkTarget::class)]
#[UsesClass(\OCA\OpenRegister\Service\TimeManagerRows::class)]
#[UsesClass(\OCA\OpenRegister\Db\TimeTrackerLink::class)]
#[UsesClass(\OCA\OpenRegister\Service\TimeManagerOwnedRow::class)]
class TimeEntryCaptureServiceTest extends TestCase {

	private TimeTrackerLinkMapperInterface&MockObject $links;

	private TimeTrackerLinkServiceInterface&MockObject $linkService;

	private TimeManagerRows&MockObject $rows;

	private IDBConnection&MockObject $db;

	private IUserSession&MockObject $userSession;

	/**
	 * The links the service inserted, in order.
	 *
	 * @var TimeTrackerLink[]
	 */
	private array $inserted = [];

	/**
	 * The TimeManager rows the service inserted: [table, values].
	 *
	 * @var array<int, array{0: string, 1: array<string, string>}>
	 */
	private array $written = [];

	protected function setUp(): void {
		parent::setUp();
		$this->links       = $this->createMock(TimeTrackerLinkMapperInterface::class);
		$this->linkService = $this->createMock(TimeTrackerLinkServiceInterface::class);
		$this->db          = $this->createMock(IDBConnection::class);
		$this->rows        = $this->getMockBuilder(TimeManagerRows::class)
			->setConstructorArgs([$this->db])
			->onlyMethods(['isLive', 'projectNamed', 'newCommit', 'insert'])
			->getMock();
		$this->userSession = $this->createMock(IUserSession::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$this->userSession->method('getUser')->willReturn($user);
		$this->linkService->method('isTimeManagerAvailable')->willReturn(true);

		$this->links->method('insert')->willReturnCallback(function (TimeTrackerLink $link): TimeTrackerLink {
			$this->inserted[] = $link;
			return $link;
		});
		$this->rows->method('newCommit')->willReturn('commit-1');
		$this->rows->method('insert')->willReturnCallback(function (TimeManagerNewRow $row, array $owner): string {
			$this->assertSame(['anna', 'commit-1'], $owner);
			$this->written[] = [$row->table, $row->values];
			return $row->table . '-uuid';
		});
	}

	private function service(): TimeEntryCaptureService {
		return new TimeEntryCaptureService($this->links, $this->linkService, $this->rows, $this->userSession);
	}

	private function target(): LinkTarget {
		return (new LinkTarget('obj-1', 3))->inSchema(4);
	}

	private function time(string $note = 'Intake call'): CapturedTime {
		return new CapturedTime(new CapturedTimeSpan(new DateTimeImmutable('2026-11-29 09:15:00', new DateTimeZone('UTC')), 45), $note, 'Zaak 12');
	}

	private function linked(string $type, string $id): TimeTrackerLink {
		$link = new TimeTrackerLink();
		$link->setEntryType($type);
		if ($type === 'client') {
			$link->setClientId($id);
		} elseif ($type === 'task') {
			$link->setTaskId($id);
		} else {
			$link->setTimeId($id);
		}

		return $link;
	}

	public function testTimeIsBookedOnTheObjectsLiveTaskAndLinked(): void {
		$this->links->method('findByObjectUuid')->with('obj-1')->willReturn([
			$this->linked('time', 'old-time'),
			$this->linked('task', 'task-deleted'),
			$this->linked('task', 'task-live'),
		]);
		$this->rows->method('isLive')->willReturnCallback(
			static fn (string $table, TimeManagerOwnedRow $row): bool => $table === TimeManagerRows::TASKS
				&& $row->uuid === 'task-live' && $row->uid === 'anna'
		);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('commit');
		$this->db->expects($this->never())->method('rollBack');

		$link = $this->service()->capture($this->target(), $this->time());

		$this->assertSame(
			[[TimeManagerRows::TIMES, ['start' => '2026-11-29 09:15:00', 'end' => '2026-11-29 10:00:00', 'task_uuid' => 'task-live', 'note' => 'Intake call']]],
			$this->written
		);
		$this->assertCount(1, $this->inserted);
		$this->assertSame($link, $this->inserted[0]);
		$this->assertSame('time', $link->getEntryType());
		$this->assertSame('timemanager_time-uuid', $link->getTimeId());
		$this->assertNull($link->getTaskId());
		$this->assertSame(45, $link->getDuration());
		$this->assertSame('Intake call', $link->getName());
		$this->assertSame('2026-11-29T09:15:00+00:00', $link->getStartedAt()->format(DATE_ATOM));
		$this->assertSame('obj-1', $link->getObjectUuid());
		$this->assertSame(3, $link->getRegisterId());
		$this->assertSame(4, $link->getSchemaId());
		$this->assertSame('anna', $link->getLinkedBy());
	}

	public function testWithoutATaskOneIsCreatedUnderTheClientsExistingProjectAndLinked(): void {
		$this->links->method('findByObjectUuid')->willReturn([$this->linked('client', 'client-1')]);
		$this->rows->method('isLive')->willReturnCallback(
			static fn (string $table, TimeManagerOwnedRow $row): bool => $table === TimeManagerRows::CLIENTS && $row->uuid === 'client-1'
		);
		$this->rows->expects($this->once())->method('projectNamed')->with(new TimeManagerOwnedRow('client-1', 'anna'), 'Pipelinq')->willReturn('project-1');

		$link = $this->service()->capture($this->target(), $this->time(''));

		$this->assertSame(
			[
				[TimeManagerRows::TASKS, ['name' => 'Zaak 12', 'project_uuid' => 'project-1', 'billable' => true]],
				[TimeManagerRows::TIMES, ['start' => '2026-11-29 09:15:00', 'end' => '2026-11-29 10:00:00', 'task_uuid' => 'timemanager_task-uuid', 'note' => '']],
			],
			$this->written
		);
		$this->assertCount(2, $this->inserted);
		$this->assertSame('task', $this->inserted[0]->getEntryType());
		$this->assertSame('timemanager_task-uuid', $this->inserted[0]->getTaskId());
		$this->assertSame('Zaak 12', $this->inserted[0]->getName());
		$this->assertSame('obj-1', $this->inserted[0]->getObjectUuid());
		$this->assertSame('Zaak 12', $link->getName());
	}

	public function testAMissingProjectIsCreatedUnderTheClient(): void {
		$this->links->method('findByObjectUuid')->willReturn([$this->linked('client', 'client-1')]);
		$this->rows->method('isLive')->willReturn(true);
		$this->rows->method('projectNamed')->willReturn(null);

		$this->service()->capture($this->target(), $this->time());

		$this->assertSame([TimeManagerRows::PROJECTS, ['name' => 'Pipelinq', 'client_uuid' => 'client-1', 'billable' => true]], $this->written[0]);
		$this->assertSame([TimeManagerRows::TASKS, ['name' => 'Zaak 12', 'project_uuid' => 'timemanager_project-uuid', 'billable' => true]], $this->written[1]);
	}

	public function testAnObjectWithNoUsableTaskOrClientIsRefusedAndNothingIsKept(): void {
		$this->links->method('findByObjectUuid')->willReturn([$this->linked('client', 'someone-elses')]);
		$this->rows->method('isLive')->willReturn(false);
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->never())->method('commit');
		$this->db->expects($this->once())->method('rollBack');

		try {
			$this->service()->capture($this->target(), $this->time());
			$this->fail('Expected a refusal');
		} catch (Exception $e) {
			$this->assertSame(409, $e->getCode());
		}

		$this->assertSame([], $this->written);
		$this->assertSame([], $this->inserted);
	}

	public function testAFailedWriteRollsTheCaptureBack(): void {
		$this->links->method('findByObjectUuid')->willReturn([$this->linked('task', 'task-live')]);
		$this->rows->method('isLive')->willReturn(true);
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');
		$this->links = $this->createMock(TimeTrackerLinkMapperInterface::class);
		$this->links->method('findByObjectUuid')->willReturn([$this->linked('task', 'task-live')]);
		$this->links->method('insert')->willThrowException(new RuntimeException('disk full'));

		$this->expectException(RuntimeException::class);
		$this->service()->capture($this->target(), $this->time());
	}

	public function testWithoutAUserNothingIsRead(): void {
		$this->userSession = $this->createMock(IUserSession::class);
		$this->userSession->method('getUser')->willReturn(null);
		$this->links->expects($this->never())->method('findByObjectUuid');
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectExceptionCode(401);
		$this->service()->capture($this->target(), $this->time());
	}

	public function testWithoutTimeManagerNothingIsWritten(): void {
		$this->linkService = $this->createMock(TimeTrackerLinkServiceInterface::class);
		$this->linkService->method('isTimeManagerAvailable')->willReturn(false);
		$this->db->expects($this->never())->method('beginTransaction');

		$this->expectExceptionCode(503);
		$this->service()->capture($this->target(), $this->time());
	}
}
