<?php

/**
 * MergeReverser restores a merge within its window and refuses one outside it.
 *
 * The window check answers from the operation row alone; a reversal restores
 * each snapshotted object with the engine's own fields stamped, marks the
 * operation reversed and dispatches the reversal event; an expired operation is
 * refused before anything is written.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectsMergedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Merge\MergeObjectStore;
use OCA\OpenRegister\Service\Merge\MergeReverser;
use OCA\OpenRegister\Service\Merge\MergeService;
use OCA\OpenRegister\Service\Merge\MergeSnapshotRestorer;
use OCA\OpenRegister\Service\ObjectService;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class MergeReverserTest extends TestCase {
	private ObjectService&MockObject $objectService;

	private IEventDispatcher&MockObject $dispatcher;

	private array $saved = [];

	private array $engineFieldsAskedFor = [];

	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->dispatcher    = $this->createMock(IEventDispatcher::class);
	}//end setUp()

	private function reverser(): MergeReverser {
		$store  = new MergeObjectStore($this->objectService);
		$logger = $this->createMock(LoggerInterface::class);

		return new MergeReverser(
			$store,
			new MergeSnapshotRestorer(
				$store,
				$logger,
				function (ObjectEntity $object): array {
					$this->engineFieldsAskedFor[] = $object->getUuid();
					return ['mergeStatus'];
				}
			),
			$this->dispatcher,
			$logger
		);
	}//end reverser()

	private function entity(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister('organisations');
		$entity->setSchema('organisation');
		$entity->setObject($data);

		return $entity;
	}//end entity()

	private function wire(array $byId): void {
		$this->objectService->method('find')->willReturnCallback(
			static fn ($id) => ($byId[(string)$id] ?? null)
		);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options) {
				$this->saved[] = [(string)$options->uuid, $object->getObject()];
				return $object;
			}
		);
	}//end wire()

	public function testTheWindowAnswersFromTheOperationRow(): void {
		$reverser = $this->reverser();
		$row      = ['reversible' => true, 'mergedAt' => '2026-01-01T00:00:00+00:00', 'reversalWindowDays' => 7];

		$this->assertTrue($reverser->isReversible($row, '2026-01-08T00:00:00+00:00'));
		$this->assertFalse($reverser->isReversible($row, '2026-01-09T00:00:00+00:00'));
		$this->assertFalse($reverser->isReversible(['reversible' => false] + $row, '2026-01-02T00:00:00+00:00'));
		$this->assertFalse($reverser->isReversible(['reversedAt' => '2026-01-02T00:00:00+00:00'] + $row, '2026-01-03T00:00:00+00:00'));
		$this->assertFalse($reverser->isReversible(['mergedAt' => ''] + $row, '2026-01-02T00:00:00+00:00'));
	}//end testTheWindowAnswersFromTheOperationRow()

	public function testTheWindowFallsBackToTheDefaultDays(): void {
		$this->assertSame(7, MergeReverser::reversalWindowDaysOf(['reversalWindowDays' => '7']));
		$this->assertSame(MergeService::DEFAULT_REVERSAL_WINDOW_DAYS, MergeReverser::reversalWindowDaysOf([]));
		$this->assertSame('2026-01-08', $this->reverser()->reversalDeadline('2026-01-01', ['reversalWindowDays' => 7]));
		$this->assertSame('', $this->reverser()->reversalDeadline('not a date'));
	}//end testTheWindowFallsBackToTheDefaultDays()

	public function testAReversalRestoresTheSnapshotMarksTheOperationAndDispatches(): void {
		$operation = $this->entity(
			'op-uuid',
			[
				'mergedIntoUuid' => 'into-uuid',
				'mergedFromUuids' => ['from-uuid'],
				'reversible' => true,
				'mergedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
				'preMergeSnapshot' => ['objects' => ['from-uuid' => ['name' => 'Before', 'mergeStatus' => 'active']]],
			]
		);
		$this->wire(['op-uuid' => $operation, 'from-uuid' => $this->entity('from-uuid', ['name' => 'After', 'mergeStatus' => 'merged'])]);

		$dispatched = [];
		$this->dispatcher->method('dispatchTyped')->willReturnCallback(
			static function (ObjectsMergedEvent $event) use (&$dispatched): void {
				$dispatched[] = $event;
			}
		);

		$result = $this->reverser()->reverseMerge('op-uuid', 'alice');

		$this->assertSame('from-uuid', $this->saved[0][0]);
		$this->assertSame('Before', $this->saved[0][1]['name']);
		$this->assertSame('active', $this->saved[0][1]['mergeStatus']);
		$this->assertSame(['from-uuid'], $this->engineFieldsAskedFor);
		$this->assertSame('op-uuid', $this->saved[1][0]);
		$this->assertSame('alice', $result['reversedBy']);
		$this->assertFalse($result['reversible']);
		$this->assertSame('op-uuid', $result['id']);
		$this->assertSame([], $result['keptReferenceEdits']);
		$this->assertCount(1, $dispatched);
		$this->assertTrue($dispatched[0]->isReversal());
		$this->assertSame('into-uuid', $dispatched[0]->getSurvivorUuid());
	}//end testAReversalRestoresTheSnapshotMarksTheOperationAndDispatches()

	public function testAnExpiredOperationIsRefusedBeforeAnythingIsWritten(): void {
		$operation = $this->entity(
			'op-uuid',
			[
				'reversible' => true,
				'mergedAt' => '2020-01-01T00:00:00+00:00',
				'preMergeSnapshot' => ['objects' => ['from-uuid' => ['name' => 'Before']]],
			]
		);
		$this->wire(['op-uuid' => $operation]);
		$this->dispatcher->expects($this->never())->method('dispatchTyped');

		try {
			$this->reverser()->reverseMerge('op-uuid', 'alice');
			$this->fail('An expired reversal must be refused.');
		} catch (RuntimeException $e) {
			$this->assertSame('Reversal window has expired.', $e->getMessage());
		}

		$this->assertSame([], $this->saved);
	}//end testAnExpiredOperationIsRefusedBeforeAnythingIsWritten()

	public function testAMissingOperationIsNotFound(): void {
		$this->wire([]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Merge operation not found.');
		$this->reverser()->reverseMerge('nope', 'alice');
	}//end testAMissingOperationIsNotFound()
}//end class
