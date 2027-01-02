<?php

/**
 * Tests for SyncMappedItem: a harvested record's mapped payload, or why it cannot be mapped.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\Mapping;
use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Kernel\Contracts\DecisionTableEvaluatorInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\Sync\ConflictCase;
use OCA\OpenRegister\Service\Sync\HarvestImportServices;
use OCA\OpenRegister\Service\Sync\HarvestPipelineService;
use OCA\OpenRegister\Service\Sync\ResolutionRefused;
use OCA\OpenRegister\Service\Sync\SourceMapping;
use OCA\OpenRegister\Service\Sync\SyncConflictResolver;
use OCA\OpenRegister\Service\Sync\SyncMappedItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Service\Sync\ConflictCase::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestImportServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\ResolutionRefused::class)]
#[CoversClass(\OCA\OpenRegister\Service\Sync\SyncMappedItem::class)]
#[UsesClass(\OCA\OpenRegister\Db\Mapping::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Db\SyncRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\SourceMapping::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\SyncConflictResolver::class)]
final class SyncMappedItemTest extends TestCase {

	/**
	 * The mapping store.
	 *
	 * @var MappingMapperInterface&MockObject
	 */
	private MappingMapperInterface&MockObject $mappings;

	/**
	 * The pipeline that builds the writable payload.
	 *
	 * @var HarvestPipelineService&MockObject
	 */
	private HarvestPipelineService&MockObject $pipeline;

	/**
	 * The unit under test.
	 *
	 * @var SyncMappedItem
	 */
	private SyncMappedItem $item;

	/**
	 * Build the unit over a mocked mapping store and pipeline.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->mappings = $this->createMock(MappingMapperInterface::class);
		$this->pipeline = $this->createMock(HarvestPipelineService::class);
		$this->item     = new SyncMappedItem(
			import: new HarvestImportServices(
				mappingMapper: $this->mappings,
				mappingService: $this->createMock(MappingService::class),
				objectService: $this->createMock(ObjectOperationsInterface::class),
				conflictResolver: new SyncConflictResolver(evaluator: $this->createMock(DecisionTableEvaluatorInterface::class))
			),
			pipeline: $this->pipeline
		);
	}//end setUp()

	/**
	 * A harvested record with raw data and an external id.
	 *
	 * @param array|null $raw The raw data.
	 *
	 * @return SyncRecord
	 */
	private static function record(?array $raw=['title' => 'A']): SyncRecord {
		$record = new SyncRecord();
		$record->setRawData($raw);
		$record->setExternalId('ext-1');
		return $record;
	}//end record()

	/**
	 * A source with a mapping maps the raw data through that mapping.
	 *
	 * @return void
	 */
	public function testASourceWithAMappingMapsThroughIt(): void {
		$source = new Source();
		$source->setMappingId(5);
		$mapping = new Mapping();
		$record  = self::record();
		$this->mappings->expects($this->once())->method('find')->with(5)->willReturn($mapping);
		$this->pipeline->expects($this->once())->method('writablePayload')
			->with(new SourceMapping(source: $source, mapping: $mapping), $this->identicalTo($record))
			->willReturn(['title' => 'A', 'mapped' => true]);

		$this->assertSame(['mappedData' => ['title' => 'A', 'mapped' => true]], $this->item->of(source: $source, record: $record));
	}//end testASourceWithAMappingMapsThroughIt()

	/**
	 * A source without a mapping passes no mapping, and a record without raw data is handed over as it is.
	 *
	 * @return void
	 */
	public function testNoMappingPassesNullAndTheRecordAsItIs(): void {
		$source = new Source();
		$record = self::record(raw: null);
		$this->mappings->expects($this->never())->method('find');
		$this->pipeline->expects($this->once())->method('writablePayload')
			->with(new SourceMapping(source: $source, mapping: null), $this->identicalTo($record))
			->willReturn([]);

		$this->assertSame(['mappedData' => []], $this->item->of(source: $source, record: $record));
	}//end testNoMappingPassesNullAndTheRecordAsItIs()

	/**
	 * A mapping that fails gives no data and the reason, instead of throwing.
	 *
	 * @return void
	 */
	public function testAFailingMappingGivesTheReasonInsteadOfThrowing(): void {
		$this->pipeline->method('writablePayload')->willThrowException(new RuntimeException('field x is missing'));

		$this->assertSame(
			['mappedData' => null, 'mappingError' => 'field x is missing'],
			$this->item->of(source: new Source(), record: self::record())
		);
	}//end testAFailingMappingGivesTheReasonInsteadOfThrowing()

	/**
	 * A mapping that cannot be found is a mapping error too.
	 *
	 * @return void
	 */
	public function testAMissingMappingIsAMappingError(): void {
		$source = new Source();
		$source->setMappingId(9);
		$this->mappings->method('find')->willThrowException(new RuntimeException('mapping 9 not found'));
		$this->pipeline->expects($this->never())->method('writablePayload');

		$this->assertSame(['mappedData' => null, 'mappingError' => 'mapping 9 not found'], $this->item->of(source: $source, record: self::record()));
	}//end testAMissingMappingIsAMappingError()

	/**
	 * For a conflict, the mapped data is returned as is.
	 *
	 * @return void
	 */
	public function testAConflictGetsItsMappedData(): void {
		$this->pipeline->method('writablePayload')->willReturn(['title' => 'B']);

		$this->assertSame(['title' => 'B'], $this->item->orRefused(conflict: new ConflictCase(source: new Source(), record: self::record())));
	}//end testAConflictGetsItsMappedData()

	/**
	 * A conflict whose item cannot be mapped is refused with 422 and the reason.
	 *
	 * @return void
	 */
	public function testAConflictThatCannotBeMappedIsRefusedWith422(): void {
		$this->pipeline->method('writablePayload')->willThrowException(new RuntimeException('bad date'));

		try {
			$this->item->orRefused(conflict: new ConflictCase(source: new Source(), record: self::record()));
			$this->fail('An unmappable item must be refused.');
		} catch (ResolutionRefused $refused) {
			$this->assertSame(422, $refused->status);
			$this->assertSame('The harvested item cannot be mapped: bad date', $refused->getMessage());
		}
	}//end testAConflictThatCannotBeMappedIsRefusedWith422()
}//end class
