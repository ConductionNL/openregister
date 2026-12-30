<?php

/**
 * HarvestObjectWriter: writes a harvested item's object and records it IMPORTED.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Db\SyncRecordMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\Sync\HarvestedRecord;
use OCA\OpenRegister\Service\Sync\HarvestImportServices;
use OCA\OpenRegister\Service\Sync\HarvestObjectWriter;
use OCA\OpenRegister\Service\Sync\HarvestWriteTarget;
use OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator;
use OCA\OpenRegister\Service\Sync\SyncConflictResolver;
use OCA\OpenRegister\Service\Sync\SyncRecordStatus;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Sync\HarvestObjectWriter::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestedRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestImportServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Db\SyncRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\SyncConflictResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestWriteTarget::class)]
final class HarvestObjectWriterTest extends TestCase {

	/**
	 * The statuses records were moved to.
	 *
	 * @var array<int, string>
	 */
	private array $statuses = [];

	/**
	 * A writer whose object service saves an object with the given uuid.
	 *
	 * @param string|null $savedUuid The uuid of the saved object; null leaves it unset.
	 * @param array       $saves     Receives each save's payload and uuid option.
	 *
	 * @return HarvestObjectWriter
	 */
	private function writer(?string $savedUuid, array &$saves): HarvestObjectWriter {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, $options) use ($savedUuid, &$saves): ObjectEntity {
				$saves[] = [$object, $options->uuid];
				$saved = new ObjectEntity();
				if ($savedUuid !== null) {
					$saved->setUuid($savedUuid);
				}

				return $saved;
			}
		);
		$mapper = $this->createMock(SyncRecordMapperInterface::class);
		$mapper->method('transitionStatus')->willReturnCallback(
			function (SyncRecord $record, string $status): SyncRecord {
				$this->statuses[] = $status;
				return $record;
			}
		);

		return new HarvestObjectWriter($mapper, new HarvestImportServices(
			$this->createMock(MappingMapperInterface::class),
			$this->createMock(MappingService::class),
			$objects,
			new SyncConflictResolver(new DecisionTableEvaluator())
		));
	}//end writer()

	/**
	 * A new item creates its object and is recorded IMPORTED with the saved uuid, its hash and the write moment.
	 *
	 * @return void
	 */
	public function testANewItemIsCreatedAndImported(): void {
		$saves  = [];
		$record = new SyncRecord();
		$record->setConflictReason('old');
		$item = new HarvestedRecord($record, ['title' => 'A'], 'h1', null);

		$this->assertSame('created', $this->writer('new-1', $saves)->writeAndSettle($item, new HarvestWriteTarget(new Source(), null)));
		$this->assertSame([[['title' => 'A'], null]], $saves);
		$this->assertSame('new-1', $record->getObjectUuid());
		$this->assertSame('h1', $record->getContentHash());
		$this->assertNull($record->getConflictReason());
		$this->assertNotNull($record->getLastAppliedAt());
		$this->assertSame([SyncRecordStatus::IMPORTED], $this->statuses);
	}//end testANewItemIsCreatedAndImported()

	/**
	 * A tracked item updates its object; when the save reports no uuid, the existing one is kept.
	 *
	 * @return void
	 */
	public function testATrackedItemIsUpdatedAndKeepsItsUuid(): void {
		$saves  = [];
		$record = new SyncRecord();
		$item   = new HarvestedRecord($record, ['title' => 'B'], 'h2', null);

		$this->assertSame('updated', $this->writer(null, $saves)->writeAndSettle($item, new HarvestWriteTarget(new Source(), 'obj-1')));
		$this->assertSame('obj-1', $saves[0][1]);
		$this->assertSame('obj-1', $record->getObjectUuid());
	}//end testATrackedItemIsUpdatedAndKeepsItsUuid()
}//end class
