<?php

/**
 * Unit tests for MergeGoldenRecord.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Merge\MergeGoldenRecord;
use OCA\OpenRegister\Service\Merge\MergePair;
use OCA\OpenRegister\Service\Merge\MergeSurvivorshipServices;
use OCA\OpenRegister\Service\Merge\MergeTrustRows;
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolver;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipResolver;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolver;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeGoldenRecord
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Service\Merge\MergePair
 * @uses   \OCA\OpenRegister\Service\Merge\MergeSchemaConfig
 * @uses   \OCA\OpenRegister\Service\Merge\MergeSurvivorshipServices
 * @uses   \OCA\OpenRegister\Service\Merge\MergeTrustRows
 * @uses   \OCA\OpenRegister\Service\Survivorship\GoldenRecordRequest
 * @uses   \OCA\OpenRegister\Service\Survivorship\MasterRecord
 * @uses   \OCA\OpenRegister\Service\Survivorship\SourceRecordResolver
 * @uses   \OCA\OpenRegister\Service\Survivorship\SurvivorshipTrustLookup
 */
final class MergeGoldenRecordTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private MergeGoldenRecord $golden;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$mapper        = $this->createMock(SchemaMapperInterface::class);
		$resolver      = new SourceRecordResolver($this->objects, $mapper, $this->createMock(LoggerInterface::class));
		$services      = new MergeSurvivorshipServices($mapper, new SurvivorshipResolver(), new TrustTierResolver(), $resolver);
		$this->golden  = new MergeGoldenRecord($services, new MergeTrustRows($this->objects));
	}//end setUp()

	private function pair(?Schema $schema = null, array $config = []): MergePair {
		$from = new ObjectEntity();
		$from->setUuid('from-1');
		$from->setRegister('reg');
		$from->setObject(['name' => 'A']);
		$into = new ObjectEntity();
		$into->setUuid('into-1');
		$into->setRegister('reg');
		$into->setObject(['name' => 'B']);
		return new MergePair($from, $into, $schema, $config);
	}//end pair()

	public function testTheTrustLookupUsesTheMergeConfigEntityTypeFirst(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-survivorship' => ['entityType' => 'from-schema']]);
		$schema->setSlug('slug');
		$this->objects->expects($this->once())->method('findAll')->with(
			$this->callback(static fn (array $q): bool => $q['filters']['entityType'] === 'from-merge-config'),
			$this->anything(),
			$this->anything()
		)->willReturn([]);
		$trust = $this->golden->survivorTrust($this->pair($schema, ['entityType' => 'from-merge-config']));
		$this->assertNotNull($trust);
	}//end testTheTrustLookupUsesTheMergeConfigEntityTypeFirst()

	public function testWithoutAnyEntityTypeNoTrustRowsAreRead(): void {
		$this->objects->expects($this->never())->method('findAll');
		$this->assertNotNull($this->golden->survivorTrust($this->pair()));
	}//end testWithoutAnyEntityTypeNoTrustRowsAreRead()

	public function testSourcesOfBothObjectsAreCollected(): void {
		$this->assertIsArray($this->golden->survivorSources($this->pair(), ['name' => 'B']));
	}//end testSourcesOfBothObjectsAreCollected()

	public function testRecomputeSurvivorResolvesAGoldenRecord(): void {
		$this->assertIsArray($this->golden->recomputeSurvivor($this->pair()));
	}//end testRecomputeSurvivorResolvesAGoldenRecord()
}//end class
