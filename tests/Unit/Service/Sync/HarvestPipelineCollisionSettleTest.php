<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Db\SyncRecordMapper;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Sync\HarvestClaimLookup;
use OCA\OpenRegister\Service\Sync\HarvestedRecord;
use OCA\OpenRegister\Service\Sync\HarvestImportServices;
use OCA\OpenRegister\Service\Sync\HarvestPipelineService;
use OCA\OpenRegister\Service\Sync\SyncConflictResolver;
use OCA\OpenRegister\Service\Sync\SyncRecordStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use OCA\OpenRegister\Db\SyncRecordTombstonesInterface;

/**
 * Characterises how a collision decision settles a record without writing it,
 * how a claiming search hit names its object, and the processed count behind
 * the derived status.
 */
class HarvestPipelineCollisionSettleTest extends TestCase {

	/**
	 * The statuses transitionStatus was asked for.
	 *
	 * @var array<int, string>
	 */
	private array $transitions = [];

	private ObjectService $objectService;

	private function pipeline(): HarvestPipelineService {
		$records = $this->createMock(SyncRecordMapper::class);
		$records->method('transitionStatus')->willReturnCallback(
			function (SyncRecord $record, string $newStatus): SyncRecord {
				$this->transitions[] = $newStatus;
				$record->setStatus($newStatus);
				return $record;
			}
		);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->objectService->expects($this->never())->method('saveObject');

		return new HarvestPipelineService(
			$records,
			$this->createMock(SyncRecordTombstonesInterface::class),
			new HarvestImportServices(
				mappingMapper: $this->createMock(MappingMapper::class),
				mappingService: $this->createMock(MappingService::class),
				objectService: $this->objectService,
				conflictResolver: new SyncConflictResolver()
			),
			$this->createMock(LoggerInterface::class)
		);
	}//end pipeline()

	/**
	 * @return array<string, array{0: string, 1: string, 2: string, 3: string|null, 4: bool}>
	 */
	public static function decisions(): array {
		return [
			'keep local' => [SyncConflictResolver::KEEP_LOCAL, 'shadowed', SyncRecordStatus::SHADOWED, 'local-uuid', true],
			'reject' => [SyncConflictResolver::REJECT_SOURCE, 'rejected', SyncRecordStatus::REJECTED, null, false],
			'defer' => [SyncConflictResolver::DEFER, 'conflicts', SyncRecordStatus::CONFLICT, 'local-uuid', true],
			'unknown' => ['something-else', 'conflicts', SyncRecordStatus::CONFLICT, 'local-uuid', true],
		];
	}//end decisions()

	#[DataProvider('decisions')]
	public function testAnUnwrittenDecisionSettlesTheRecord(string $decision, string $counter, string $status, ?string $uuid, bool $keepsRaw): void {
		$pipeline = $this->pipeline();
		$record   = new SyncRecord();
		$record->setRawData(['a' => 1]);
		$tracked = new SyncRecord();
		$tracked->setLastAppliedAt(new \DateTime('2026-01-01T00:00:00Z'));
		$item = new HarvestedRecord(record: $record, mapped: ['a' => 1], hash: 'h1', tracked: $tracked);

		$settle = new ReflectionMethod(HarvestPipelineService::class, 'settleCollision');
		$result = $settle->invoke($pipeline, new Source(), $item, $decision, 'local-uuid');

		self::assertSame($counter, $result);
		self::assertSame([$status], $this->transitions);
		self::assertSame($uuid, $record->getObjectUuid());
		self::assertSame('h1', $record->getContentHash());
		self::assertSame($keepsRaw ? ['a' => 1] : null, $record->getRawData());
		self::assertEquals($tracked->getLastAppliedAt(), $record->getLastAppliedAt());
	}//end testAnUnwrittenDecisionSettlesTheRecord()

	public function testAClaimingEntityHitIsNamedByItsUuid(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$entity   = new ObjectEntity();
		$entity->setUuid('entity-uuid');
		$this->objectService->method('searchObjects')->willReturn([$entity]);
		$source = new Source();
		$source->setIdentityProperty('kvk');
		$source->setTargetRegister('12');
		$source->setTargetSchema('people');

		$claim = new HarvestClaimLookup($this->objectService);

		self::assertSame('entity-uuid', $claim->claimingObject($source, 'K-1'));
	}//end testAClaimingEntityHitIsNamedByItsUuid()

	public function testAClaimingHitOfAnotherShapeNamesNothing(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->objectService->method('searchObjects')->willReturn(['not-an-object']);
		$source = new Source();
		$source->setIdentityProperty('kvk');

		$claim = new HarvestClaimLookup($this->objectService);

		self::assertNull($claim->claimingObject($source, 'K-1'));
	}//end testAClaimingHitOfAnotherShapeNamesNothing()

	public function testEverySettledCounterCountsAsProcessed(): void {
		$pipeline = $this->pipeline();
		foreach (['created', 'updated', 'unchanged', 'conflicts', 'shadowed', 'rejected'] as $key) {
			self::assertSame('partial', $pipeline->deriveStatus([$key => '1', 'errors' => 1]), $key);
		}

		self::assertSame('failed', $pipeline->deriveStatus(['errors' => 1, 'gathered' => 9]));
		self::assertSame('success', $pipeline->deriveStatus([]));
	}//end testEverySettledCounterCountsAsProcessed()
}//end class
