<?php

/**
 * Unit tests for MergeSourceLinks.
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
use OCA\OpenRegister\Service\Merge\MergePair;
use OCA\OpenRegister\Service\Merge\MergeSchemaConfig;
use OCA\OpenRegister\Service\Merge\MergeSourceLinks;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeSourceLinks
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Service\Merge\MergePair
 * @uses   \OCA\OpenRegister\Service\Merge\MergeSchemaConfig
 */
final class MergeSourceLinksTest extends TestCase {

	private function links(?Schema $schema = null): MergeSourceLinks {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		if ($schema !== null) {
			$mapper->method('find')->willReturn($schema);
		}
		return new MergeSourceLinks(new MergeSchemaConfig($mapper));
	}//end links()

	private function pair(array $from, array $into, ?Schema $schema = null, array $config = []): MergePair {
		$a = new ObjectEntity();
		$a->setUuid("from-1");
		$a->setObject($from);
		$b = new ObjectEntity();
		$b->setUuid("into-1");
		$b->setObject($into);
		return new MergePair($a, $b, $schema, $config);
	}//end pair()

	public function testSnapshotHoldsBothObjectsAndTheLoserSourceLinks(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-merge' => ['sourceLinkField' => 'sources']]);
		$pair = $this->pair(['sources' => ['s1', ['id' => 's2'], ['uuid' => 's3'], 5, ['x' => 1]]], ['name' => 'B']);
		$pair->fromObject->setSchema('9');
		$snapshot = $this->links($schema)->buildSnapshot($pair->fromObject, $pair->intoObject);
		$this->assertSame(['from-1', 'into-1'], array_keys($snapshot['objects']));
		$this->assertSame(['s1' => 'from-1', 's2' => 'from-1', 's3' => 'from-1'], $snapshot['sourceLinks']);
	}//end testSnapshotHoldsBothObjectsAndTheLoserSourceLinks()

	public function testSnapshotHasNoSourceLinksWithoutAConfiguredField(): void {
		$pair = $this->pair(['sources' => ['s1']], []);
		$this->assertSame([], $this->links(null)->buildSnapshot($pair->fromObject, $pair->intoObject)['sourceLinks']);
	}//end testSnapshotHasNoSourceLinksWithoutAConfiguredField()

	public function testRelinkMergesTheLoserSourcesIntoTheSurvivorWithoutDuplicates(): void {
		$pair = $this->pair(['sources' => ['a', 'b']], ['name' => 'B', 'sources' => ['b', 'c']], null, ['sourceLinkField' => 'sources']);
		$result = $this->links()->relinkSourceRecords($pair);
		$this->assertSame(['b', 'c', 'a'], $result['intoData']['sources']);
		$this->assertSame(2, $result['count']);
		$this->assertSame('B', $result['intoData']['name']);
	}//end testRelinkMergesTheLoserSourcesIntoTheSurvivorWithoutDuplicates()

	public function testRelinkChangesNothingWithoutAFieldOrWithANonArrayLoserValue(): void {
		$none = $this->pair(['sources' => ['a']], ['x' => 1]);
		$this->assertSame(['intoData' => ['id' => 'into-1', 'x' => 1], 'count' => 0], $this->links()->relinkSourceRecords($none));
		$bad = $this->pair(['sources' => 'a'], ['x' => 1], null, ['sourceLinkField' => 'sources']);
		$this->assertSame(0, $this->links()->relinkSourceRecords($bad)['count']);
	}//end testRelinkChangesNothingWithoutAFieldOrWithANonArrayLoserValue()
}//end class
