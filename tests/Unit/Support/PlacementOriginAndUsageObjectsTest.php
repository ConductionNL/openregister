<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct tests for methods no test named: EntityPlacement::entityId,
 * MetricsDeclaration::siteAt, SchemaEntry::titleOr, DeliveryOrigin::ofFiring,
 * SourceText::chunkSource and UsageMeasurement (writeTo sets, addTo adds the
 * counters and replaces the storage snapshot).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use GraphQL\Type\Definition\ObjectType;
use OCA\OpenRegister\Db\GdprEntity;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\TenantUsage;
use OCA\OpenRegister\Db\UsageMeasurement;
use OCA\OpenRegister\Files\Service\File\EntityPlacement;
use OCA\OpenRegister\Files\Service\TextExtraction\SourceText;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryOrigin;
use OCA\OpenRegister\Notifications\Service\Notification\RuleFiring;
use OCA\OpenRegister\Search\Service\Aggregation\MetricsDeclaration;
use OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\EntityPlacement::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Aggregation\MetricsDeclaration::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\GraphQL\SchemaGenerator\SchemaEntry::class)]
#[CoversClass(\OCA\OpenRegister\Notifications\Service\Notification\DeliveryOrigin::class)]
#[CoversClass(\OCA\OpenRegister\Files\Service\TextExtraction\SourceText::class)]
#[CoversClass(\OCA\OpenRegister\Db\UsageMeasurement::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\TenantUsage::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\ChunkOwnership::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\TextExtraction\ChunkSource::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\RuleFiring::class)]
#[UsesClass(\OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule::class)]
#[UsesClass(\OCA\OpenRegister\Search\Service\Aggregation\MetricEntrySite::class)]
#[UsesClass(\OCA\OpenRegister\Db\GdprEntity::class)]
final class PlacementOriginAndUsageObjectsTest extends TestCase {

	public function testEntityPlacementReadsTheEntityId(): void {
		$entity = new GdprEntity();
		$entity->setId(42);

		$placement = new EntityPlacement(fileId: 7, entity: $entity);

		$this->assertSame(42, $placement->entityId());
		$this->assertSame(7, $placement->fileId);
	}//end testEntityPlacementReadsTheEntityId()

	public function testMetricsDeclarationSiteCarriesNameIndexAndKeys(): void {
		$declaration = new MetricsDeclaration(name: 'perMonth', metrics: [], propKeys: ['amount', 'count']);

		$site = $declaration->siteAt(3);

		$this->assertSame('perMonth', $site->name);
		$this->assertSame(3, $site->index);
		$this->assertSame(['amount', 'count'], $site->propKeys);
	}//end testMetricsDeclarationSiteCarriesNameIndexAndKeys()

	public function testSchemaEntryTitleOrFallsBackOnlyWhenEmpty(): void {
		$type = new ObjectType(['name' => 'Melding', 'fields' => []]);

		$titled = new Schema();
		$titled->setTitle('Melding');
		$untitled = new Schema();
		$untitled->setTitle('');
		$unset = new Schema();

		$this->assertSame('Melding', (new SchemaEntry($titled, 'melding', 'meldingen', $type))->titleOr('fallback'));
		$this->assertSame('fallback', (new SchemaEntry($untitled, 'melding', 'meldingen', $type))->titleOr('fallback'));
		$this->assertSame('fallback', (new SchemaEntry($unset, 'melding', 'meldingen', $type))->titleOr('fallback'));
	}//end testSchemaEntryTitleOrFallsBackOnlyWhenEmpty()

	public function testDeliveryOriginOfFiringCopiesRuleObjectAndEvent(): void {
		$object = new ObjectEntity();
		$firing = new RuleFiring(
			rule: new \OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule(ruleId: 'rule-1', spec: [], schema: new Schema(), subjectKey: 'subject'),
			object: $object,
			context: []
		);
		$firing->eventId = 'event-9';

		$origin = DeliveryOrigin::ofFiring($firing);

		$this->assertSame('rule-1', $origin->ruleId);
		$this->assertSame($object, $origin->object);
		$this->assertSame('event-9', $origin->eventId);
	}//end testDeliveryOriginOfFiringCopiesRuleObjectAndEvent()

	public function testSourceTextChunkSourceReadsThePayload(): void {
		$source = (new SourceText(
			payload: ['source_type' => 'file', 'source_id' => 12, 'owner' => 'anna', 'organisation' => 'org-1'],
			sourceTimestamp: 1700000000
		))->chunkSource();

		$this->assertSame('file', $source->sourceType);
		$this->assertSame(12, $source->sourceId);
		$this->assertSame('anna', $source->owner);
		$this->assertSame('org-1', $source->organisation);
		$this->assertSame(1700000000, $source->sourceTimestamp);
	}//end testSourceTextChunkSourceReadsThePayload()

	public function testSourceTextChunkSourceWithoutOwnership(): void {
		$source = (new SourceText(payload: ['source_type' => 'object', 'source_id' => 3], sourceTimestamp: 5))->chunkSource();

		$this->assertNull($source->owner);
		$this->assertNull($source->organisation);
	}//end testSourceTextChunkSourceWithoutOwnership()

	public function testUsageMeasurementWriteToSetsEveryCounter(): void {
		$row = new TenantUsage();
		$row->setRequestCount(100);
		$row->setBandwidthBytes(1000);
		$row->setStorageBytes(10000);

		(new UsageMeasurement(requestCount: 2, bandwidthBytes: 20, storageBytes: 200))->writeTo($row);

		$this->assertSame(2, $row->getRequestCount());
		$this->assertSame(20, $row->getBandwidthBytes());
		$this->assertSame(200, $row->getStorageBytes());
	}//end testUsageMeasurementWriteToSetsEveryCounter()

	public function testUsageMeasurementAddToAddsTrafficAndReplacesStorage(): void {
		$row = new TenantUsage();
		$row->setRequestCount(100);
		$row->setBandwidthBytes(1000);
		$row->setStorageBytes(10000);

		(new UsageMeasurement(requestCount: 2, bandwidthBytes: 20, storageBytes: 200))->addTo($row);

		$this->assertSame(102, $row->getRequestCount());
		$this->assertSame(1020, $row->getBandwidthBytes());
		$this->assertSame(200, $row->getStorageBytes());
	}//end testUsageMeasurementAddToAddsTrafficAndReplacesStorage()
}//end class
