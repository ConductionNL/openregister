<?php

/**
 * Unit tests for MergeSchemaConfig.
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
use OCA\OpenRegister\Service\Merge\MergeSchemaConfig;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * @covers \OCA\OpenRegister\Service\Merge\MergeSchemaConfig
 * @uses   \OCA\OpenRegister\Db\ObjectEntity
 * @uses   \OCA\OpenRegister\Db\Schema
 */
final class MergeSchemaConfigTest extends TestCase {

	private function schemaWith(array $configuration): Schema {
		$schema = new Schema();
		$schema->setConfiguration($configuration);
		return $schema;
	}//end schemaWith()

	public function testEngineFieldsDefaultsWithoutSchema(): void {
		$config = new MergeSchemaConfig($this->createMock(SchemaMapperInterface::class));
		$this->assertSame(['status', 'goldenRecord', 'attributeProvenance'], $config->engineFields(null));
	}//end testEngineFieldsDefaultsWithoutSchema()

	public function testEngineFieldsHonourOverrides(): void {
		$config = new MergeSchemaConfig($this->createMock(SchemaMapperInterface::class));
		$schema = $this->schemaWith([
			'x-openregister-merge'        => ['statusField' => 'state'],
			'x-openregister-survivorship' => ['goldenRecordField' => 'golden', 'provenanceField' => 'prov'],
		]);
		$this->assertSame(['state', 'golden', 'prov'], $config->engineFields($schema));
	}//end testEngineFieldsHonourOverrides()

	public function testConfigIsEmptyWhenKeyIsNotAnArray(): void {
		$config = new MergeSchemaConfig($this->createMock(SchemaMapperInterface::class));
		$schema = $this->schemaWith(['x-openregister-merge' => 'nope', 'x-openregister-survivorship' => 5]);
		$this->assertSame([], $config->getMergeConfig($schema));
		$this->assertSame([], $config->getSurvivorshipConfig($schema));
		$this->assertSame([], $config->getMergeConfig(null));
		$this->assertSame([], $config->getSurvivorshipConfig(null));
	}//end testConfigIsEmptyWhenKeyIsNotAnArray()

	public function testConfigIsReturnedWhenPresent(): void {
		$config = new MergeSchemaConfig($this->createMock(SchemaMapperInterface::class));
		$schema = $this->schemaWith(['x-openregister-merge' => ['reversalWindowDays' => 3]]);
		$this->assertSame(['reversalWindowDays' => 3], $config->getMergeConfig($schema));
	}//end testConfigIsReturnedWhenPresent()

	public function testLoadSchemaReturnsNullForObjectWithoutSchema(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->expects($this->never())->method('find');
		$object = new ObjectEntity();
		$this->assertNull((new MergeSchemaConfig($mapper))->loadSchema($object));
	}//end testLoadSchemaReturnsNullForObjectWithoutSchema()

	public function testLoadSchemaSwallowsLookupFailure(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('find')->willThrowException(new RuntimeException('gone'));
		$object = new ObjectEntity();
		$object->setSchema('7');
		$this->assertNull((new MergeSchemaConfig($mapper))->loadSchema($object));
	}//end testLoadSchemaSwallowsLookupFailure()

	public function testEngineFieldsOfUsesTheLoadedSchema(): void {
		$mapper = $this->createMock(SchemaMapperInterface::class);
		$mapper->method('find')->willReturn($this->schemaWith(['x-openregister-merge' => ['statusField' => 'phase']]));
		$object = new ObjectEntity();
		$object->setSchema('7');
		$this->assertSame(['phase', 'goldenRecord', 'attributeProvenance'], (new MergeSchemaConfig($mapper))->engineFieldsOf($object));
	}//end testEngineFieldsOfUsesTheLoadedSchema()
}//end class
